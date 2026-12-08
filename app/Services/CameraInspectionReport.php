<?php

namespace App\Services;

use App\Models\Camera;
use App\Models\CameraInspection;
use Illuminate\Support\Collection;

class CameraInspectionReport
{
    /**
     * @return array{
     *   mode: 'month'|'year',
     *   year_ce: int,
     *   year_be: int,
     *   month: string|null,
     *   month_label: string|null,
     *   available_years: list<int>,
     *   available_months: list<array{value: string, label: string}>,
     *   rounds_total: int,
     *   cameras_inspected: int,
     *   cameras_total: int,
     *   problems_total: int,
     *   repairs_total: int,
     *   by_camera: list<array{
     *     camera_id: int,
     *     code: string,
     *     name: string,
     *     building: string,
     *     rounds: int,
     *     problems: int,
     *     repairs: int
     *   }>,
     *   top_problem_cameras: list<array{
     *     camera_id: int,
     *     code: string,
     *     name: string,
     *     building: string,
     *     rounds: int,
     *     problems: int,
     *     repairs: int
     *   }>
     * }
     */
    public function summarize(?string $mode = null, ?int $year = null, ?string $month = null): array
    {
        $mode = in_array($mode, ['month', 'year'], true) ? $mode : 'month';
        $availableMonths = $this->availableMonths();
        $availableYears = $this->availableYears($availableMonths);

        $year = $year ?: (int) now()->format('Y');
        if ($availableYears !== [] && ! in_array($year, $availableYears, true)) {
            $year = $availableYears[0];
        }

        $month = $month ?: now()->format('Y-m');
        $monthValues = array_column($availableMonths, 'value');
        if ($mode === 'month') {
            if ($monthValues !== [] && ! in_array($month, $monthValues, true)) {
                $month = $monthValues[0];
            }
            if (! str_starts_with($month, (string) $year)) {
                $match = collect($availableMonths)->first(
                    fn (array $row) => str_starts_with($row['value'], (string) $year)
                );
                $month = $match['value'] ?? $month;
                $year = (int) substr((string) $month, 0, 4);
            }
        }

        $inspections = CameraInspection::query()
            ->with(['camera', 'tickets'])
            ->whereNotNull('result')
            ->when($mode === 'month', fn ($q) => $q->where('period', $month))
            ->when($mode === 'year', fn ($q) => $q->where('period', 'like', $year.'-%'))
            ->get();

        $byCamera = $this->groupByCamera($inspections);
        $top = collect($byCamera)
            ->filter(fn (array $row) => $row['problems'] > 0)
            ->sortByDesc(fn (array $row) => [$row['problems'], $row['repairs'], $row['rounds']])
            ->values()
            ->take(10)
            ->all();

        $monthLabel = null;
        if ($mode === 'month' && preg_match('/^(\d{4})-(\d{2})$/', $month, $m) === 1) {
            $monthLabel = $m[2].'/'.$m[1].' (พ.ศ. '.(((int) $m[1]) + 543).')';
        }

        return [
            'mode' => $mode,
            'year_ce' => $year,
            'year_be' => $year + 543,
            'month' => $mode === 'month' ? $month : null,
            'month_label' => $monthLabel,
            'available_years' => $availableYears,
            'available_months' => $availableMonths,
            'rounds_total' => $inspections->count(),
            'cameras_inspected' => $inspections->pluck('camera_id')->unique()->count(),
            'cameras_total' => Camera::query()->count(),
            'problems_total' => $inspections->where('result', '!=', 'normal')->count(),
            'repairs_total' => $inspections->sum(fn (CameraInspection $row) => $row->tickets->count()),
            'by_camera' => $byCamera,
            'top_problem_cameras' => $top,
        ];
    }

    /**
     * @param  Collection<int, CameraInspection>  $inspections
     * @return list<array{camera_id: int, code: string, name: string, building: string, rounds: int, problems: int, repairs: int}>
     */
    private function groupByCamera(Collection $inspections): array
    {
        return $inspections
            ->groupBy('camera_id')
            ->map(function (Collection $rows) {
                /** @var CameraInspection $first */
                $first = $rows->first();
                $camera = $first->camera;

                return [
                    'camera_id' => (int) $first->camera_id,
                    'code' => $camera?->code ?? '-',
                    'name' => $camera?->name ?? '-',
                    'building' => $camera?->building ?? '-',
                    'rounds' => $rows->count(),
                    'problems' => $rows->where('result', '!=', 'normal')->count(),
                    'repairs' => $rows->sum(fn (CameraInspection $row) => $row->tickets->count()),
                ];
            })
            ->sortByDesc(fn (array $row) => [$row['problems'], $row['rounds']])
            ->values()
            ->all();
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableMonths(): array
    {
        return CameraInspection::query()
            ->whereNotNull('result')
            ->distinct()
            ->orderByDesc('period')
            ->pluck('period')
            ->filter()
            ->map(function (string $period) {
                [$y, $m] = array_pad(explode('-', $period, 2), 2, '01');

                return [
                    'value' => $period,
                    'label' => $m.'/'.$y.' · พ.ศ. '.(((int) $y) + 543),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  list<array{value: string, label: string}>  $months
     * @return list<int>
     */
    private function availableYears(array $months): array
    {
        $years = collect($months)
            ->map(fn (array $row) => (int) substr($row['value'], 0, 4))
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        if ($years === []) {
            $years[] = (int) now()->format('Y');
        }

        return $years;
    }
}
