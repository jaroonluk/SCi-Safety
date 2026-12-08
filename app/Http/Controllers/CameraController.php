<?php

namespace App\Http\Controllers;

use App\Models\Camera;
use App\Models\CameraInspection;
use App\Models\CoverageGap;
use App\Models\RepairTicket;
use App\Services\AuditLogger;
use App\Services\CameraFleetInsights;
use App\Services\CameraInspectionReport;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

class CameraController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly CameraFleetInsights $insights,
        private readonly CameraInspectionReport $inspectionReport,
    ) {}

    public function index(Request $request): View
    {
        $this->openMonthlyRound();

        $period = now()->format('Y-m');
        $periodRows = CameraInspection::query()
            ->with(['camera', 'ticket', 'tickets'])
            ->where('period', $period)
            ->get();

        $roundCounts = $periodRows
            ->groupBy('camera_id')
            ->map(fn ($rows) => $rows->count());

        $inspections = $periodRows
            ->groupBy('camera_id')
            ->map(fn ($rows) => $rows->sortByDesc('round')->first())
            ->sortBy(fn (CameraInspection $row) => [$row->result !== null, $row->camera?->code ?? ''])
            ->values();

        $camerasTotal = Camera::query()->count();
        $camerasDone = $periodRows
            ->whereNotNull('result')
            ->pluck('camera_id')
            ->unique()
            ->count();
        $roundsDone = $periodRows->whereNotNull('result')->count();
        $problemsThisMonth = $periodRows->whereNotNull('result')->where('result', '!=', 'normal')->count();

        $report = $this->inspectionReport->summarize(
            mode: $request->input('inspect_mode', 'month'),
            year: $request->filled('inspect_year') ? $request->integer('inspect_year') : null,
            month: $request->input('inspect_month'),
        );

        return view('cameras.index', [
            'cameras' => Camera::query()->orderBy('code')->get(),
            'inspections' => $inspections,
            'roundCounts' => $roundCounts,
            'inspectionPeriod' => now()->format('m/Y'),
            'inspectionDone' => $camerasDone,
            'inspectionTotal' => $camerasTotal,
            'inspectionRoundsDone' => $roundsDone,
            'inspectionProblems' => $problemsThisMonth,
            'tickets' => RepairTicket::query()
                ->with('inspection.camera')
                ->where('status', '!=', 'done')
                ->latest()
                ->get(),
            'closedTickets' => RepairTicket::query()
                ->with('inspection.camera')
                ->where('status', 'done')
                ->latest()
                ->limit(20)
                ->get(),
            'gaps' => CoverageGap::query()->latest()->limit(50)->get(),
            'editCamera' => $request->filled('edit_camera')
                ? Camera::query()->find($request->integer('edit_camera'))
                : null,
            'editGap' => $request->filled('edit_gap')
                ? CoverageGap::query()->find($request->integer('edit_gap'))
                : null,
            'fleet' => $this->insights->summary(
                $request->filled('year') ? $request->integer('year') : null
            ),
            'inspectionSummary' => $report,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedCamera($request);
        $camera = Camera::query()->create($data);
        $this->audit->record($request->user(), 'camera.created', [
            'code' => $camera->code,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $camera->getMorphClass(), $camera->id);

        return redirect()
            ->route('cameras.index')
            ->with('status', 'เพิ่มกล้อง '.$camera->code.' แล้ว');
    }

    public function update(Request $request, Camera $camera): RedirectResponse
    {
        $data = $this->validatedCamera($request, $camera);
        $before = $camera->only(['code', 'name', 'building', 'floor', 'coverage', 'status', 'retention_days']);
        $camera->update($data);
        $this->audit->record($request->user(), 'camera.updated', [
            'code' => $camera->code,
            'before' => $before,
            'after' => $camera->only(['code', 'name', 'building', 'floor', 'coverage', 'status', 'retention_days']),
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $camera->getMorphClass(), $camera->id);

        return redirect()
            ->route('cameras.index')
            ->with('status', 'อัปเดตกล้อง '.$camera->code.' แล้ว');
    }

    public function destroy(Request $request, Camera $camera): RedirectResponse
    {
        $code = $camera->code;
        $camera->delete();
        $this->audit->record($request->user(), 'camera.deleted', [
            'code' => $code,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $camera->getMorphClass(), $camera->id);

        return redirect()
            ->route('cameras.index')
            ->with('status', 'ลบกล้อง '.$code.' แล้ว');
    }

    public function gap(Request $request): RedirectResponse
    {
        $data = $this->validatedGap($request);
        $gap = CoverageGap::query()->create([
            ...$data,
            'created_by' => $request->user()->id,
        ]);
        $this->audit->record($request->user(), 'coverage_gap.registered', [
            ...$data,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $gap->getMorphClass(), $gap->id);

        return redirect()
            ->route('cameras.index')
            ->with('status', 'บันทึกจุดเสี่ยงที่ไม่มีกล้องแล้ว');
    }

    public function updateGap(Request $request, CoverageGap $gap): RedirectResponse
    {
        $data = $this->validatedGap($request);
        $before = $gap->only(['building', 'location', 'reason', 'priority']);
        $gap->update($data);
        $this->audit->record($request->user(), 'coverage_gap.updated', [
            'before' => $before,
            'after' => $data,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $gap->getMorphClass(), $gap->id);

        return redirect()
            ->route('cameras.index')
            ->with('status', 'อัปเดตจุดเสี่ยงแล้ว');
    }

    public function destroyGap(Request $request, CoverageGap $gap): RedirectResponse
    {
        $summary = $gap->building.' · '.$gap->location;
        $gap->delete();
        $this->audit->record($request->user(), 'coverage_gap.deleted', [
            'summary' => $summary,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $gap->getMorphClass(), $gap->id);

        return redirect()
            ->route('cameras.index')
            ->with('status', 'ลบจุดเสี่ยงแล้ว');
    }

    public function inspect(Request $request, CameraInspection $inspection): RedirectResponse
    {
        $data = $request->validate([
            'result' => ['required', Rule::in(['normal', 'shifted', 'blur', 'no_signal'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $inspection->update([
            'result' => $data['result'],
            'note' => $data['note'] ?? null,
            'inspected_by' => $request->user()->id,
        ]);

        $openedTicket = false;
        if ($data['result'] !== 'normal' && ! $inspection->hasOpenTicket()) {
            RepairTicket::query()->create([
                'camera_inspection_id' => $inspection->id,
                'status' => 'open',
                'note' => $data['note'] ?? $inspection->resultLabel(),
            ]);
            $inspection->camera->update(['status' => 'waiting_repair']);
            $openedTicket = true;
        }

        $this->audit->record($request->user(), 'camera.inspected', [
            'code' => $inspection->camera->code,
            'result' => $data['result'],
            'period' => $inspection->period,
            'round' => $inspection->round,
            'opened_ticket' => $openedTicket,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $inspection->getMorphClass(), $inspection->id);

        return back()->with(
            'status',
            'บันทึกผลตรวจรอบที่ '.$inspection->round.' แล้ว'
            .($openedTicket ? ' และเปิดงานซ่อมใหม่' : '')
        );
    }

    public function newRound(Request $request, Camera $camera): RedirectResponse
    {
        if (! Schema::hasColumn('camera_inspections', 'round')) {
            return back()->with(
                'error',
                'ฐานข้อมูลของแอปยังไม่มีคอลัมน์ round กรุณารันบนเซิร์ฟเวอร์แอป: php artisan cameras:ensure-inspection-rounds-schema'
            );
        }

        $period = now()->format('Y-m');

        $pending = CameraInspection::query()
            ->where('camera_id', $camera->id)
            ->where('period', $period)
            ->whereNull('result')
            ->exists();

        if ($pending) {
            return back()->with('error', 'กล้อง '.$camera->code.' ยังมีรอบที่ยังไม่ได้บันทึกผลตรวจ');
        }

        $nextRound = (int) CameraInspection::query()
            ->where('camera_id', $camera->id)
            ->where('period', $period)
            ->count() + 1;

        try {
            $inspection = CameraInspection::query()->create([
                'camera_id' => $camera->id,
                'period' => $period,
                'round' => $nextRound,
            ]);
        } catch (QueryException $e) {
            return back()->with(
                'error',
                'เปิดรอบตรวจใหม่ไม่สำเร็จ (มักเพราะยังไม่ลบ unique เดิม) กรุณารัน: php artisan cameras:ensure-inspection-rounds-schema'
            );
        }

        $this->audit->record($request->user(), 'camera.inspection_round_opened', [
            'code' => $camera->code,
            'period' => $period,
            'round' => $inspection->round,
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $inspection->getMorphClass(), $inspection->id);

        return redirect()
            ->route('cameras.index', request()->only(['year', 'inspect_mode', 'inspect_year', 'inspect_month']))
            ->with('status', 'เปิดรอบตรวจที่ '.$inspection->round.' ของกล้อง '.$camera->code.' แล้ว')
            ->withFragment('inspections');
    }

    public function ticket(Request $request, RepairTicket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['open', 'in_progress', 'done'])],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        $ticket->update($data);
        if ($data['status'] === 'done') {
            $ticket->inspection->camera->update(['status' => 'normal']);
        }
        $this->audit->record($request->user(), 'repair.updated', [
            'status' => $data['status'],
            'actor_name' => $request->user()->name,
            'actor_email' => $request->user()->email,
        ], $request, $ticket->getMorphClass(), $ticket->id);

        return back()->with('status', 'อัปเดตงานซ่อมแล้ว');
    }

    /**
     * @return array{code: string, name: string, building: string, floor: ?string, coverage: string, status: string, retention_days: int}
     */
    private function validatedCamera(Request $request, ?Camera $camera = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:40', Rule::unique('cameras', 'code')->ignore($camera?->id)],
            'name' => ['required', 'string', 'max:160'],
            'building' => ['required', 'string', 'max:120'],
            'floor' => ['nullable', 'string', 'max:40'],
            'coverage' => ['required', 'string', 'max:200'],
            'status' => ['required', Rule::in(['normal', 'broken', 'waiting_repair', 'closed'])],
            'retention_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);
    }

    /**
     * @return array{building: string, location: string, reason: string, priority: string}
     */
    private function validatedGap(Request $request): array
    {
        return $request->validate([
            'building' => ['required', 'string', 'max:120'],
            'location' => ['required', 'string', 'max:200'],
            'reason' => ['required', 'string', 'max:200'],
            'priority' => ['required', Rule::in(['low', 'medium', 'high'])],
        ]);
    }

    private function openMonthlyRound(): void
    {
        $period = now()->format('Y-m');

        foreach (Camera::query()->pluck('id') as $cameraId) {
            $hasPending = CameraInspection::query()
                ->where('camera_id', $cameraId)
                ->where('period', $period)
                ->whereNull('result')
                ->exists();

            if ($hasPending) {
                continue;
            }

            $hasAny = CameraInspection::query()
                ->where('camera_id', $cameraId)
                ->where('period', $period)
                ->exists();

            if ($hasAny) {
                continue;
            }

            $payload = [
                'camera_id' => $cameraId,
                'period' => $period,
            ];
            if (Schema::hasColumn('camera_inspections', 'round')) {
                $payload['round'] = 1;
            }

            CameraInspection::query()->create($payload);
        }
    }
}
