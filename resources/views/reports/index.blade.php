@extends('layouts.app')

@section('title', 'รายงาน')

@section('content')
    @php
        $donut = function (array $chart, float $size = 196): array {
            $radius = 68;
            $circumference = 2 * M_PI * $radius;
            $offset = 0.0;
            $segments = [];
            foreach ($chart['items'] as $item) {
                $length = $chart['total'] === 0 ? 0 : ($item['count'] / $chart['total']) * $circumference;
                $segments[] = [
                    ...$item,
                    'dash' => round($length, 2),
                    'gap' => round($circumference - $length, 2),
                    'offset' => round(-$offset, 2),
                ];
                $offset += $length;
            }

            return compact('radius', 'circumference', 'segments', 'size');
        };
        $statusDonut = $donut($statusChart);
        $incidentDonut = $donut($incidentChart);
        $topOutcome = $outcomeChart['items'][0] ?? null;
    @endphp

    <section class="card page report-page">
        <header class="report-hero">
            <div>
                <p class="report-kicker">ภาพรวมสำหรับผู้บริหาร</p>
                <h1>รายงานสำหรับผู้บริหาร</h1>
                <p class="report-lead">ดูสัดส่วนสถานะ ประเภทเหตุการณ์ และผลพิจารณาแบบสรุปเร็ว พร้อมจุดบกพร่องกล้องสำหรับประกอบงบประมาณ</p>
            </div>
            <div class="report-actions">
                <a class="btn btn-solid" href="{{ route('reports.export') }}">ส่งออก Excel โดยซ่อนข้อมูลส่วนบุคคล</a>
                <button class="btn btn-quiet" type="button" onclick="window.print()">พิมพ์รายงานเป็น PDF</button>
            </div>
        </header>

        <div class="report-kpis">
            <article class="report-kpi">
                <span>คำขอทั้งหมด</span>
                <strong>{{ number_format($total) }}</strong>
            </article>
            <article class="report-kpi tone-warn">
                <span>ค้างดำเนินการ</span>
                <strong>{{ number_format($pending) }}</strong>
            </article>
            <article class="report-kpi tone-ok">
                <span>สัดส่วนเห็นชอบให้นัดดูภาพ</span>
                <strong>{{ $approvalRate }}%</strong>
            </article>
            <article class="report-kpi">
                <span>ระยะเวลาเฉลี่ยจนปิดเรื่อง</span>
                <strong>{{ $averageDays }} <small>วัน</small></strong>
            </article>
            <article class="report-kpi">
                <span>กล้องในทะเบียน</span>
                <strong>{{ number_format($cameras) }}</strong>
            </article>
            <article class="report-kpi tone-danger">
                <span>งานซ่อมที่ยังไม่เสร็จ</span>
                <strong>{{ number_format($openTickets) }}</strong>
            </article>
        </div>

        @include('partials.fleet-value', ['fleet' => $fleet, 'compact' => true])

        <div class="report-charts">
            <article class="chart-card">
                <div class="chart-card-head">
                    <h2>สัดส่วนตามสถานะคำขอ</h2>
                    <p>ดูว่าคำขอส่วนใหญ่ค้างอยู่ขั้นใด</p>
                </div>
                @if ($statusChart['total'] === 0)
                    <p class="chart-empty">ยังไม่มีคำขอในระบบ</p>
                @else
                    <div class="donut-layout">
                        <div class="donut-wrap" style="--size: {{ $statusDonut['size'] }}px">
                            <svg viewBox="0 0 200 200" role="img" aria-label="กราฟวงกลมสถานะคำขอ">
                                <circle class="donut-track" cx="100" cy="100" r="{{ $statusDonut['radius'] }}"></circle>
                                @foreach ($statusDonut['segments'] as $segment)
                                    <circle
                                        class="donut-segment"
                                        cx="100" cy="100" r="{{ $statusDonut['radius'] }}"
                                        stroke="{{ $segment['color'] }}"
                                        stroke-dasharray="{{ $segment['dash'] }} {{ $segment['gap'] }}"
                                        stroke-dashoffset="{{ $segment['offset'] }}"
                                    ></circle>
                                @endforeach
                            </svg>
                            <div class="donut-center">
                                <strong>{{ number_format($statusChart['total']) }}</strong>
                                <span>คำขอ</span>
                            </div>
                        </div>
                        <ul class="chart-legend">
                            @foreach ($statusChart['items'] as $item)
                                <li>
                                    <span class="swatch" style="background:{{ $item['color'] }}"></span>
                                    <div>
                                        <strong>{{ $item['label'] }}</strong>
                                        <em>{{ $item['count'] }} รายการ · {{ $item['percent'] }}%</em>
                                    </div>
                                    <b>{{ $item['percent'] }}%</b>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </article>

            <article class="chart-card">
                <div class="chart-card-head">
                    <h2>สัดส่วนตามประเภทเหตุการณ์</h2>
                    <p>เห็นว่าเรื่องใดถูกยื่นบ่อยที่สุด</p>
                </div>
                @if ($incidentChart['total'] === 0)
                    <p class="chart-empty">ยังไม่มีคำขอในระบบ</p>
                @else
                    <div class="donut-layout">
                        <div class="donut-wrap" style="--size: {{ $incidentDonut['size'] }}px">
                            <svg viewBox="0 0 200 200" role="img" aria-label="กราฟวงกลมประเภทเหตุการณ์">
                                <circle class="donut-track" cx="100" cy="100" r="{{ $incidentDonut['radius'] }}"></circle>
                                @foreach ($incidentDonut['segments'] as $segment)
                                    <circle
                                        class="donut-segment"
                                        cx="100" cy="100" r="{{ $incidentDonut['radius'] }}"
                                        stroke="{{ $segment['color'] }}"
                                        stroke-dasharray="{{ $segment['dash'] }} {{ $segment['gap'] }}"
                                        stroke-dashoffset="{{ $segment['offset'] }}"
                                    ></circle>
                                @endforeach
                            </svg>
                            <div class="donut-center">
                                <strong>{{ number_format($incidentChart['total']) }}</strong>
                                <span>คำขอ</span>
                            </div>
                        </div>
                        <ul class="chart-legend">
                            @foreach ($incidentChart['items'] as $item)
                                <li>
                                    <span class="swatch" style="background:{{ $item['color'] }}"></span>
                                    <div>
                                        <strong>{{ $item['label'] }}</strong>
                                        <em>{{ $item['count'] }} รายการ · {{ $item['percent'] }}%</em>
                                    </div>
                                    <b>{{ $item['percent'] }}%</b>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </article>
        </div>

        <article class="chart-card outcome-card">
            <div class="chart-card-head">
                <div>
                    <h2>ผลภาพรวมของคำขอ</h2>
                    <p>เปรียบเทียบสัดส่วนคำขอค้าง อนุมัติ ไม่เห็นชอบ และไม่พบภาพ</p>
                </div>
                @if ($topOutcome)
                    <p class="outcome-highlight">
                        สัดส่วนสูงสุด · <strong>{{ $topOutcome['label'] }}</strong> {{ $topOutcome['percent'] }}%
                    </p>
                @endif
            </div>

            @if ($outcomeChart['total'] === 0)
                <p class="chart-empty">ยังไม่มีคำขอในระบบ</p>
            @else
                <div class="stack-bar" role="img" aria-label="แถบสัดส่วนผลภาพรวม">
                    @foreach ($outcomeChart['items'] as $item)
                        <span
                            title="{{ $item['label'] }} {{ $item['percent'] }}%"
                            style="width: {{ max($item['percent'], 0) }}%; background: {{ $item['color'] }}"
                        ></span>
                    @endforeach
                </div>
                <ul class="bar-list">
                    @foreach ($outcomeChart['items'] as $item)
                        <li>
                            <div class="bar-meta">
                                <span class="swatch" style="background:{{ $item['color'] }}"></span>
                                <strong>{{ $item['label'] }}</strong>
                                <em>{{ $item['count'] }} รายการ</em>
                                <b>{{ $item['percent'] }}%</b>
                            </div>
                            <div class="bar-track">
                                <div class="bar-fill" style="width: {{ $item['percent'] }}%; background: {{ $item['color'] }}"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </article>

        <article class="chart-card gaps-card">
            <div class="chart-card-head">
                <h2>จุดบกพร่องของกล้องเพื่อประกอบคำของบประมาณ</h2>
                <p>รายการจากคำขอที่ไม่พบภาพหรือไม่มีกล้องครอบคลุม</p>
            </div>
            @forelse ($gaps as $gap)
                <div class="gap-row">
                    <div>
                        <strong>{{ $gap->building }} · {{ $gap->location }}</strong>
                        <span>{{ $gap->reason }}</span>
                    </div>
                    <em class="gap-priority is-{{ $gap->priority }}">ความสำคัญ {{ $gap->priority }}</em>
                </div>
            @empty
                <p class="chart-empty">ยังไม่มีจุดบกพร่องที่บันทึกจากคำขอ</p>
            @endforelse
        </article>
    </section>
