@php
    /** @var array $fleet */
    $compact = $compact ?? false;
    $yearValues = collect($fleet['yearly'])->flatMap(fn ($row) => [
        $row['requests'],
        $row['repairs'] + $row['faults'],
    ])->all();
    $maxBar = max(1, ...($yearValues ?: [0]));
    $selectedYear = $fleet['selected_year_ce'] ?? null;
    $selectedBe = $fleet['selected_year_be'] ?? null;
    $yearRoute = $compact ? 'reports.index' : 'cameras.index';
@endphp

<section class="fleet-value {{ $compact ? 'is-compact' : '' }}" id="fleet-value" aria-label="สถิติความคุ้มค่ากล้องวงจรปิด">
    <div class="fleet-value-head">
        <div>
            <p class="fleet-kicker"><x-icon name="chart" /> ความคุ้มค่าของระบบกล้อง</p>
            <h2>{{ $compact ? 'สถิติกล้องและบริการขอดูภาพ' : 'แดชบอร์ดความคุ้มค่ากล้องวงจรปิด' }}</h2>
            <p>สรุปจำนวนกล้อง การชำรุด/ซ่อม และการใช้บริการขอดูภาพ เพื่อประกอบการวางแผนและงบประมาณ</p>
        </div>
        <div class="fleet-head-actions">
            @if (count($fleet['yearly']) > 0)
                <form method="GET" action="{{ route($yearRoute) }}" class="fleet-year-picker">
                    @foreach (request()->except('year') as $key => $value)
                        @if (is_scalar($value))
                            <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                        @endif
                    @endforeach
                    <label for="fleet-year-select">เลือกปี</label>
                    <select id="fleet-year-select" name="year" onchange="this.form.submit()">
                        @foreach ($fleet['yearly'] as $row)
                            <option value="{{ $row['year_ce'] }}" @selected($selectedYear === $row['year_ce'])>
                                พ.ศ. {{ $row['year_be'] }}
                            </option>
                        @endforeach
                    </select>
                </form>
            @endif
            @unless ($compact)
                <a class="btn btn-quiet" href="{{ route('reports.index', array_filter(['year' => $selectedYear])) }}#fleet-value"><x-icon name="chart" /> เปิดรายงานเต็ม</a>
            @endunless
        </div>
    </div>

    @if ($selectedBe)
        <p class="fleet-year-banner">กำลังแสดงข้อมูลปี <strong>พ.ศ. {{ $selectedBe }}</strong> · ปีที่มีข้อมูลเท่านั้น และเรียงปีล่าสุดไว้บนสุด</p>
    @else
        <p class="fleet-year-banner">ยังไม่มีข้อมูลรายปีของคำขอดูภาพหรือการซ่อม</p>
    @endif

    <div class="fleet-kpis">
        <article>
            <span><x-icon name="camera" /> กล้องทั้งหมด</span>
            <strong>{{ number_format($fleet['cameras_total']) }}</strong>
            <small>ปกติ {{ $fleet['cameras_normal'] }} · ชำรุด/รอซ่อม {{ $fleet['cameras_faulty'] }} · ปิด {{ $fleet['cameras_closed'] }}</small>
        </article>
        <article>
            <span><x-icon name="wrench" /> งานซ่อม{{ $selectedBe ? ' ปี '.$selectedBe : '' }}</span>
            <strong>{{ number_format($fleet['open_repairs'] + $fleet['repairs_done']) }}</strong>
            <small>ค้าง {{ $fleet['open_repairs'] }} · ซ่อมเสร็จ {{ $fleet['repairs_done'] }}</small>
        </article>
        <article>
            <span><x-icon name="clipboard" /> คำขอดูภาพ{{ $selectedBe ? ' ปี '.$selectedBe : '' }}</span>
            <strong>{{ number_format($fleet['requests_total']) }}</strong>
            <small>ให้บริการได้ {{ $fleet['requests_served'] }} · ไม่พบภาพ {{ $fleet['requests_no_footage'] }}</small>
        </article>
        <article>
            <span><x-icon name="alert" /> จุดเสี่ยงไม่มีกล้อง</span>
            <strong>{{ number_format($fleet['gaps_total']) }}</strong>
            <small>ความสำคัญสูง {{ $fleet['gaps_high'] }} จุด</small>
        </article>
    </div>

    <div class="fleet-year-grid">
        <article class="fleet-year-card">
            <h3>การใช้บริการขอดูภาพรายปี</h3>
            <p>แสดงเฉพาะปีที่มีข้อมูล · ปีล่าสุดอยู่บนสุด · คลิกปีเพื่อดูแดชบอร์ด</p>
            @if (count($fleet['yearly']) === 0)
                <p class="fleet-empty">ยังไม่มีคำขอดูภาพในปีใด</p>
            @else
                <ul class="fleet-bars">
                    @foreach ($fleet['yearly'] as $row)
                        <li class="{{ $selectedYear === $row['year_ce'] ? 'is-selected' : '' }}">
                            <a class="fleet-year-link" href="{{ route($yearRoute, array_merge(request()->except('year'), ['year' => $row['year_ce']])) }}#fleet-value">
                                <div class="fleet-bar-label">
                                    <strong>พ.ศ. {{ $row['year_be'] }}</strong>
                                    <em>{{ $row['requests'] }} คำขอ · บริการได้ {{ $row['served'] }} · ดูภาพแล้ว {{ $row['viewed'] }}</em>
                                </div>
                                <div class="fleet-bar-track">
                                    <span class="is-request" style="width: {{ round(($row['requests'] / $maxBar) * 100) }}%"></span>
                                    <span class="is-served" style="width: {{ round(($row['served'] / $maxBar) * 100) }}%"></span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>

        <article class="fleet-year-card">
            <h3>การชำรุด / ซ่อมรายปี</h3>
            <p>แสดงเฉพาะปีที่มีข้อมูล · ปีล่าสุดอยู่บนสุด · คลิกปีเพื่อดูแดชบอร์ด</p>
            @if (count($fleet['yearly']) === 0)
                <p class="fleet-empty">ยังไม่มีการชำรุดหรืองานซ่อมในปีใด</p>
            @else
                <ul class="fleet-bars">
                    @foreach ($fleet['yearly'] as $row)
                        @php $issueCount = $row['repairs'] + $row['faults']; @endphp
                        <li class="{{ $selectedYear === $row['year_ce'] ? 'is-selected' : '' }}">
                            <a class="fleet-year-link" href="{{ route($yearRoute, array_merge(request()->except('year'), ['year' => $row['year_ce']])) }}#fleet-value">
                                <div class="fleet-bar-label">
                                    <strong>พ.ศ. {{ $row['year_be'] }}</strong>
                                    <em>ซ่อม {{ $row['repairs'] }} · พบผิดปกติ {{ $row['faults'] }}</em>
                                </div>
                                <div class="fleet-bar-track">
                                    <span class="is-repair" style="width: {{ round(($issueCount / $maxBar) * 100) }}%"></span>
                                </div>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>
    </div>

    <p class="fleet-note">
        @if ($selectedBe)
            ปี พ.ศ. {{ $selectedBe }}: คำขอดูภาพ {{ number_format($fleet['requests_total']) }} ครั้ง ให้บริการได้ {{ number_format($fleet['requests_served']) }} ครั้ง
            · งานซ่อม {{ number_format($fleet['open_repairs'] + $fleet['repairs_done']) }} ครั้ง
            · กล้องในระบบปัจจุบัน {{ number_format($fleet['cameras_total']) }} ตัว
            · จุดเสี่ยง {{ number_format($fleet['gaps_total']) }} จุด
        @else
            กล้องในระบบปัจจุบัน {{ number_format($fleet['cameras_total']) }} ตัว · จุดเสี่ยง {{ number_format($fleet['gaps_total']) }} จุด · ยังไม่มีข้อมูลรายปี
        @endif
    </p>
