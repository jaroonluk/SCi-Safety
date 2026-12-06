<?php

namespace App\Http\Controllers;

use App\Enums\IncidentType;
use App\Enums\RequestStatus;
use App\Enums\TechnicalResult;
use App\Enums\UserRole;
use App\Models\CoverageGap;
use App\Models\PrivacyNotice;
use App\Models\ViewingRequest;
use App\Services\AuditLogger;
use App\Services\RequestNotifier;
use App\Services\RequestWorkflow;
use App\Support\BuildingCatalog;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ViewingRequestController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly RequestWorkflow $workflow,
        private readonly RequestNotifier $notifier,
    ) {}

    public function create(): View
    {
        return view('requests.create', [
            'incidentTypes' => IncidentType::cases(),
            'technicalResults' => TechnicalResult::cases(),
            'notice' => PrivacyNotice::current(),
            'onBehalf' => $this->requestUserCanRecordForOthers(),
            'buildingCatalog' => BuildingCatalog::forForm(),
        ]);
    }

    private function requestUserCanRecordForOthers(): bool
    {
        return auth()->user()?->hasRole(UserRole::CctvAdmin) ?? false;
    }

    public function store(Request $request): RedirectResponse
    {
        $notice = PrivacyNotice::current();
        $onBehalf = $request->boolean('on_behalf') && $request->user()->hasRole(UserRole::CctvAdmin);

        $data = $request->validate([
            'requester_kind' => ['required', Rule::in(['student_sci', 'student_other', 'staff_sci', 'staff_kku', 'external_person', 'external_org'])],
            'identifier' => ['nullable', 'string', 'max:40'],
            'affiliation' => ['nullable', 'string', 'max:160'],
            'phone' => ['required', 'string', 'max:30'],
            'incident_type' => ['required', Rule::enum(IncidentType::class)],
            'purpose' => ['required', 'string', 'max:500'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at'],
            'building' => ['required', 'string', 'max:120'],
            'floor' => ['nullable', 'string', 'max:40'],
            'location' => ['required', 'string', 'max:200'],
            'landmark' => ['nullable', 'string', 'max:200'],
            'urgency' => ['required', Rule::in(['normal', 'urgent'])],
            'details' => ['required', 'string', 'max:2000'],
            'external_contact_name' => ['nullable', 'string', 'max:160'],
            'intake_channel' => [Rule::requiredIf($onBehalf), 'nullable', 'string', 'max:80'],
            'informant_name' => [Rule::requiredIf($onBehalf), 'nullable', 'string', 'max:160'],
            'on_behalf_reason' => [Rule::requiredIf($onBehalf), 'nullable', 'string', 'max:1000'],
            'technical_result' => [Rule::requiredIf($onBehalf), 'nullable', Rule::enum(TechnicalResult::class)],
            'technical_note' => [Rule::requiredIf($onBehalf), 'nullable', 'string', 'max:2000'],
            'gap_priority' => ['nullable', Rule::in(['low', 'medium', 'high'])],
            'privacy_notice_version' => ['required', 'in:'.$notice->version],
            'privacy_accepted' => ['accepted'],
        ]);

        $technicalResult = $onBehalf ? TechnicalResult::from($data['technical_result']) : null;
        if ($technicalResult?->lacksFootage()) {
            $request->validate(['gap_priority' => ['required', Rule::in(['low', 'medium', 'high'])]]);
            $data['gap_priority'] = $request->input('gap_priority');
        }

        $viewingRequest = DB::transaction(function () use ($request, $data, $onBehalf, $notice, $technicalResult) {
            $payload = [
                'user_id' => $request->user()->id,
                'reference' => $this->nextReference(),
                'incident_type' => $data['incident_type'],
                'purpose' => $data['purpose'],
                'started_at' => $data['started_at'],
                'ended_at' => $data['ended_at'],
                'building' => $data['building'],
                'floor' => $data['floor'] ?? null,
                'location' => $data['location'],
                'urgency' => $data['urgency'],
                'details' => $data['details'],
                'requester_kind' => $data['requester_kind'],
                'identifier' => $data['identifier'] ?? null,
                'affiliation' => $data['affiliation'] ?? null,
                'phone' => $data['phone'],
                'landmark' => $data['landmark'] ?? null,
                'external_organization' => null,
                'official_letter_no' => null,
                'external_contact_name' => $data['external_contact_name'] ?? null,
                'subject_name' => null,
                'subject_code' => null,
                'exam_room' => null,
                'on_behalf' => $onBehalf,
                'intake_channel' => $onBehalf ? $data['intake_channel'] : null,
                'received_at' => $onBehalf ? now() : null,
                'informant_name' => $onBehalf ? $data['informant_name'] : null,
                'on_behalf_reason' => $onBehalf ? $data['on_behalf_reason'] : null,
                'recorded_by_id' => $onBehalf ? $request->user()->id : null,
                'status' => RequestStatus::Submitted,
                'privacy_notice_version' => $notice->version,
                'privacy_accepted_at' => now(),
            ];

            if ($onBehalf && $technicalResult) {
                $payload['technical_result'] = $technicalResult;
                $payload['technical_note'] = $data['technical_note'];
                $payload['officer_decision'] = 'approve';
                $payload['officer_reviewed_by_id'] = $request->user()->id;
                $payload['high_risk'] = false;
                $payload['workflow_after_pdpa'] = null;
            }

            $record = ViewingRequest::query()->create($payload);

            if ($onBehalf && $technicalResult) {
                $record->status = $this->workflow->destinationAfterReview($record);
                $record->save();

                if ($technicalResult->lacksFootage()) {
                    CoverageGap::query()->create([
                        'viewing_request_id' => $record->id,
                        'building' => $record->building,
                        'location' => $record->location,
                        'reason' => $technicalResult->label(),
                        'priority' => $data['gap_priority'],
                        'created_by' => $request->user()->id,
                    ]);
                }

                $this->audit->record(
                    $request->user(),
                    'request.submitted_on_behalf',
                    [
                        'reference' => $record->reference,
                        'result' => $technicalResult->value,
                        'status' => $record->status->value,
                    ],
                    $request,
                    $record->getMorphClass(),
                    $record->id,
                );
            } else {
                $this->audit->record(
                    $request->user(),
                    'request.submitted',
                    ['reference' => $record->reference],
                    $request,
                    $record->getMorphClass(),
                    $record->id,
                );
            }

            return $record;
        });

        if ($viewingRequest->status === RequestStatus::Submitted) {
            $this->notifier->notifySubmitted($viewingRequest);
        } elseif ($viewingRequest->status === RequestStatus::PendingDirector) {
            $this->notifier->notifyDirectorReview($viewingRequest);
        }

        $statusMessage = $onBehalf
            ? (
                $viewingRequest->status === RequestStatus::NoFootage
                    ? 'บันทึกคำขอแทนผู้แจ้งแล้ว เลขที่ '.$viewingRequest->reference.' (ไม่พบภาพ/ไม่มีกล้อง)'
                    : 'บันทึกคำขอแทนผู้แจ้งแล้ว เลขที่ '.$viewingRequest->reference.' และส่งผู้อำนวยการกองบริหารงานคณะพิจารณาแล้ว (ข้ามขั้นอนุมัติเจ้าหน้าที่)'
            )
            : 'ยื่นคำขอแล้ว เลขที่ '.$viewingRequest->reference;

        return redirect()
            ->route('requests.show', $viewingRequest)
            ->with('status', $statusMessage);
    }

    public function index(Request $request): View
    {
        return view('requests.index', [
            'requests' => $this->ownRequests($request),
        ]);
    }

    public function appointments(Request $request): View
    {
        return view('requests.appointments', [
            'requests' => $this->appointmentRequests($request),
        ]);
    }

    public function show(Request $request, int $viewingRequest): View
    {
        $record = $this->visibleRequest($request, $viewingRequest);
        $record->loadMissing(['officerReviewer', 'directorReviewer', 'deanReviewer', 'user']);

        return view('requests.show', [
            'viewingRequest' => $record,
            'technicalResults' => \App\Enums\TechnicalResult::cases(),
        ]);
    }

    public function supplement(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($viewingRequest);
        abort_unless($record->status === RequestStatus::MoreInfo, 403);

        $data = $request->validate(['supplement_note' => ['required', 'string', 'max:2000']]);
        $next = $record->resume_status
            ? RequestStatus::from($record->resume_status)
            : RequestStatus::Submitted;
        $record->update([
            'supplement_note' => $data['supplement_note'],
            'status' => $next,
            'resume_status' => null,
        ]);
        $this->audit->record($request->user(), 'request.supplemented', [
            'reference' => $record->reference,
            'supplement_note' => $data['supplement_note'],
            'from_status' => RequestStatus::MoreInfo->value,
            'to_status' => $next->value,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $record->getMorphClass(), $record->id);

        return redirect()
            ->route('requests.show', $record)
            ->with('status', 'ส่งข้อมูลเพิ่มแล้ว ท่านสามารถตรวจข้อความที่ส่งไปได้ในหน้ารายละเอียดคำขอ');
    }

    public function confirmAppointment(Request $request, int $viewingRequest): RedirectResponse
    {
        $record = ViewingRequest::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($viewingRequest);
        abort_unless($record->status === RequestStatus::Scheduled, 403);

        $record->update(['appointment_confirmed_at' => now()]);
        $this->audit->record($request->user(), 'appointment.confirmed', ['reference' => $record->reference], $request, $record->getMorphClass(), $record->id);

        return back()->with('status', 'ยืนยันการนัดหมายแล้ว');
    }

    private function visibleRequest(Request $request, int $id): ViewingRequest
    {
        $record = ViewingRequest::query()->findOrFail($id);
        $user = $request->user();
        $staff = $user->hasRole(
            UserRole::CctvAdmin,
            UserRole::Director,
            UserRole::AssociateDean,
            UserRole::PdpaCoordinator,
            UserRole::SuperAdmin,
        );

        abort_unless($staff || $record->user_id === $user->id, 404);

        return $record;
    }

    private function ownRequests(Request $request)
    {
        return ViewingRequest::query()
            ->where('user_id', $request->user()->id)
            ->latest()
            ->get();
    }

    private function appointmentRequests(Request $request)
    {
        return ViewingRequest::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('status', [
                RequestStatus::Approved,
                RequestStatus::Scheduled,
                RequestStatus::Viewed,
                RequestStatus::Closed,
            ])
            ->latest()
            ->get();
    }

    private function nextReference(): string
    {
        $prefix = 'SCI-'.now()->format('Ymd').'-';
        $latest = ViewingRequest::query()
            ->where('reference', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByDesc('id')
            ->value('reference');

        $sequence = $latest ? ((int) substr($latest, -4)) + 1 : 1;

        return $prefix.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT);
    }
}
