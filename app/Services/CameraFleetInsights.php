<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Models\Camera;
use App\Models\CameraInspection;
use App\Models\CoverageGap;
use App\Models\RepairTicket;
use App\Models\ViewingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CameraFleetInsights
{
    /**
     * @return array{
     *   cameras_total: int,
     *   cameras_normal: int,
     *   cameras_faulty: int,
     *   cameras_closed: int,
     *   open_repairs: int,
     *   repairs_done: int,
     *   gaps_total: int,
     *   gaps_high: int,
     *   requests_total: int,
     *   requests_served: int,
     *   requests_no_footage: int,
     *   selected_year_ce: int|null,
     *   selected_year_be: int|null,
     *   yearly: list<array{
     *     year_ce: int,
     *     year_be: int,
     *     requests: int,
     *     served: int,
     *     viewed: int,
     *     no_footage: int,
     *     repairs: int,
     *     repairs_open: int,
     *     repairs_done: int,
     *     faults: int
     *   }>
     * }
     */
    public function summary(?int $selectedYear = null): array
    {
        $cameras = Camera::query()->get(['id', 'status']);
        $faultyStatuses = ['broken', 'waiting_repair'];

        $servedStatuses = [
            RequestStatus::Approved,
            RequestStatus::Scheduled,
            RequestStatus::Viewed,
            RequestStatus::Closed,
        ];

        $requests = ViewingRequest::query()->get(['id', 'status', 'created_at']);
        $tickets = RepairTicket::query()->get(['id', 'status', 'created_at']);
        $faultInspections = CameraInspection::query()
            ->whereNotNull('result')
            ->where('result', '!=', 'normal')
            ->get(['id', 'created_at', 'result']);

        $yearly = $this->yearlyRows(
            requests: $requests,
            servedStatuses: $servedStatuses,
            tickets: $tickets,
            faultInspections: $faultInspections,
        );

        $availableYears = array_column($yearly, 'year_ce');
        $resolvedYear = $selectedYear !== null && in_array($selectedYear, $availableYears, true)
            ? $selectedYear
            : ($availableYears[0] ?? null);

        $selectedRow = $resolvedYear === null
            ? null
            : collect($yearly)->firstWhere('year_ce', $resolvedYear);

        return [
            'cameras_total' => $cameras->count(),
            'cameras_normal' => $cameras->where('status', 'normal')->count(),
            'cameras_faulty' => $cameras->whereIn('status', $faultyStatuses)->count(),
            'cameras_closed' => $cameras->where('status', 'closed')->count(),
            'open_repairs' => $selectedRow['repairs_open'] ?? 0,
            'repairs_done' => $selectedRow['repairs_done'] ?? 0,
            'gaps_total' => CoverageGap::query()->count(),
            'gaps_high' => CoverageGap::query()->where('priority', 'high')->count(),
            'requests_total' => $selectedRow['requests'] ?? 0,
            'requests_served' => $selectedRow['served'] ?? 0,
            'requests_no_footage' => $selectedRow['no_footage'] ?? 0,
            'selected_year_ce' => $resolvedYear,
            'selected_year_be' => $resolvedYear !== null ? $resolvedYear + 543 : null,
            'yearly' => $yearly,
        ];
    }

    /**
     * @param  Collection<int, ViewingRequest>  $requests
     * @param  list<RequestStatus>  $servedStatuses
     * @param  Collection<int, RepairTicket>  $tickets
     * @param  Collection<int, CameraInspection>  $faultInspections
     * @return list<array{
     *   year_ce: int,
     *   year_be: int,
     *   requests: int,
     *   served: int,
     *   viewed: int,
     *   no_footage: int,
     *   repairs: int,
     *   repairs_open: int,
     *   repairs_done: int,
     *   faults: int
     * }>
     */
    private function yearlyRows(
        Collection $requests,
        array $servedStatuses,
        Collection $tickets,
        Collection $faultInspections,
    ): array {
        $years = collect()
            ->merge($requests->pluck('created_at'))
            ->merge($tickets->pluck('created_at'))
            ->merge($faultInspections->pluck('created_at'))
            ->filter()
            ->map(fn ($date) => (int) Carbon::parse($date)->format('Y'))
            ->unique()
            ->sortDesc()
            ->values();

        $rows = [];

        foreach ($years as $year) {
            $start = Carbon::create($year, 1, 1)->startOfDay();
            $end = Carbon::create($year, 12, 31)->endOfDay();

            $yearRequests = $requests->filter(
                fn (ViewingRequest $row) => $row->created_at !== null
                    && $row->created_at->between($start, $end)
            );
            $yearTickets = $tickets->filter(
                fn (RepairTicket $row) => $row->created_at !== null
                    && $row->created_at->between($start, $end)
            );
            $yearFaults = $faultInspections->filter(
                fn (CameraInspection $row) => $row->created_at !== null
                    && $row->created_at->between($start, $end)
            )->count();

            $requestCount = $yearRequests->count();
            $repairCount = $yearTickets->count();

            if ($requestCount === 0 && $repairCount === 0 && $yearFaults === 0) {
                continue;
            }

            $rows[] = [
                'year_ce' => $year,
                'year_be' => $year + 543,
                'requests' => $requestCount,
                'served' => $yearRequests->whereIn('status', $servedStatuses)->count(),
                'viewed' => $yearRequests->whereIn('status', [
                    RequestStatus::Viewed,
                    RequestStatus::Closed,
                ])->count(),
                'no_footage' => $yearRequests->where('status', RequestStatus::NoFootage)->count(),
                'repairs' => $repairCount,
                'repairs_open' => $yearTickets->where('status', '!=', 'done')->count(),
                'repairs_done' => $yearTickets->where('status', 'done')->count(),
                'faults' => $yearFaults,
            ];
        }

        return $rows;
    }
}
