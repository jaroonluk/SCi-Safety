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
     *   yearly: list<array{
     *     year_ce: int,
     *     year_be: int,
     *     requests: int,
     *     served: int,
     *     viewed: int,
     *     repairs: int,
     *     faults: int
     *   }>
     * }
     */
    public function summary(?int $years = 5): array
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
            years: max(1, $years),
            requests: $requests,
            servedStatuses: $servedStatuses,
            tickets: $tickets,
            faultInspections: $faultInspections,
        );

        return [
            'cameras_total' => $cameras->count(),
            'cameras_normal' => $cameras->where('status', 'normal')->count(),
            'cameras_faulty' => $cameras->whereIn('status', $faultyStatuses)->count(),
            'cameras_closed' => $cameras->where('status', 'closed')->count(),
            'open_repairs' => $tickets->where('status', '!=', 'done')->count(),
            'repairs_done' => $tickets->where('status', 'done')->count(),
            'gaps_total' => CoverageGap::query()->count(),
            'gaps_high' => CoverageGap::query()->where('priority', 'high')->count(),
            'requests_total' => $requests->count(),
            'requests_served' => $requests->whereIn('status', $servedStatuses)->count(),
            'requests_no_footage' => $requests->where('status', RequestStatus::NoFootage)->count(),
            'yearly' => $yearly,
        ];
    }

    /**
     * @param  Collection<int, ViewingRequest>  $requests
     * @param  list<RequestStatus>  $servedStatuses
     * @param  Collection<int, RepairTicket>  $tickets
     * @param  Collection<int, CameraInspection>  $faultInspections
     * @return list<array{year_ce: int, year_be: int, requests: int, served: int, viewed: int, repairs: int, faults: int}>
     */
    private function yearlyRows(
        int $years,
        Collection $requests,
        array $servedStatuses,
        Collection $tickets,
        Collection $faultInspections,
    ): array {
        $current = (int) now()->format('Y');
        $rows = [];

        for ($year = $current - ($years - 1); $year <= $current; $year++) {
            $start = Carbon::create($year, 1, 1)->startOfDay();
            $end = Carbon::create($year, 12, 31)->endOfDay();

            $yearRequests = $requests->filter(
                fn (ViewingRequest $row) => $row->created_at !== null
                    && $row->created_at->between($start, $end)
            );

            $rows[] = [
                'year_ce' => $year,
                'year_be' => $year + 543,
                'requests' => $yearRequests->count(),
                'served' => $yearRequests->whereIn('status', $servedStatuses)->count(),
                'viewed' => $yearRequests->whereIn('status', [
                    RequestStatus::Viewed,
                    RequestStatus::Closed,
                ])->count(),
                'repairs' => $tickets->filter(
                    fn (RepairTicket $row) => $row->created_at !== null
                        && $row->created_at->between($start, $end)
                )->count(),
                'faults' => $faultInspections->filter(
                    fn (CameraInspection $row) => $row->created_at !== null
                        && $row->created_at->between($start, $end)
                )->count(),
            ];
        }

        return $rows;
    }
}