@endsection

@push('styles')
<style>
    .report-page { display: grid; gap: 1rem; }
    .report-hero {
        display: flex;
        justify-content: space-between;
        gap: 1rem;
        align-items: flex-start;
        flex-wrap: wrap;
    }
    .report-kicker {
        margin: 0 0 0.25rem;
        color: var(--help);
        font-weight: 700;
        font-size: 0.92rem;
    }
    .report-hero h1 { margin: 0 0 0.35rem; }
    .report-lead {
        margin: 0;
        color: var(--muted);
        max-width: 40rem;
    }
    .report-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 0.55rem;
    }

    .report-kpis {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 0.75rem;
    }
    .report-kpi {
        padding: 0.95rem 1rem;
        border-radius: 14px;
        border: 1px solid #fecdd3;
        background: linear-gradient(180deg, #fff1f2 0%, #ffffff 70%);
    }
    .report-kpi.tone-warn { border-color: #fcd34d; background: linear-gradient(180deg, #fffbeb 0%, #ffffff 70%); }
    .report-kpi.tone-ok { border-color: #a7f3d0; background: linear-gradient(180deg, #ecfdf5 0%, #ffffff 70%); }
    .report-kpi.tone-danger { border-color: #fecdd3; background: linear-gradient(180deg, #fff1f2 0%, #ffffff 70%); }
    .report-kpi span {
        display: block;
        color: var(--muted);
        font-size: 0.9rem;
        font-weight: 600;
        margin-bottom: 0.25rem;
    }
    .report-kpi strong {
        font-size: 1.7rem;
        line-height: 1.15;
        color: var(--ink);
    }
    .report-kpi small {
        font-size: 0.95rem;
        color: var(--muted);
        font-weight: 600;
    }

    .report-charts {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 0.85rem;
    }
    .chart-card {
        padding: 1.05rem 1.1rem 1.15rem;
        border-radius: 16px;
        border: 1px solid var(--line);
        background: #fff;
    }
    .chart-card-head {
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
        align-items: flex-start;
        margin-bottom: 0.95rem;
        flex-wrap: wrap;
    }
    .chart-card-head h2 {
        margin: 0 0 0.2rem;
        font-size: 1.12rem;
    }
    .chart-card-head p {
        margin: 0;
        color: var(--muted);
    }
    .chart-empty {
        margin: 0;
        color: var(--muted);
        padding: 1rem 0;
    }

    .donut-layout {
        display: grid;
        grid-template-columns: auto 1fr;
        gap: 1rem;
        align-items: center;
    }
    .donut-wrap {
        position: relative;
        width: var(--size);
        height: var(--size);
    }
    .donut-wrap svg {
        width: 100%;
        height: 100%;
        transform: rotate(-90deg);
    }
    .donut-track,
    .donut-segment {
        fill: none;
        stroke-width: 24;
    }
    .donut-track { stroke: #f3e4e1; }
    .donut-segment {
        stroke-linecap: butt;
        transition: stroke-dasharray 0.35s ease;
    }
    .donut-center {
        position: absolute;
        inset: 0;
        display: grid;
        place-content: center;
        text-align: center;
        pointer-events: none;
    }
    .donut-center strong {
        font-size: 1.55rem;
        line-height: 1.1;
    }
    .donut-center span {
        color: var(--muted);
        font-size: 0.88rem;
        font-weight: 600;
    }

    .chart-legend {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.45rem;
    }
    .chart-legend li {
        display: grid;
        grid-template-columns: auto 1fr auto;
        gap: 0.55rem;
        align-items: center;
        padding: 0.45rem 0.55rem;
        border-radius: 10px;
        background: #fdf8f6;
    }
    .chart-legend strong {
        display: block;
        font-size: 0.95rem;
        line-height: 1.3;
    }
    .chart-legend em,
    .bar-meta em {
        display: block;
        font-style: normal;
        color: var(--muted);
        font-size: 0.85rem;
    }
    .chart-legend b,
    .bar-meta b {
        font-size: 0.95rem;
        color: var(--help-deep);
    }
    .swatch {
        width: 0.85rem;
        height: 0.85rem;
        border-radius: 999px;
        flex: none;
    }

    .outcome-card .chart-card-head { margin-bottom: 0.85rem; }
    .outcome-highlight {
        margin: 0;
        padding: 0.45rem 0.7rem;
        border-radius: 999px;
        background: #fff1f2;
        color: var(--help-deep);
        font-size: 0.9rem;
        font-weight: 600;
    }
    .stack-bar {
        display: flex;
        width: 100%;
        height: 1.35rem;
        border-radius: 999px;
        overflow: hidden;
        background: #f3e4e1;
        margin-bottom: 0.95rem;
    }
    .stack-bar span { min-width: 0; display: block; }

    .bar-list {
        list-style: none;
        margin: 0;
        padding: 0;
        display: grid;
        gap: 0.7rem;
    }
    .bar-meta {
        display: grid;
        grid-template-columns: auto 1fr auto auto;
        gap: 0.5rem;
        align-items: center;
        margin-bottom: 0.3rem;
    }
    .bar-track {
        height: 0.7rem;
        border-radius: 999px;
        background: #f3e4e1;
        overflow: hidden;
    }
    .bar-fill {
        height: 100%;
        border-radius: inherit;
        min-width: 0;
    }

    .gaps-card { display: grid; gap: 0.55rem; }
    .gap-row {
        display: flex;
        justify-content: space-between;
        gap: 0.75rem;
        align-items: center;
        padding: 0.75rem 0.85rem;
        border-radius: 12px;
        border: 1px solid #f3e4e1;
        background: #fdf8f6;
    }
    .gap-row strong { display: block; margin-bottom: 0.15rem; }
    .gap-row span { color: var(--muted); }
    .gap-priority {
        font-style: normal;
        font-weight: 700;
        font-size: 0.88rem;
        padding: 0.25rem 0.55rem;
        border-radius: 999px;
        background: #fff7ed;
        color: #c2410c;
        white-space: nowrap;
    }
    .gap-priority.is-high { background: #fff1f2; color: #be123c; }
    .gap-priority.is-medium { background: #fffbeb; color: #b45309; }
    .gap-priority.is-low { background: #f5f5f4; color: #57534e; }

    @media (max-width: 900px) {
        .report-kpis,
        .report-charts { grid-template-columns: 1fr; }
        .donut-layout { grid-template-columns: 1fr; justify-items: center; }
        .chart-legend { width: 100%; }
    }

    @media print {
        .report-actions,
        .topbar,
        .nav-more,
        .back { display: none !important; }
        .report-page,
        .chart-card,
        .report-kpi { break-inside: avoid; box-shadow: none; }
    }
</style>
@endpush
