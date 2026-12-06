@extends('layouts.app')

@section('title', 'กำหนดสิทธิ์')

@section('content')
    @if ($impersonationEnabled)
        <section class="card page">
            <h1>ทดสอบระบบตามสิทธิ์</h1>
            <p>เลือกสิทธิ์ด้านล่างเพื่อเข้าใช้งานระบบในมุมมองนั้นทันที ไม่ต้องมีผู้ใช้จริงในแต่ละสิทธิ์ เมื่อทดสอบเสร็จให้ตั้ง <code>IMPERSONATION_ENABLED=false</code></p>
            <div class="role-test-grid">
                @foreach ($roles as $role)
                    <form method="POST" action="{{ route('admin.impersonate.role') }}" class="role-test-card">
                        @csrf
                        <input type="hidden" name="role" value="{{ $role->value }}">
                        <strong>{{ $role->label() }}</strong>
                        <span>{{ $role->value }}</span>
                        <button class="btn btn-solid" type="submit">เข้าใช้งานด้วยสิทธิ์นี้</button>
                    </form>
                @endforeach
            </div>
        </section>
    @endif

    <section class="card page">
        <h1>เพิ่ม / กำหนดสิทธิ์จาก ApiHub</h1>
        <p>ค้นหาบุคลากรจากระบบคณะ แล้วกำหนดสิทธิ์ได้ทันที แม้ยังไม่เคยเข้าสู่ระบบด้วย Google</p>

        @unless ($apiConfigured)
            <p class="alert">ยังไม่ได้ตั้งค่า <code>SCIKKU_APIHUB_TOKEN</code> ในไฟล์ .env</p>
        @else
            <form method="GET" action="{{ route('admin.users') }}" class="apihub-search">
                <label class="field">
                    ค้นหาชื่อ อีเมล หรือรหัส
                    <input type="search" name="q" value="{{ $apiQuery }}" placeholder="เช่น jaroonluk@kku.ac.th หรือ ชื่อ-นามสกุล" required>
                </label>
                <button class="btn btn-solid" type="submit">ค้นหาจาก ApiHub</button>
            </form>

            @if ($apiError)
                <p class="alert">{{ $apiError }}</p>
            @endif

            @if ($apiQuery !== '')
                @if ($apiResults->isEmpty() && ! $apiError)
                    <p style="color:var(--muted)">ไม่พบรายชื่อที่ตรงกับ “{{ $apiQuery }}”</p>
                @else
                    <div class="apihub-results">
                        @foreach ($apiResults as $person)
                            <article class="apihub-card">
                                <div>
                                    <strong>{{ $person['name'] }}</strong>
                                    <p>{{ $person['email'] }}</p>
                                    <small>
                                        {{ $person['position'] ?: 'ไม่ระบุตำแหน่ง' }}
                                        @if ($person['department']) · {{ $person['department'] }} @endif
                                    </small>
                                </div>
                                <form method="POST" action="{{ route('admin.users.assign') }}" class="apihub-assign">
                                    @csrf
                                    <input type="hidden" name="userid" value="{{ $person['userid'] }}">
                                    <input type="hidden" name="email" value="{{ $person['email'] }}">
                                    <label class="field">
                                        กำหนดสิทธิ์
                                        <select name="role" required>
                                            @foreach ($assignableRoles as $role)
                                                <option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ $role->label() }}</option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <button class="btn btn-solid" type="submit">บันทึกสิทธิ์</button>
                                </form>
                            </article>
                        @endforeach
                    </div>
                @endif
            @endif
        @endunless
    </section>

    <section class="card page">
        <h1>กำหนดสิทธิผู้ใช้งานในระบบ</h1>
        <p>รายชื่อที่เคยเข้าสู่ระบบ หรือถูกเพิ่มจาก ApiHub แล้ว</p>
        @if (session('error')) <p class="alert">{{ session('error') }}</p> @endif
        @if (session('status')) <p class="alert" style="background:var(--success-bg);color:var(--success)">{{ session('status') }}</p> @endif
        @if ($impersonationEnabled)
            <p class="alert" style="background:var(--warn-bg);color:var(--warn)">
                หากต้องการทดสอบกับบัญชีจริงเป็นรายคน ใช้ปุ่ม <strong>เข้าใช้งานแทน</strong> ในตารางด้านล่าง
            </p>
        @endif
        <table>
            <tr>
                <th>ชื่อ</th>
                <th>อีเมล</th>
                <th>สิทธิ์ปัจจุบัน</th>
                <th>กำหนดใหม่</th>
                @if ($impersonationEnabled)
                    <th>ทดสอบบัญชี</th>
                @endif
            </tr>
            @foreach ($users as $user)
                <tr>
                    <td>{{ $user->name }}</td>
                    <td>{{ $user->email }}</td>
                    <td>{{ $user->realRole()->label() }}</td>
                    <td>
                        <form method="POST" action="{{ route('admin.users.role', $user) }}">
                            @csrf
                            <select name="role">
                                @foreach ($roles as $role)
                                    <option value="{{ $role->value }}" @selected($user->realRole() === $role)>{{ $role->label() }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-solid" type="submit">บันทึก</button>
                        </form>
                    </td>
                    @if ($impersonationEnabled)
                        <td>
                            @if ($user->is(auth()->user()))
                                <span style="color:var(--muted)">บัญชีปัจจุบัน</span>
                            @else
                                <form method="POST" action="{{ route('admin.impersonate', $user) }}">
                                    @csrf
                                    <button class="btn btn-quiet" type="submit">เข้าใช้งานแทน</button>
                                </form>
                            @endif
                        </td>
                    @endif
                </tr>
            @endforeach
        </table>
    </section>
    <section class="card page">
        <h2>เจ้าหน้าที่สำรอง</h2>
        <p>ในช่วงวันที่กำหนด เจ้าหน้าที่สำรองจะเห็นคิวงานเดียวกับเจ้าหน้าที่ผู้รับผิดชอบคำขอ</p>
        <form method="POST" action="{{ route('admin.covers.store') }}">
            @csrf
            <div class="grid-2">
                <label class="field">เจ้าหน้าที่หลัก
                    <select name="officer_user_id" required>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">ผู้ทำหน้าที่แทน
                    <select name="backup_user_id" required>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}">{{ $user->name }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="field">เริ่ม<input type="date" name="starts_on" required></label>
                <label class="field">สิ้นสุด<input type="date" name="ends_on" required></label>
                <label class="field">พื้นที่<input name="area"></label>
            </div>
            <button class="btn btn-solid" type="submit">กำหนดผู้แทน</button>
        </form>
    </section>
