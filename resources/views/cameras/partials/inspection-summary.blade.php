@php
    /** @var array $summary */
@endphp

<section class="card page cam-panel" id="inspection-summary" aria-label="สรุปการตรวจและปัญหา">
    <div class="cam-panel-head">
        <span class="cam-panel-ico tone-amber"><x-icon name="chart" /></span>
        <div>
            <h2>สรุปการตรวจ / ปัญหาของกล้อง</h2>
            <p>ดูจำนวนรอบตรวจ ครั้งที่พบปัญหา และกล้องที่มีปัญหาบ่อยสุด ตามเดือนหรือปี</p>
        </div>
    </div>

    <form method="GET" action="{{ route('cameras.index') }}" class="inspect-filter">
        @foreach (request()->except(['inspect_mode', 'inspect_year', 'inspect_month']) as $key => $value)
            @if (is_scalar($value))
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endif
        @endforeach

        <label class="field">มุมมอง
            <select name="inspect_mode" onchange="this.form.submit()">
                <option value="month" @selected($summary['mode'] === 'month')>รายเดือน</option>
                <option value="year" @selected($summary['mode'] === 'year')>รายปี</option>
            </select>
        </label>

        @if ($summary['mode'] === 'year')
            <label class="field">ปี
                <select name="inspect_year" onchange="this.form.submit()">
                    @foreach ($summary['available_years'] as $year)
                        <option value="{{ $year }}" @selected($summary['year_ce'] === $year)>พ.ศ. {{ $year + 543 }}</option>
                    @endforeach
                </select>
            </label>
        @else
            <label class="field">เดือน
                <select name="inspect_month" onchange="this.form.submit()">
                    @forelse ($summary['available_months'] as $month)
                        <option value="{{ $month['value'] }}" @selected($summary['month'] === $month['value'])>{{ $month['label'] }}</option>
                    @empty
                        <option value="{{ now()->format('Y-m') }}">{{ now()->format('m/Y') }}</option>
                    @endforelse
                </select>
            </label>
        @endif
    </form>

    <p class="inspect-scope">
        กำลังสรุป
        @if ($summary['mode'] === 'month')
            เดือน <strong>{{ $summary['month_label'] ?? $summary['month'] }}</strong>
        @else
            ปี <strong>พ.ศ. {{ $summary['year_be'] }}</strong>
        @endif
    </p>

    <div class="inspect-kpis">
        <article>
            <span>รอบตรวจที่บันทึกแล้ว</span>
            <strong>{{ number_format($summary['rounds_total']) }}</strong>
            <small>จาก {{ $summary['cameras_inspected'] }} / {{ $summary['cameras_total'] }} กล้อง</small>
        </article>
        <article>
            <span>พบปัญหา</span>
            <strong>{{ number_format($summary['problems_total']) }}</strong>
            <small>ครั้งที่ผลตรวจไม่ปกติ</small>
        </article>
        <article>
            <span>เปิดงานซ่อม</span>
            <strong>{{ number_format($summary['repairs_total']) }}</strong>
            <small>นับทุกครั้งที่เปิด ticket</small>
        </article>
    </div>

    @if ($summary['top_problem_cameras'] !== [])
        <div class="inspect-top">
            <h3>กล้องที่มีปัญหาบ่อยสุด</h3>
            <ol>
                @foreach ($summary['top_problem_cameras'] as $row)
                    <li>
                        <strong>{{ $row['code'] }}</strong>
                        <span>{{ $row['name'] }} · {{ $row['building'] }}</span>
                        <em>ปัญหา {{ $row['problems'] }} · ซ่อม {{ $row['repairs'] }} · ตรวจ {{ $row['rounds'] }} รอบ</em>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif

    <div class="inspect-table-wrap">
        <h3>รายละเอียดตามกล้อง</h3>
        @if ($summary['by_camera'] === [])
            <p class="cam-empty">ยังไม่มีผลตรวจในช่วงที่เลือก</p>
        @else
            <table class="inspect-table">
                <thead>
                    <tr>
                        <th>รหัส</th>
                        <th>ชื่อ / อาคาร</th>
                        <th>รอบตรวจ</th>
                        <th>พบปัญหา</th>
                        <th>งานซ่อม</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($summary['by_camera'] as $row)
                        <tr class="{{ $row['problems'] > 0 ? 'has-problem' : '' }}">
                            <td><strong>{{ $row['code'] }}</strong></td>
                            <td>{{ $row['name'] }} · {{ $row['building'] }}</td>
                            <td>{{ $row['rounds'] }}</td>
                            <td>{{ $row['problems'] }}</td>
                            <td>{{ $row['repairs'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
</section>

@once
    @push('styles')
    <style>
        .inspect-filter {
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
            margin-bottom: 0.75rem;
        }
        .inspect-filter .field { min-width: 10rem; margin: 0; }
        .inspect-scope {
            margin: 0 0 0.75rem;
            padding: 0.55rem 0.75rem;
            border-radius: 10px;
            background: #fff7ed;
            color: #9a3412;
            font-size: 0.9rem;
        }
        .inspect-kpis {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 0.65rem;
            margin-bottom: 0.9rem;
        }
        .inspect-kpis article {
            border: 1px solid #fed7aa;
            border-radius: 12px;
            background: #fff;
            padding: 0.75rem 0.8rem;
        }
        .inspect-kpis span { color: var(--muted); font-size: 0.82rem; font-weight: 600; }
        .inspect-kpis strong { display: block; margin-top: 0.2rem; font-size: 1.4rem; }
        .inspect-kpis small { display: block; margin-top: 0.2rem; color: var(--muted); font-size: 0.78rem; }
        .inspect-top h3,
        .inspect-table-wrap h3 {
            margin: 0 0 0.5rem;
            font-size: 1rem;
        }
        .inspect-top ol {
            margin: 0 0 0.9rem;
            padding: 0;
            list-style: none;
            display: grid;
            gap: 0.45rem;
        }
        .inspect-top li {
            display: grid;
            gap: 0.1rem;
            padding: 0.55rem 0.7rem;
            border-radius: 10px;
            border: 1px solid #fecdd3;
            background: #fff1f2;
        }
        .inspect-top em { color: #9f1239; font-style: normal; font-size: 0.82rem; font-weight: 700; }
        .inspect-table-wrap { overflow-x: auto; }
        .inspect-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.9rem;
        }
        .inspect-table th,
        .inspect-table td {
            text-align: left;
            padding: 0.55rem 0.6rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .inspect-table th { color: var(--muted); font-size: 0.8rem; }
        .inspect-table tr.has-problem { background: #fff7ed; }
        .cam-panel-ico.tone-amber { background: #ea580c; color: #fff; }
        .cam-round-form { margin-top: 0.55rem; }
        .cam-inspect-card > form + .cam-round-form .btn { width: 100%; }
        .cam-inspect-top small { display: block; }
        @media (max-width: 800px) {
            .inspect-kpis { grid-template-columns: 1fr; }
        }
    </style>
    @endpush
@endonce
