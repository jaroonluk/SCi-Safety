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
        <p class="alert" style="background:var(--warn-bg);color:var(--warn)">หน้านี้เปิดให้เฉพาะ <strong>ผู้ดูแลระบบสูงสุด</strong> เท่านั้น</p>
        <p>ค้นหาบุคลากรจากระบบคณะ แล้วกำหนดสิทธิ์ได้ทันที แม้ยังไม่เคยเข้าสู่ระบบด้วย Google</p>

        @unless ($apiConfigured)
            <p class="alert">ยังไม่ได้ตั้งค่า <code>SCIKKU_APIHUB_TOKEN</code> ในไฟล์ .env</p>
        @else
            <div class="apihub-autocomplete" data-search-url="{{ route('admin.users.apihub') }}">
                <label class="field">
                    ค้นหาชื่อ อีเมล หรือรหัส
                    <input
                        type="search"
                        id="apihub-q"
                        value="{{ $apiQuery }}"
                        placeholder="พิมพ์อย่างน้อย 2 ตัวอักษร เช่น ส่วนหนึ่งของชื่อ หรือ @kku.ac.th"
                        autocomplete="off"
                        aria-autocomplete="list"
                        aria-controls="apihub-suggest"
                    >
                </label>
                <p class="apihub-hint" id="apihub-status">พิมพ์แล้วระบบจะค้นหาให้อัตโนมัติ</p>
                <ul class="apihub-suggest" id="apihub-suggest" role="listbox" hidden></ul>
            </div>

            @if ($apiError)
                <p class="alert">{{ $apiError }}</p>
            @endif

            <div class="apihub-results" id="apihub-selected" @if($apiResults->isEmpty()) hidden @endif>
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

    .apihub-autocomplete {
        position: relative;
        margin: 1rem 0 0.5rem;
        max-width: 40rem;
    }
    .apihub-hint {
        margin: 0.35rem 0 0;
        color: var(--muted);
        font-size: 0.9rem;
    }
    .apihub-suggest {
        list-style: none;
        margin: 0.35rem 0 0;
        padding: 0.35rem;
        position: absolute;
        z-index: 20;
        left: 0;
        right: 0;
        max-height: 18rem;
        overflow: auto;
        border: 1px solid var(--line);
        border-radius: 12px;
        background: #fff;
        box-shadow: 0 12px 28px rgba(159, 18, 57, 0.12);
    }
    .apihub-suggest button {
        width: 100%;
        display: grid;
        gap: 0.15rem;
        text-align: left;
        border: 0;
        background: transparent;
        padding: 0.65rem 0.7rem;
        border-radius: 10px;
        cursor: pointer;
        font: inherit;
        color: inherit;
    }
    .apihub-suggest button:hover,
    .apihub-suggest button.is-active {
        background: #fff1f2;
    }
    .apihub-suggest strong { font-size: 0.98rem; }
    .apihub-suggest span { color: var(--muted); font-size: 0.88rem; }
    .apihub-suggest em {
        display: block;
        font-style: normal;
        color: var(--muted);
        font-size: 0.82rem;
    }
    .apihub-results { display: grid; gap: 0.75rem; margin-top: 0.85rem; }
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