@endsection

@push('styles')
<style>
    .role-test-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
        gap: 0.85rem;
        margin-top: 1rem;
    }
    .role-test-card {
        display: flex;
        flex-direction: column;
        gap: 0.35rem;
        align-items: flex-start;
        margin: 0;
        padding: 1rem;
        border: 1px solid var(--line);
        border-radius: var(--radius);
        background: var(--sand);
    }
    .role-test-card strong { font-size: 1rem; line-height: 1.35; }
    .role-test-card span { color: var(--muted); font-size: 0.85rem; }
    .role-test-card .btn { margin-top: 0.5rem; width: 100%; }

    .apihub-search {
        display: flex;
        gap: 0.75rem;
        align-items: end;
        flex-wrap: wrap;
        margin: 1rem 0;
    }
    .apihub-search .field { flex: 1; min-width: 16rem; margin: 0; }
    .apihub-results { display: grid; gap: 0.75rem; margin-top: 0.75rem; }
    .apihub-card {
        display: grid;
        grid-template-columns: 1.3fr 0.9fr;
        gap: 1rem;
        align-items: center;
        padding: 0.95rem 1rem;
        border: 1px solid var(--line);
        border-radius: 12px;
        background: #fff;
    }
    .apihub-card p { margin: 0.2rem 0; color: var(--muted); }
    .apihub-card small { color: var(--muted); }
    .apihub-assign {
        display: grid;
        gap: 0.55rem;
        margin: 0;
    }
    @media (max-width: 800px) {
        .apihub-card { grid-template-columns: 1fr; }
    }
</style>
@endpush
