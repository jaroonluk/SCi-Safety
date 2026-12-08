@extends('layouts.app')

@section('title', 'ทะเบียนกล้อง')

@section('content')
    @php
        $isOfficer = auth()->user()->hasRole(\App\Enums\UserRole::CctvAdmin);
        $statusOptions = [
            'normal' => 'ปกติ',
            'broken' => 'ชำรุด',
            'waiting_repair' => 'รอซ่อม',
            'closed' => 'ปิดปรับปรุง',
        ];
        $priorityOptions = [
            'high' => 'สูง',
            'medium' => 'ปานกลาง',
            'low' => 'ต่ำ',
        ];
        $cameraForm = $editCamera;
        $gapForm = $editGap;
        $inspectionPercent = $inspectionTotal > 0
            ? (int) round(($inspectionDone / $inspectionTotal) * 100)
            : 0;
    @endphp

    <div class="cam-page">
        <header class="cam-hero">
            <div>
                <p class="cam-kicker"><x-icon name="camera" /> งานกล้องวงจรปิด</p>
                <h1>ทะเบียนกล้องและจุดเสี่ยง</h1>
                <p>เพิ่ม แก้ไข ลบกล้อง · บันทึกจุดที่ยังไม่มีกล้อง · ตรวจเช็กประจำเดือนและติดตามงานซ่อม</p>
            </div>
            @if ($isOfficer)
                <div class="cam-hero-stats">
                    <div>
                        <strong>{{ $cameras->count() }}</strong>
                        <span>กล้องในทะเบียน</span>
                    </div>
                    <div>
                        <strong>{{ $gaps->count() }}</strong>
                        <span>จุดเสี่ยง</span>
                    </div>
                    <div>
                        <strong>{{ $inspectionDone }}/{{ $inspectionTotal }}</strong>
                        <span>กล้องที่ตรวจเดือน {{ $inspectionPeriod }}</span>
                    </div>
                    <div>
                        <strong>{{ $inspectionRoundsDone }}</strong>
                        <span>รอบตรวจ · ปัญหา {{ $inspectionProblems }}</span>
                    </div>
                </div>
            @endif
        </header>

        @include('partials.fleet-value', ['fleet' => $fleet, 'compact' => false])

        @if ($isOfficer)
            @include('cameras.partials.inspection-summary', ['summary' => $inspectionSummary])
        @endif

        <div class="cam-layout">
            <section class="card page cam-panel" id="cameras">
                <div class="cam-panel-head">
                    <span class="cam-panel-ico"><x-icon name="camera" /></span>
                    <div>
                        <h2>{{ $cameraForm ? 'แก้ไขกล้อง' : 'เพิ่มกล้อง' }}</h2>
                        <p>{{ $cameraForm ? 'อัปเดตข้อมูลกล้องรหัส '.$cameraForm->code : 'บันทึกกล้องใหม่เข้าทะเบียน' }}</p>
                    </div>
                </div>

                <form method="POST" action="{{ $cameraForm ? route('cameras.update', $cameraForm) : route('cameras.store') }}" class="cam-form">
                    @csrf
                    @if ($cameraForm) @method('PUT') @endif
                    <div class="grid-2">
                        <label class="field">รหัส
                            <input name="code" value="{{ old('code', $cameraForm?->code) }}" required>
                        </label>
                        <label class="field">ชื่อ
                            <input name="name" value="{{ old('name', $cameraForm?->name) }}" required>
                        </label>
                        <label class="field">อาคาร
                            <input name="building" value="{{ old('building', $cameraForm?->building) }}" required>
                        </label>
                        <label class="field">ชั้น
                            <input name="floor" value="{{ old('floor', $cameraForm?->floor) }}">
                        </label>
                        <label class="field">มุมที่ครอบคลุม
                            <input name="coverage" value="{{ old('coverage', $cameraForm?->coverage) }}" required>
                        </label>
                        <label class="field">เก็บภาพ (วัน)
                            <input type="number" name="retention_days" value="{{ old('retention_days', $cameraForm?->retention_days ?? 30) }}" min="1" required>
                        </label>
                        <label class="field">สถานะ
                            <select name="status">
                                @foreach ($statusOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('status', $cameraForm?->status ?? 'normal') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div class="cam-form-actions">
                        <button class="btn btn-solid" type="submit">
                            <x-icon :name="$cameraForm ? 'check' : 'plus'" />
                            {{ $cameraForm ? 'บันทึกการแก้ไข' : 'เพิ่มกล้อง' }}
                        </button>
                        @if ($cameraForm)
                            <a class="btn btn-quiet" href="{{ route('cameras.index') }}#cameras">ยกเลิก</a>
                        @endif
                    </div>
                </form>

                <div class="cam-table-wrap">
                    <div class="cam-table-head">
                        <h3><x-icon name="clipboard" /> รายการกล้องในระบบ</h3>
                        <span>{{ $cameras->count() }} รายการ</span>
                    </div>
                    @if ($cameras->isEmpty())
                        <p class="cam-empty">ยังไม่มีกล้องในทะเบียน</p>
                    @else
                        <table class="cam-table">
                            <thead>
                                <tr>
                                    <th>รหัส</th>
                                    <th>ชื่อ / จุดติดตั้ง</th>
                                    <th>สถานะ</th>
                                    <th>เก็บภาพ</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($cameras as $camera)
                                    <tr @class(['is-editing' => $cameraForm?->id === $camera->id])>
                                        <td><strong>{{ $camera->code }}</strong></td>
                                        <td>
                                            <strong>{{ $camera->name }}</strong>
                                            <small>{{ $camera->building }}{{ $camera->floor ? ' · ชั้น '.$camera->floor : '' }} · {{ $camera->coverage }}</small>
                                        </td>
                                        <td><span class="pill pill-{{ $camera->status === 'normal' ? 'success' : ($camera->status === 'closed' ? 'info' : 'warning') }}">{{ $camera->statusLabel() }}</span></td>
                                        <td>{{ $camera->retention_days }} วัน</td>
                                        <td class="cam-actions">
                                            <a class="btn btn-quiet cam-icon-btn" href="{{ route('cameras.index', ['edit_camera' => $camera->id]) }}#cameras" title="แก้ไข">
                                                <x-icon name="pencil" />
                                            </a>
                                            <form method="POST" action="{{ route('cameras.destroy', $camera) }}" onsubmit="return confirm('ต้องการลบกล้อง {{ $camera->code }} หรือไม่?');">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-quiet cam-icon-btn is-danger" type="submit" title="ลบ">
                                                    <x-icon name="trash" />
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </section>

            <section class="card page cam-panel" id="gaps">
                <div class="cam-panel-head">
                    <span class="cam-panel-ico tone-warn"><x-icon name="alert" /></span>
                    <div>
                        <h2>{{ $gapForm ? 'แก้ไขจุดเสี่ยง' : 'จุดเสี่ยงที่ไม่มีกล้อง' }}</h2>
                        <p>{{ $gapForm ? 'อัปเดตรายละเอียดจุดเสี่ยง' : 'บันทึกบริเวณที่ยังไม่มีกล้องเพื่อวางแผนติดตั้ง' }}</p>
                    </div>
                </div>

                <form method="POST" action="{{ $gapForm ? route('cameras.gaps.update', $gapForm) : route('cameras.gaps') }}" class="cam-form">
                    @csrf
                    @if ($gapForm) @method('PUT') @endif
                    <div class="grid-2">
                        <label class="field">อาคาร
                            <input name="building" value="{{ old('building', $gapForm?->building) }}" required>
                        </label>
                        <label class="field">บริเวณ
                            <input name="location" value="{{ old('location', $gapForm?->location) }}" required>
                        </label>
                        <label class="field">เหตุผล
                            <input name="reason" value="{{ old('reason', $gapForm?->reason) }}" required>
                        </label>
                        <label class="field">ความสำคัญ
                            <select name="priority">
                                @foreach ($priorityOptions as $value => $label)
                                    <option value="{{ $value }}" @selected(old('priority', $gapForm?->priority ?? 'high') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                    </div>
                    <div class="cam-form-actions">
                        <button class="btn btn-solid" type="submit">
                            <x-icon :name="$gapForm ? 'check' : 'plus'" />
                            {{ $gapForm ? 'บันทึกการแก้ไข' : 'เพิ่มจุดเสี่ยง' }}
                        </button>
                        @if ($gapForm)
                            <a class="btn btn-quiet" href="{{ route('cameras.index') }}#gaps">ยกเลิก</a>
                        @endif
                    </div>
                </form>

                <div class="cam-table-wrap">
                    <div class="cam-table-head">
                        <h3><x-icon name="pin" /> รายการจุดเสี่ยง</h3>
                        <span>{{ $gaps->count() }} รายการ</span>
                    </div>
                    @if ($gaps->isEmpty())
                        <p class="cam-empty">ยังไม่มีการบันทึกจุดเสี่ยง</p>
                    @else
                        <table class="cam-table">
                            <thead>
                                <tr>
                                    <th>อาคาร / บริเวณ</th>
                                    <th>เหตุผล</th>
                                    <th>ความสำคัญ</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($gaps as $gap)
                                    <tr @class(['is-editing' => $gapForm?->id === $gap->id])>
                                        <td>
                                            <strong>{{ $gap->building }}</strong>
                                            <small>{{ $gap->location }}</small>
                                        </td>
                                        <td>{{ $gap->reason }}</td>
                                        <td>
                                            <span class="pill pill-{{ $gap->priority === 'high' ? 'warning' : ($gap->priority === 'low' ? 'info' : 'success') }}">
                                                {{ $gap->priorityLabel() }}
                                            </span>
                                        </td>
                                        <td class="cam-actions">
                                            <a class="btn btn-quiet cam-icon-btn" href="{{ route('cameras.index', ['edit_gap' => $gap->id]) }}#gaps" title="แก้ไข">
                                                <x-icon name="pencil" />
                                            </a>
                                            <form method="POST" action="{{ route('cameras.gaps.destroy', $gap) }}" onsubmit="return confirm('ต้องการลบจุดเสี่ยงนี้หรือไม่?');">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn btn-quiet cam-icon-btn is-danger" type="submit" title="ลบ">
                                                    <x-icon name="trash" />
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </div>
            </section>
        </div>

        @if ($isOfficer)
            <section class="card page cam-panel" id="inspections">
                <div class="cam-panel-head">
                    <span class="cam-panel-ico tone-blue"><x-icon name="clipboard" /></span>
                    <div>
                        <h2>ตรวจเช็กเดือน {{ $inspectionPeriod }}</h2>
                        <p>บันทึกผลตรวจได้หลายรอบต่อเดือน หลังซ่อมเสร็จให้กด “เปิดรอบตรวจใหม่” หากพบปัญหาอีก</p>
                    </div>
                    <div class="cam-progress">
                        <strong>{{ $inspectionPercent }}%</strong>
                        <span>กล้อง {{ $inspectionDone }}/{{ $inspectionTotal }} · รวม {{ $inspectionRoundsDone }} รอบ</span>
                    </div>
                </div>

                <div class="cam-meter" aria-hidden="true">
                    <div class="cam-meter-bar" style="width: {{ $inspectionPercent }}%"></div>
                </div>

                @if ($inspections->isEmpty())
                    <p class="cam-empty">ยังไม่มีกล้องให้ตรวจในเดือนนี้</p>
                @else
                    <div class="cam-inspect-grid">
                        @foreach ($inspections as $inspection)
                            @php
                                $cameraRounds = (int) ($roundCounts[$inspection->camera_id] ?? 1);
                                $canOpenRound = filled($inspection->result);
                            @endphp
                            <div class="cam-inspect-card @if ($inspection->result) is-done @endif">
                                <form method="POST" action="{{ route('inspections.update', $inspection) }}">
                                    @csrf
                                    <div class="cam-inspect-top">
                                        <div>
                                            <strong>{{ $inspection->camera->code }}</strong>
                                            <small>{{ $inspection->camera->name }} · {{ $inspection->camera->building }}</small>
                                            <small>รอบที่ {{ $inspection->round }} · รวม {{ $cameraRounds }} รอบเดือนนี้</small>
                                        </div>
                                        <span class="pill pill-{{ $inspection->result === 'normal' ? 'success' : ($inspection->result ? 'warning' : 'info') }}">
                                            {{ $inspection->resultLabel() }}
                                        </span>
                                    </div>
                                    <label class="field">ผลตรวจ
                                        <select name="result" required>
                                            <option value="normal" @selected($inspection->result === 'normal')>ปกติ</option>
                                            <option value="shifted" @selected($inspection->result === 'shifted')>มุมเบี่ยง</option>
                                            <option value="blur" @selected($inspection->result === 'blur')>เลนส์มัว</option>
                                            <option value="no_signal" @selected($inspection->result === 'no_signal')>สัญญาณขาดหาย</option>
                                        </select>
                                    </label>
                                    <label class="field">หมายเหตุ
                                        <input name="note" value="{{ $inspection->note }}" placeholder="ถ้ามีปัญหา ระบุสั้น ๆ">
                                    </label>
                                    <button class="btn btn-solid" type="submit">
                                        <x-icon name="check" /> บันทึกผลตรวจรอบนี้
                                    </button>
                                </form>
                                @if ($canOpenRound)
                                    <form method="POST" action="{{ route('inspections.new-round', $inspection->camera) }}" class="cam-round-form">
                                        @csrf
                                        <button class="btn btn-quiet" type="submit">
                                            <x-icon name="clipboard" /> เปิดรอบตรวจใหม่
                                        </button>
                                    </form>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            <section class="card page cam-panel" id="repairs">
                <div class="cam-panel-head">
                    <span class="cam-panel-ico tone-rose"><x-icon name="wrench" /></span>
                    <div>
                        <h2>งานซ่อม</h2>
                        <p>ติดตามสถานะกล้องที่พบปัญหาจากการตรวจเช็ก</p>
                    </div>
                </div>

                @if ($tickets->isEmpty())
                    <p class="cam-empty">ไม่มีงานซ่อมค้างอยู่</p>
                @else
                    <div class="cam-repair-list">
                        @foreach ($tickets as $ticket)
                            <form method="POST" action="{{ route('tickets.update', $ticket) }}" class="cam-repair-item">
                                @csrf
                                <div>
                                    <strong>{{ $ticket->inspection->camera->code }}</strong>
                                    <small>{{ $ticket->inspection->camera->name }} · {{ $ticket->statusLabel() }}</small>
                                </div>
                                <select name="status">
                                    <option value="open" @selected($ticket->status === 'open')>เปิดงาน</option>
                                    <option value="in_progress" @selected($ticket->status === 'in_progress')>กำลังซ่อม</option>
                                    <option value="done" @selected($ticket->status === 'done')>ซ่อมเสร็จ</option>
                                </select>
                                <button class="btn btn-quiet" type="submit"><x-icon name="wrench" /> อัปเดต</button>
                            </form>
                        @endforeach
                    </div>
                @endif

                @if ($closedTickets->isNotEmpty())
                    <details class="cam-closed">
                        <summary>งานซ่อมที่ปิดแล้ว ({{ $closedTickets->count() }})</summary>
                        <ul>
                            @foreach ($closedTickets as $ticket)
                                <li>{{ $ticket->inspection->camera->code }} · {{ $ticket->inspection->camera->name }} · {{ $ticket->statusLabel() }}</li>
                            @endforeach
                        </ul>
                    </details>
                @endif
            </section>
        @endif
    </div>
@endsection

@push('styles')
<style>
    .cam-page { display: grid; gap: 1rem; }
    .cam-hero {
        display: flex; justify-content: space-between; gap: 1rem; align-items: flex-end;
        padding: 1rem 1.15rem; border-radius: 16px;
        background: linear-gradient(135deg, #0f766e 0%, #115e59 55%, #134e4a 100%);
        color: #ecfdf5;
    }
    .cam-kicker { display: inline-flex; align-items: center; gap: 0.35rem; margin: 0 0 0.35rem; opacity: 0.9; font-size: 0.85rem; }
    .cam-kicker .icon { width: 1rem; height: 1rem; }
    .cam-hero h1 { margin: 0; font-size: 1.45rem; }
    .cam-hero p { margin: 0.35rem 0 0; max-width: 40rem; color: #ccfbf1; }
    .cam-hero-stats { display: flex; gap: 0.65rem; flex-wrap: wrap; }
    .cam-hero-stats > div {
        min-width: 6.5rem; padding: 0.55rem 0.7rem; border-radius: 12px;
        background: rgba(255,255,255,0.12); text-align: center;
    }
    .cam-hero-stats strong { display: block; font-size: 1.15rem; }
    .cam-hero-stats span { font-size: 0.75rem; opacity: 0.9; }

    .cam-layout { display: grid; grid-template-columns: 1.15fr 0.85fr; gap: 1rem; align-items: start; }
    .cam-panel { margin: 0; }
    .cam-panel-head { display: flex; align-items: flex-start; gap: 0.75rem; margin-bottom: 0.9rem; }
    .cam-panel-head h2 { margin: 0; font-size: 1.15rem; }
    .cam-panel-head p { margin: 0.2rem 0 0; color: var(--muted); }
    .cam-panel-ico {
        width: 2.4rem; height: 2.4rem; border-radius: 12px; display: grid; place-items: center;
        background: #ecfdf5; color: #0f766e; flex: 0 0 auto;
    }
    .cam-panel-ico.tone-warn { background: #fff7ed; color: #c2410c; }
    .cam-panel-ico.tone-blue { background: #eff6ff; color: #1d4ed8; }
    .cam-panel-ico.tone-rose { background: #fff1f2; color: #be123c; }
    .cam-panel-ico .icon { width: 1.15rem; height: 1.15rem; }

    .cam-form-actions { display: flex; gap: 0.55rem; margin-top: 0.85rem; flex-wrap: wrap; }
    .cam-table-wrap { margin-top: 1.1rem; }
    .cam-table-head { display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; margin-bottom: 0.55rem; }
    .cam-table-head h3 { margin: 0; font-size: 0.95rem; display: inline-flex; align-items: center; gap: 0.35rem; }
    .cam-table-head h3 .icon { width: 1rem; height: 1rem; color: var(--help); }
    .cam-table-head span { color: var(--muted); font-size: 0.82rem; }
    .cam-table { width: 100%; border-collapse: collapse; }
    .cam-table th, .cam-table td { text-align: left; padding: 0.65rem 0.45rem; border-bottom: 1px solid #e2e8f0; vertical-align: top; }
    .cam-table th { font-size: 0.78rem; color: var(--muted); font-weight: 600; }
    .cam-table td strong { display: block; }
    .cam-table td small { display: block; margin-top: 0.15rem; color: var(--muted); }
    .cam-table tr.is-editing { background: #f0fdfa; }
    .cam-actions { display: flex; gap: 0.3rem; justify-content: flex-end; white-space: nowrap; }
    .cam-actions form { margin: 0; }
    .cam-icon-btn { padding: 0.35rem 0.45rem !important; min-width: 0; }
    .cam-icon-btn .icon { width: 1rem; height: 1rem; }
    .cam-icon-btn.is-danger { color: #be123c; }
    .cam-empty { margin: 0.4rem 0 0; color: var(--muted); }

    .cam-progress { margin-left: auto; text-align: right; }
    .cam-progress strong { display: block; font-size: 1.25rem; color: #1d4ed8; }
    .cam-progress span { font-size: 0.78rem; color: var(--muted); }
    .cam-meter { height: 0.45rem; border-radius: 999px; background: #e2e8f0; overflow: hidden; margin: 0 0 1rem; }
    .cam-meter-bar { height: 100%; background: linear-gradient(90deg, #2563eb, #0ea5e9); }

    .cam-inspect-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
        gap: 0.75rem;
    }
    .cam-inspect-card {
        border: 1px solid #e2e8f0; border-radius: 14px; padding: 0.85rem;
        background: #fff; display: grid; gap: 0.55rem;
    }
    .cam-inspect-card.is-done { background: #f8fafc; }
    .cam-inspect-top { display: flex; justify-content: space-between; gap: 0.5rem; align-items: flex-start; }
    .cam-inspect-top small { display: block; color: var(--muted); margin-top: 0.15rem; }

    .cam-repair-list { display: grid; gap: 0.55rem; }
    .cam-repair-item {
        display: grid; grid-template-columns: 1fr auto auto; gap: 0.55rem; align-items: center;
        border: 1px solid #e2e8f0; border-radius: 12px; padding: 0.7rem 0.8rem; background: #fff;
    }
    .cam-repair-item small { display: block; color: var(--muted); margin-top: 0.1rem; }
    .cam-closed { margin-top: 0.9rem; color: var(--muted); }
    .cam-closed ul { margin: 0.45rem 0 0; padding-left: 1.1rem; }

    @media (max-width: 980px) {
        .cam-layout { grid-template-columns: 1fr; }
        .cam-hero { flex-direction: column; align-items: stretch; }
        .cam-repair-item { grid-template-columns: 1fr; }
    }
</style>
@endpush