@if ($apiConfigured)
@push('scripts')
<script>
(() => {
    const root = document.querySelector('.apihub-autocomplete');
    if (!root) return;

    const input = document.getElementById('apihub-q');
    const list = document.getElementById('apihub-suggest');
    const status = document.getElementById('apihub-status');
    const selected = document.getElementById('apihub-selected');
    const searchUrl = root.dataset.searchUrl;
    const roles = @json(collect($assignableRoles)->map(fn ($role) => ['value' => $role->value, 'label' => $role->label()])->values());
    const assignUrl = @json(route('admin.users.assign'));
    const csrf = @json(csrf_token());

    let timer = null;
    let active = -1;
    let items = [];
    let controller = null;

    const escapeHtml = (value) => String(value)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');

    const hideSuggest = () => {
        list.hidden = true;
        list.innerHTML = '';
        active = -1;
    };

    const renderSuggest = () => {
        if (!items.length) {
            list.innerHTML = '<li><button type="button" disabled>ไม่พบรายชื่อที่ตรงกัน</button></li>';
            list.hidden = false;
            return;
        }

        list.innerHTML = items.map((item, index) => `
            <li role="option">
                <button type="button" data-index="${index}" class="${index === active ? 'is-active' : ''}">
                    <strong>${escapeHtml(item.name)}</strong>
                    <span>${escapeHtml(item.email)}</span>
                    <em>${escapeHtml(item.position || 'ไม่ระบุตำแหน่ง')}${item.department ? ' · ' + escapeHtml(item.department) : ''}</em>
                </button>
            </li>
        `).join('');
        list.hidden = false;
        list.querySelectorAll('button[data-index]').forEach((button) => {
            button.addEventListener('click', () => selectItem(Number(button.dataset.index)));
        });
    };

    const roleOptions = () => roles.map((role) =>
        `<option value="${escapeHtml(role.value)}">${escapeHtml(role.label)}</option>`
    ).join('');

    const selectItem = (index) => {
        const person = items[index];
        if (!person) return;
        input.value = person.email;
        hideSuggest();
        status.textContent = 'เลือกแล้ว: ' + person.name;
        selected.hidden = false;
        selected.innerHTML = `
            <article class="apihub-card">
                <div>
                    <strong>${escapeHtml(person.name)}</strong>
                    <p>${escapeHtml(person.email)}</p>
                    <small>${escapeHtml(person.position || 'ไม่ระบุตำแหน่ง')}${person.department ? ' · ' + escapeHtml(person.department) : ''}</small>
                </div>
                <form method="POST" action="${assignUrl}" class="apihub-assign">
                    <input type="hidden" name="_token" value="${csrf}">
                    <input type="hidden" name="userid" value="${escapeHtml(person.userid)}">
                    <input type="hidden" name="email" value="${escapeHtml(person.email)}">
                    <label class="field">
                        กำหนดสิทธิ์
                        <select name="role" required>${roleOptions()}</select>
                    </label>
                    <button class="btn btn-solid" type="submit">บันทึกสิทธิ์</button>
                </form>
            </article>
        `;
    };

    const search = async (query) => {
        if (controller) controller.abort();
        controller = new AbortController();
        status.textContent = 'กำลังค้นหา…';
        try {
            const response = await fetch(`${searchUrl}?q=${encodeURIComponent(query)}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: controller.signal,
            });
            const payload = await response.json();
            if (!response.ok) {
                status.textContent = payload.message || 'ค้นหาไม่สำเร็จ';
                items = [];
                hideSuggest();
                return;
            }
            items = payload.data || [];
            status.textContent = items.length
                ? `พบ ${items.length} รายการ — คลิกเพื่อเลือก`
                : 'ไม่พบรายชื่อที่ตรงกัน';
            renderSuggest();
        } catch (error) {
            if (error.name === 'AbortError') return;
            status.textContent = 'ค้นหาไม่สำเร็จ กรุณาลองใหม่';
            hideSuggest();
        }
    };

    input.addEventListener('input', () => {
        const query = input.value.trim();
        clearTimeout(timer);
        if (query.length < 2) {
            status.textContent = 'พิมพ์อย่างน้อย 2 ตัวอักษร';
            items = [];
            hideSuggest();
            return;
        }
        timer = setTimeout(() => search(query), 280);
    });

    input.addEventListener('keydown', (event) => {
        if (list.hidden || !items.length) return;
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            active = (active + 1) % items.length;
            renderSuggest();
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            active = (active - 1 + items.length) % items.length;
            renderSuggest();
        } else if (event.key === 'Enter' && active >= 0) {
            event.preventDefault();
            selectItem(active);
        } else if (event.key === 'Escape') {
            hideSuggest();
        }
    });

    document.addEventListener('click', (event) => {
        if (!root.contains(event.target)) hideSuggest();
    });
})();
</script>
@endpush
@endif