</section>

@once
    @push('styles')
    <style>
        .fleet-value {
            border-radius: 16px;
            border: 1px solid #99f6e4;
            background: linear-gradient(180deg, #f0fdfa 0%, #ffffff 42%);
            padding: 1rem 1.1rem 1.15rem;
            display: grid;
            gap: 0.95rem;
        }
        .fleet-value-head {
            display: flex;
            justify-content: space-between;
            gap: 0.75rem;
            align-items: flex-start;
            flex-wrap: wrap;
        }
        .fleet-head-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 0.55rem;
            align-items: center;
        }
        .fleet-year-picker {
            display: inline-flex;
            align-items: center;
            gap: 0.45rem;
            border: 1px solid #99f6e4;
            background: #fff;
            border-radius: 999px;
            padding: 0.35rem 0.7rem;
        }
        .fleet-year-picker label {
            font-size: 0.82rem;
            font-weight: 700;
            color: #0f766e;
        }
        .fleet-year-picker select {
            border: 0;
            background: transparent;
            font-weight: 700;
            color: #134e4a;
            min-width: 7rem;
        }
        .fleet-year-banner {
            margin: 0;
            padding: 0.55rem 0.75rem;
            border-radius: 10px;
            background: #ecfdf5;
            color: #115e59;
            font-size: 0.9rem;
        }
        .fleet-kicker {
            margin: 0 0 0.25rem;
            color: #0f766e;
            font-weight: 700;
            font-size: 0.86rem;
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
        }
        .fleet-kicker .icon { width: 1rem; height: 1rem; }
        .fleet-value-head h2 { margin: 0; font-size: 1.2rem; }
        .fleet-value-head p { margin: 0.25rem 0 0; color: var(--muted); max-width: 42rem; }
        .fleet-kpis {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 0.65rem;
        }
        .fleet-kpis article {
            border: 1px solid #ccfbf1;
            border-radius: 12px;
            background: #fff;
            padding: 0.75rem 0.8rem;
        }
        .fleet-kpis span {
            display: inline-flex;
            align-items: center;
            gap: 0.3rem;
            color: var(--muted);
            font-size: 0.82rem;
            font-weight: 600;
        }
        .fleet-kpis span .icon { width: 0.95rem; height: 0.95rem; color: #0f766e; }
        .fleet-kpis strong {
            display: block;
            margin-top: 0.25rem;
            font-size: 1.45rem;
            line-height: 1.1;
        }
        .fleet-kpis small {
            display: block;
            margin-top: 0.25rem;
            color: var(--muted);
            font-size: 0.78rem;
        }
        .fleet-year-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 0.75rem;
        }
        .fleet-year-card {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            background: #fff;
            padding: 0.85rem 0.9rem;
        }
        .fleet-year-card h3 { margin: 0 0 0.2rem; font-size: 1rem; }
        .fleet-year-card > p { margin: 0 0 0.75rem; color: var(--muted); font-size: 0.86rem; }
        .fleet-empty {
            margin: 0;
            color: var(--muted);
            font-size: 0.9rem;
            padding: 0.6rem 0;
        }
        .fleet-bars { list-style: none; margin: 0; padding: 0; display: grid; gap: 0.55rem; }
        .fleet-bars li.is-selected {
            border-radius: 10px;
            background: #f0fdfa;
            outline: 1px solid #5eead4;
        }
        .fleet-year-link {
            display: block;
            padding: 0.45rem 0.5rem;
            border-radius: 10px;
            color: inherit;
            text-decoration: none;
        }
        .fleet-year-link:hover {
            background: #f8fafc;
        }
        .fleet-bars li.is-selected .fleet-year-link:hover {
            background: transparent;
        }
        .fleet-bar-label {
            display: flex;
            justify-content: space-between;
            gap: 0.5rem;
            align-items: baseline;
            margin-bottom: 0.2rem;
        }
        .fleet-bar-label strong { font-size: 0.92rem; }
        .fleet-bar-label em { color: var(--muted); font-style: normal; font-size: 0.78rem; }
        .fleet-bar-track {
            position: relative;
            height: 0.55rem;
            border-radius: 999px;
            background: #f1f5f9;
            overflow: hidden;
        }
        .fleet-bar-track span {
            position: absolute;
            left: 0;
            top: 0;
            bottom: 0;
            border-radius: 999px;
            min-width: 0;
        }
        .fleet-bar-track .is-request { background: #94a3b8; opacity: 0.55; }
        .fleet-bar-track .is-served { background: #0f766e; }
        .fleet-bar-track .is-repair { background: #ea580c; }
        .fleet-note {
            margin: 0;
            color: #0f766e;
            background: #ecfdf5;
            border-radius: 10px;
            padding: 0.7rem 0.8rem;
            font-size: 0.9rem;
        }
        @media (max-width: 980px) {
            .fleet-kpis { grid-template-columns: 1fr 1fr; }
            .fleet-year-grid { grid-template-columns: 1fr; }
        }
        @media (max-width: 640px) {
            .fleet-kpis { grid-template-columns: 1fr; }
            .fleet-bar-label { flex-direction: column; align-items: flex-start; }
            .fleet-year-picker { width: 100%; justify-content: space-between; }
        }
    </style>
    @endpush
@endonce
