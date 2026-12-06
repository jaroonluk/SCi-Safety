<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\OfficerCover;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SciApiHub;
use App\Support\AllowedEmail;
use App\Support\Impersonation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class UserRoleController extends Controller
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly SciApiHub $apiHub,
        private readonly AllowedEmail $allowedEmail,
    ) {}

    public function index(Request $request): View
    {
        $this->ensureSuperAdmin();

        $query = trim((string) $request->query('q', ''));
        $apiResults = collect();
        $apiError = null;
        $apiConfigured = $this->apiHub->configured();

        if ($apiConfigured && $query !== '') {
            try {
                $apiResults = $this->apiHub->search($query);
            } catch (Throwable $e) {
                $apiError = 'ค้นหาจาก ApiHub ไม่สำเร็จ: '.$e->getMessage();
            }
        }

        return view('admin.users', [
            'users' => User::query()->orderBy('name')->get(),
            'roles' => UserRole::cases(),
            'assignableRoles' => UserRole::assignableStaffRoles(),
            'covers' => OfficerCover::query()->latest()->get(),
            'impersonationEnabled' => Impersonation::enabled(),
            'apiConfigured' => $apiConfigured,
            'apiQuery' => $query,
            'apiResults' => $apiResults,
            'apiError' => $apiError,
        ]);
    }

    public function searchApiHub(Request $request): JsonResponse
    {
        $this->ensureSuperAdmin();
        abort_unless($this->apiHub->configured(), 503, 'ยังไม่ได้ตั้งค่า ApiHub');

        $query = trim((string) $request->query('q', ''));
        if (mb_strlen($query) < 2) {
            return response()->json(['data' => []]);
        }

        try {
            $results = $this->apiHub->search($query)->map(fn (array $person) => [
                'userid' => (string) $person['userid'],
                'email' => $person['email'],
                'name' => $person['name'],
                'department' => $person['department'],
                'position' => $person['position'],
                'label' => trim($person['name'].' · '.$person['email']),
            ])->values();
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'ค้นหาจาก ApiHub ไม่สำเร็จ: '.$e->getMessage(),
                'data' => [],
            ], 502);
        }

        return response()->json(['data' => $results]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureSuperAdmin();

        $data = $request->validate([
            'role' => ['required', Rule::enum(UserRole::class)],
        ]);

        $next = UserRole::from($data['role']);
        if ($user->realRole() === UserRole::SuperAdmin && $next !== UserRole::SuperAdmin) {
            $remaining = User::query()->where('role', UserRole::SuperAdmin)->whereKeyNot($user->id)->count();
            if ($remaining === 0) {
                return back()->with('error', 'ต้องมีผู้ดูแลระบบสูงสุดอย่างน้อยหนึ่งคน');
            }
        }

        $before = $user->realRole()->value;
        $user->update(['role' => $next]);
        $this->audit->record($request->user(), 'user.role_changed', [
            'email' => $user->email,
            'before' => $before,
            'after' => $next->value,
        ], $request, $user->getMorphClass(), $user->id);

        return back()->with('status', 'กำหนดสิทธิ์ของ '.$user->name.' เป็น '.$next->label().' แล้ว');
    }

    public function assignFromApiHub(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();
        abort_unless($this->apiHub->configured(), 503);

        $data = $request->validate([
            'userid' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:190'],
            'role' => ['required', Rule::in(array_map(
                static fn (UserRole $role) => $role->value,
                UserRole::assignableStaffRoles()
            ))],
        ]);

        if (blank($data['userid'] ?? null) && blank($data['email'] ?? null)) {
            throw ValidationException::withMessages([
                'email' => 'กรุณาเลือกผู้ใช้จากผลการค้นหา ApiHub',
            ]);
        }

        try {
            $profile = filled($data['userid'] ?? null)
                ? $this->apiHub->findById($data['userid'])
                : $this->apiHub->findByEmail((string) $data['email']);
        } catch (RuntimeException $e) {
            return back()->with('error', $e->getMessage())->withInput();
        }

        if ($profile === null || $profile['email'] === '') {
            return back()->with('error', 'ไม่พบผู้ใช้ใน ApiHub')->withInput();
        }

        $accountType = $this->allowedEmail->accountType($profile['email']);
        if ($accountType === null) {
            return back()->with('error', 'อีเมลจาก ApiHub ไม่ถูกต้อง')->withInput();
        }

        $role = UserRole::from($data['role']);
        $user = User::query()->where('email', $profile['email'])->first();

        if ($user !== null
            && $user->realRole() === UserRole::SuperAdmin
            && $role !== UserRole::SuperAdmin
        ) {
            $remaining = User::query()->where('role', UserRole::SuperAdmin)->whereKeyNot($user->id)->count();
            if ($remaining === 0) {
                return back()->with('error', 'ต้องมีผู้ดูแลระบบสูงสุดอย่างน้อยหนึ่งคน');
            }
        }

        $before = $user?->realRole()->value;
        $wasNew = $user === null;

        $user ??= new User([
            'email' => $profile['email'],
            'account_type' => $accountType,
        ]);

        $user->fill([
            'name' => $profile['name'],
            'email' => $profile['email'],
            'account_type' => $accountType,
            'role' => $role,
        ]);
        $user->save();

        $this->audit->record($request->user(), $wasNew ? 'user.role_assigned_from_apihub' : 'user.role_changed', [
            'email' => $user->email,
            'userid' => $profile['userid'],
            'before' => $before,
            'after' => $role->value,
            'source' => 'apihub',
        ], $request, $user->getMorphClass(), $user->id);

        return redirect()
            ->route('admin.users', ['q' => $profile['email']])
            ->with('status', ($wasNew ? 'เพิ่มและกำหนดสิทธิ์' : 'อัปเดตสิทธิ์').'ของ '.$user->name.' เป็น '.$role->label().' แล้ว');
    }

    public function cover(Request $request): RedirectResponse
    {
        $this->ensureSuperAdmin();

        $data = $request->validate([
            'officer_user_id' => ['required', 'exists:users,id', 'different:backup_user_id'],
            'backup_user_id' => ['required', 'exists:users,id'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'area' => ['nullable', 'string', 'max:120'],
        ]);

        $cover = OfficerCover::query()->create($data);
        $this->audit->record($request->user(), 'officer.backup_assigned', $data, $request, $cover->getMorphClass(), $cover->id);

        return back()->with('status', 'กำหนดเจ้าหน้าที่สำรองแล้ว ระบบจะมอบหมายงานในช่วงวันที่ระบุ');
    }

    private function ensureSuperAdmin(): void
    {
        $user = auth()->user();
        abort_unless(
            $user !== null
            && $user->realRole() === UserRole::SuperAdmin
            && $user->role === UserRole::SuperAdmin,
            403
        );
    }
}
