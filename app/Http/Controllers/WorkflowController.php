<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\TechnicalResult;
use App\Enums\UserRole;
use App\Models\Camera;
use App\Models\CameraInspection;
use App\Models\CoverageGap;
use App\Models\ViewingRequest;
use App\Services\AuditLogger;
use App\Services\RequestNotifier;
use App\Services\RequestWorkflow;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class WorkflowController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RequestWorkflow $workflow,
        private readonly RequestNotifier $notifier,
    ) {}

    public function inbox(): View
    {
        $status = match (auth()->user()->role) {
            UserRole::Director => RequestStatus::PendingDirector,
            UserRole::AssociateDean => RequestStatus::PendingDean,
            default => RequestStatus::Submitted,
        };

        return view('workflow.inbox', [
            'title' => 'คำขอที่รอการพิจารณา',
            'requests' => ViewingRequest::query()->where('status', $status)->latest()->get(),
        ]);
    }

    public function queue(Request $request): View
    {
        $filter = $request->string('filter')->toString() ?: 'all';
        $search = trim($request->string('q')->toString());
        $perPage = (int) $request->input('per_page', 20);
        if (! in_array($perPage, [10, 20, 50, 100], true)) {
            $perPage = 20;
        }

        $base = ViewingRequest::query()->latest();

        $counts = [
            'all' => (clone $base)->count(),
            'new' => (clone $base)->where('status', RequestStatus::Submitted)->count(),
            'mine' => (clone $base)->whereIn('status', [
                RequestStatus::Submitted,
                RequestStatus::MoreInfo,
                RequestStatus::Approved,
                RequestStatus::Scheduled,
                RequestStatus::Viewed,
                RequestStatus::Rejected,
                RequestStatus::NoFootage,
                RequestStatus::ReferSecurity,
            ])->count(),
            'director' => (clone $base)->where('status', RequestStatus::PendingDirector)->count(),
            'dean' => (clone $base)->where('status', RequestStatus::PendingDean)->count(),
            'urgent' => (clone $base)->where('urgency', 'urgent')
                ->whereNotIn('status', [RequestStatus::Closed])->count(),
            'close' => (clone $base)->whereIn('status', [
                RequestStatus::Viewed,
                RequestStatus::Rejected,
                RequestStatus::NoFootage,
                RequestStatus::ReferSecurity,
            ])->count(),
            'closed' => (clone $base)->where('status', RequestStatus::Closed)->count(),
        ];

        $query = ViewingRequest::query()->latest();

        $query = match ($filter) {
            'new' => $query->where('status', RequestStatus::Submitted),
            'mine' => $query->whereIn('status', [
                RequestStatus::Submitted,
                RequestStatus::MoreInfo,
                RequestStatus::Approved,
                RequestStatus::Scheduled,
                RequestStatus::Viewed,
                RequestStatus::Rejected,
                RequestStatus::NoFootage,
                RequestStatus::ReferSecurity,
            ]),
            'director' => $query->where('status', RequestStatus::PendingDirector),
            'dean' => $query->where('status', RequestStatus::PendingDean),
            'urgent' => $query->where('urgency', 'urgent')->whereNotIn('status', [RequestStatus::Closed]),
            'close' => $query->whereIn('status', [
                RequestStatus::Viewed,
                RequestStatus::Rejected,
                RequestStatus::NoFootage,
                RequestStatus::ReferSecurity,
            ]),
            'closed' => $query->where('status', RequestStatus::Closed),
            default => $query,
        };

        if ($search !== '') {
            $query->where(function ($builder) use ($search) {
                $builder->where('reference', 'like', '%'.$search.'%')
                    ->orWhere('building', 'like', '%'.$search.'%')
                    ->orWhere('location', 'like', '%'.$search.'%')
                    ->orWhere('purpose', 'like', '%'.$search.'%');
            });
        }

        $period = now()->format('Y-m');

        return view('workflow.queue', [
            'title' => 'ตรวจสอบคำขอ',
            'requests' => $query->paginate($perPage)->withQueryString(),
            'filter' => $filter,
            'search' => $search,
            'perPage' => $perPage,
            'counts' => $counts,
            'inspectionTotal' => Camera::query()->count(),
            'inspectionDone' => CameraInspection::query()->where('period', $period)->whereNotNull('result')->count(),
            'inspectionPeriod' => now()->format('m/Y'),
        ]);
    }

    public function technical(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()->findOrFail($viewingRequest);
        abort_unless($record->status === RequestStatus::Submitted, 403);

        $data = $request->validate([
            'technical_result' => ['required', Rule::enum(TechnicalResult::class)],
            'technical_note' => ['required', 'string', 'max:2000'],
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'reject_reason' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['decision'] === 'reject') {
            $request->validate(['reject_reason' => ['required', 'string', 'max:2000']]);
        }

        $result = TechnicalResult::from($data['technical_result']);

        DB::transaction(function () use ($request, $record, $data, $result) {
            $decision = $data['decision'];

            if ($decision === 'reject') {
                $note = trim($data['technical_note']."\nเหตุผลที่ไม่เห็นชอบ: ".$data['reject_reason']);
                $record->fill([
                    'technical_result' => $result,
                    'technical_note' => $note,
                    'officer_decision' => 'reject',
                    'officer_reviewed_by_id' => $request->user()->id,
                    'high_risk' => false,
                    'status' => RequestStatus::Rejected,
                ])->save();
            } else {
                $record->fill(['technical_result' => $result]);
                $next = $this->workflow->destinationAfterReview($record);

                $record->fill([
                    'technical_result' => $result,
                    'technical_note' => $data['technical_note'],
                    'officer_decision' => 'approve',
                    'officer_reviewed_by_id' => $request->user()->id,
                    'high_risk' => false,
                    'workflow_after_pdpa' => null,
                    'status' => $next,
                ])->save();
            }

            if ($result->lacksFootage()) {
                CoverageGap::query()->create([
                    'viewing_request_id' => $record->id,
                    'building' => $record->building,
                    'location' => $record->location,
                    'reason' => $result->label(),
                    'priority' => 'medium',
                    'created_by' => $request->user()->id,
                ]);
            }

            $this->audit->record($request->user(), 'request.technical_review', [
                'reference' => $record->reference,
                'result' => $result->value,
                'decision' => $decision,
                'from_status' => RequestStatus::Submitted->value,
                'to_status' => $record->status->value,
                'actor_name' => $request->user()->name,
                'actor_email' => $request->user()->email,
            ], $request, $record->getMorphClass(), $record->id);
        });

        $fresh = $record->fresh();
        if ($data['decision'] === 'approve' && $fresh->status === RequestStatus::PendingDirector) {
            $this->notifier->notifyDirectorReview($fresh);
        } elseif ($data['decision'] === 'reject' && $fresh->status === RequestStatus::Rejected) {
            $this->notifier->notifyRequesterRejected($fresh);
        }

        $message = $data['decision'] === 'reject'
            ? 'บันทึกว่าไม่เห็นชอบคำขอแล้ว และแจ้งผู้ยื่นคำขอทางอีเมลแล้ว'
            : 'บันทึกผลตรวจและส่งเรื่องให้ผู้อำนวยการกองบริหารงานคณะพิจารณาแล้ว';

        return back()->with('status', $message);
    }

    public function referSecurity(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()->findOrFail($viewingRequest);
        abort_unless($record->status === RequestStatus::Submitted, 403);

        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
        ]);
        $note = trim($data['message']);

        $record->update([
            'technical_note' => $note,
            'officer_decision' => 'refer_security',
            'officer_reviewed_by_id' => $request->user()->id,
            'high_risk' => false,
            'status' => RequestStatus::ReferSecurity,
            'resume_status' => null,
        ]);

        $this->audit->record($request->user(), 'request.refer_security', [
            'reference' => $record->reference,
            'message' => $note,
            'from_status' => RequestStatus::Submitted->value,
            'to_status' => RequestStatus::ReferSecurity->value,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $record->getMorphClass(), $record->id);

        $this->notifier->notifyRequesterReferSecurity($record->fresh(), $note);

        return back()->with('status', 'บันทึกแล้วว่าให้ไปติดต่อสำนักงาน รปภ.มข. และส่งอีเมลแจ้งผู้ยื่นคำขอแล้ว');
    }

    public function decide(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()->findOrFail($viewingRequest);
        $user = $request->user();
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject', 'escalate'])],
            'comment' => [
                Rule::requiredIf(fn () => $request->input('decision') === 'reject'),
                'nullable',
                'string',
                'max:2000',
            ],
        ]);

        $status = $record->status;
        $isDirector = $status === RequestStatus::PendingDirector && $user->role === UserRole::Director;
        $isDean = $status === RequestStatus::PendingDean && $user->role === UserRole::AssociateDean;
        abort_unless($isDirector || $isDean, 403);
        abort_if($data['decision'] === 'escalate' && ! $isDirector, 403);

        $next = match ($data['decision']) {
            'approve' => RequestStatus::Approved,
            'reject' => RequestStatus::Rejected,
            'escalate' => RequestStatus::PendingDean,
        };

        $comment = filled($data['comment'] ?? null) ? trim($data['comment']) : null;

        $updates = [
            'status' => $next,
            'resume_status' => null,
        ];

        if ($isDirector) {
            $updates['director_note'] = $comment;
            $updates['director_reviewed_by_id'] = $user->id;
        } else {
            $updates['dean_note'] = $comment;
            $updates['dean_reviewed_by_id'] = $user->id;
        }

        $fromStatus = $status->value;
        $record->update($updates);
        $this->audit->record($user, 'request.decided', [
            'reference' => $record->reference,
            'decision' => $data['decision'],
            'comment' => $comment,
            'role' => $user->role->value,
            'from_status' => $fromStatus,
            'to_status' => $next->value,
            'actor_name' => $user->name,
            'actor_email' => $user->email,
            'officer_reviewed_by_id' => $record->officer_reviewed_by_id,
        ], $request, $record->getMorphClass(), $record->id);

        $fresh = $record->fresh();
        if ($data['decision'] === 'escalate') {
            $this->notifier->notifyDeanReview($fresh);
        } elseif (in_array($data['decision'], ['approve', 'reject'], true)) {
            $this->notifier->notifyResponsibleOfficerDecision($fresh, $data['decision']);
        }

        $flash = match ($data['decision']) {
            'approve' => 'อนุมัติคำขอแล้ว และแจ้งเจ้าหน้าที่ผู้ส่งเรื่องแล้ว',
            'reject' => 'บันทึกว่าไม่อนุมัติคำขอแล้ว และแจ้งเจ้าหน้าที่ผู้ส่งเรื่องแล้ว',
            'escalate' => 'ส่งเรื่องให้รองคณบดีฝ่ายบริหารพิจารณาแล้ว และแจ้งทางอีเมลแล้ว',
        };

        return back()->with('status', $flash);
    }

    public function moreInfo(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()->findOrFail($viewingRequest);
        abort_unless($record->status === RequestStatus::Submitted, 403);

        $data = $request->validate(['more_info_note' => ['required', 'string', 'max:2000']]);
        $note = trim($data['more_info_note']);
        $record->update([
            'status' => RequestStatus::MoreInfo,
            'resume_status' => RequestStatus::Submitted->value,
            'officer_reviewed_by_id' => $request->user()->id,
            'technical_note' => trim(($record->technical_note ? $record->technical_note."\n" : '').$note),
        ]);
        $this->audit->record($request->user(), 'request.more_info', [
            'reference' => $record->reference,
            'note' => $note,
            'from_status' => RequestStatus::Submitted->value,
            'to_status' => RequestStatus::MoreInfo->value,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $record->getMorphClass(), $record->id);

        $this->notifier->notifyRequesterMoreInfo($record->fresh(), $note);

        return back()->with('status', 'บันทึกคำขอข้อมูลเพิ่มแล้ว และส่งอีเมลแจ้งผู้ยื่นคำขอแล้ว');
    }

    public function schedule(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()->findOrFail($viewingRequest);
        abort_unless($record->status === RequestStatus::Approved, 403);

        $data = $request->validate([
            'appointment_at' => ['required', 'date', 'after:now'],
            'appointment_place' => ['required', 'string', 'max:200'],
            'participants' => ['required', 'string', 'max:500'],
        ]);

        $record->update([
            'appointment_at' => $data['appointment_at'],
            'appointment_place' => $data['appointment_place'],
            'participants' => $data['participants'],
            'supervisor_id' => $request->user()->id,
            'status' => RequestStatus::Scheduled,
        ]);
        $this->audit->record($request->user(), 'appointment.scheduled', [
            'reference' => $record->reference,
            'place' => $data['appointment_place'],
            'from_status' => RequestStatus::Approved->value,
            'to_status' => RequestStatus::Scheduled->value,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $record->getMorphClass(), $record->id);

        $this->notifier->notifyRequesterAppointment($record->fresh());

        return back()->with('status', 'นัดหมายดูภาพแล้ว และส่งอีเมลแจ้งผู้ยื่นคำขอแล้ว การดูภาพต้องทำต่อหน้าเจ้าหน้าที่ และห้ามคัดลอกไฟล์');
    }

    public function viewing(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()->findOrFail($viewingRequest);
        abort_unless($record->status === RequestStatus::Scheduled && $record->appointment_confirmed_at !== null, 403);

        $data = $request->validate([
            'viewing_started_at' => ['required', 'date'],
            'viewing_ended_at' => ['required', 'date', 'after:viewing_started_at'],
            'viewing_summary' => ['required', 'string', 'max:2000'],
            'controlled' => ['accepted'],
        ]);

        $record->update([
            'viewing_started_at' => $data['viewing_started_at'],
            'viewing_ended_at' => $data['viewing_ended_at'],
            'viewing_summary' => $data['viewing_summary'],
            'viewing_confirmed_at' => now(),
            'status' => RequestStatus::Viewed,
        ]);
        $this->audit->record($request->user(), 'viewing.recorded', [
            'reference' => $record->reference,
            'from_status' => RequestStatus::Scheduled->value,
            'to_status' => RequestStatus::Viewed->value,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $record->getMorphClass(), $record->id);

        return back()->with('status', 'บันทึกการดูภาพภายใต้การควบคุมแล้ว');
    }

    public function close(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()->findOrFail($viewingRequest);
        abort_unless(in_array($record->status, [
            RequestStatus::Viewed,
            RequestStatus::NoFootage,
            RequestStatus::Rejected,
            RequestStatus::ReferSecurity,
        ], true), 403);

        $previous = $record->status->value;
        $record->update(['status' => RequestStatus::Closed]);
        $this->audit->record($request->user(), 'request.closed', [
            'reference' => $record->reference,
            'from_status' => $previous,
            'to_status' => RequestStatus::Closed->value,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $record->getMorphClass(), $record->id);

        return redirect()
            ->route('queue')
            ->with('status', 'ปิดคำขอ '.$record->reference.' แล้ว');
    }
}
