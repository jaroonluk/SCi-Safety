<?php

namespace App\Http\Controllers;

use App\Enums\IncidentType;
use App\Enums\RequestStatus;
use App\Models\AuditLog;
use App\Models\Camera;
use App\Models\CoverageGap;
use App\Models\RepairTicket;
use App\Models\ViewingRequest;
use App\Services\CameraFleetInsights;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function __construct(
        private readonly CameraFleetInsights $fleetInsights,
    ) {}

    public function index(Request $request): View
    {
        $requests = ViewingRequest::query()->get();
        $closed = $requests->whereIn('status', [
            RequestStatus::Closed,
            RequestStatus::Viewed,
            RequestStatus::Rejected,
            RequestStatus::NoFootage,
            RequestStatus::ReferSecurity,
        ]);
        $approved = $requests->whereIn('status', [RequestStatus::Approved, RequestStatus::Scheduled, RequestStatus::Viewed, RequestStatus::Closed]);
        $rejected = $requests->where('status', RequestStatus::Rejected);
        $noFootage = $requests->where('status', RequestStatus::NoFootage);
        $pending = $requests->whereIn('status', [
            RequestStatus::Submitted,
            RequestStatus::PendingDirector,
            RequestStatus::PendingDean,
            RequestStatus::MoreInfo,
        ]);
        $decided = $approved->count() + $rejected->count();
        $fleet = $this->fleetInsights->summary(
            $request->filled('year') ? $request->integer('year') : null
        );

        return view('reports.index', [
            'total' => $requests->count(),
            'pending' => $pending->count(),
            'approvalRate' => $decided === 0 ? 0 : (int) round(($approved->count() / $decided) * 100),
            'averageDays' => $this->averageDays($closed),
            'gaps' => CoverageGap::query()->latest()->limit(20)->get(),
            'cameras' => $fleet['cameras_total'],
            'openTickets' => $fleet['open_repairs'],
            'fleet' => $fleet,
            'statusChart' => $this->proportionChart(
                $requests->groupBy(fn (ViewingRequest $row) => $row->status->value),
                collect(RequestStatus::cases())->mapWithKeys(fn (RequestStatus $status) => [
                    $status->value => [
                        'label' => $status->label(),
                        'color' => $this->statusColor($status),
                    ],
                ]),
            ),
            'incidentChart' => $this->proportionChart(
                $requests->groupBy(fn (ViewingRequest $row) => $row->incident_type->value),
                collect(IncidentType::cases())->mapWithKeys(fn (IncidentType $type) => [
                    $type->value => [
                        'label' => $type->label(),
                        'color' => $this->incidentColor($type),
                    ],
                ]),
            ),
            'outcomeChart' => $this->proportionChart(
                collect([
                    'pending' => $pending,
                    'approved' => $approved,
                    'rejected' => $rejected,
                    'no_footage' => $noFootage,
                ]),
                collect([
                    'pending' => ['label' => 'อยู่ระหว่างดำเนินการ', 'color' => '#d97706'],
                    'approved' => ['label' => 'เห็นชอบให้นัดดูภาพ', 'color' => '#047857'],
                    'rejected' => ['label' => 'ไม่เห็นชอบ', 'color' => '#be123c'],
                    'no_footage' => ['label' => 'ไม่พบภาพ / ไม่มีกล้อง', 'color' => '#78716c'],
                ]),
            ),
        ]);
    }

    public function export(): StreamedResponse
    {
        $rows = ViewingRequest::query()->with('user')->latest()->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['เลขที่', 'ประเภท', 'สถานะ', 'อาคาร', 'ผู้ยื่น', 'อีเมล']);
            foreach ($rows as $row) {
                fputcsv($out, [
                    $row->reference,
                    $row->incident_type->label(),
                    $row->status->label(),
                    $row->building,
                    $this->maskName($row->user->name),
                    $this->maskEmail($row->user->email),
                ]);
            }
            fclose($out);
        }, 'sci-safety-masked.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function audit(): View
    {
        return view('admin.audit', [
            'logs' => AuditLog::query()->with('user')->latest('id')->limit(100)->get(),
        ]);
    }

    /**
     * @param  Collection<string, Collection<int, mixed>>  $groups
     * @param  Collection<string, array{label: string, color: string}>  $meta
     * @return array{total: int, items: list<array{key: string, label: string, color: string, count: int, percent: float}>}
     */
    private function proportionChart(Collection $groups, Collection $meta): array
    {
        $items = [];
        $total = 0;

        foreach ($meta as $key => $info) {
            $count = $groups->get($key)?->count() ?? 0;
            $total += $count;
            if ($count > 0) {
                $items[] = [
                    'key' => $key,
                    'label' => $info['label'],
                    'color' => $info['color'],
                    'count' => $count,
                    'percent' => 0.0,
                ];
            }
        }

        foreach ($groups as $key => $group) {
            if ($meta->has($key)) {
                continue;
            }
            $count = $group->count();
            $total += $count;
            if ($count > 0) {
                $items[] = [
                    'key' => (string) $key,
                    'label' => (string) $key,
                    'color' => '#a8a29e',
                    'count' => $count,
                    'percent' => 0.0,
                ];
            }
        }

        foreach ($items as $index => $item) {
            $items[$index]['percent'] = $total === 0
                ? 0.0
                : round(($item['count'] / $total) * 100, 1);
        }

        usort($items, fn (array $a, array $b) => $b['count'] <=> $a['count']);

        return [
            'total' => $total,
            'items' => $items,
        ];
    }

    private function statusColor(RequestStatus $status): string
    {
        return match ($status) {
            RequestStatus::Submitted => '#d97706',
            RequestStatus::MoreInfo => '#ea580c',
            RequestStatus::PendingDirector => '#0369a1',
            RequestStatus::PendingDean => '#0f766e',
            RequestStatus::PendingPdpa => '#0f766e',
            RequestStatus::Approved => '#059669',
            RequestStatus::Scheduled => '#0284c7',
            RequestStatus::Viewed => '#0891b2',
            RequestStatus::Closed => '#57534e',
            RequestStatus::Rejected => '#be123c',
            RequestStatus::NoFootage => '#78716c',
            RequestStatus::ReferSecurity => '#c026d3',
        };
    }

    private function incidentColor(IncidentType $type): string
    {
        return match ($type) {
            IncidentType::LostProperty => '#d97706',
            IncidentType::Accident => '#e11d48',
            IncidentType::Exam => '#2563eb',
            IncidentType::External => '#0f766e',
            IncidentType::Urgent => '#b91c1c',
            IncidentType::Other => '#78716c',
        };
    }

    private function averageDays($closed): int
    {
        if ($closed->isEmpty()) {
            return 0;
        }

        $days = $closed->avg(fn (ViewingRequest $request) => $request->created_at->diffInDays($request->updated_at));

        return (int) round($days);
    }

    private function maskName(string $name): string
    {
        $first = mb_substr($name, 0, 1);

        return $first.str_repeat('*', max(2, mb_strlen($name) - 1));
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'***@'.$domain;
    }
}
