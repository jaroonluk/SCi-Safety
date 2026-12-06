<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ApiHubRoleAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_search_and_assign_role_from_apihub(): void
    {
        config([
            'sci.apihub.url' => 'https://sci.kku.ac.th/apihub',
            'sci.apihub.token' => 'test-token',
            'sci.apihub.cache_seconds' => 60,
        ]);

        Http::fake([
            'sci.kku.ac.th/apihub/users' => Http::response([
                [
                    'userid' => 90612,
                    'email' => 'officer@kku.ac.th',
                    'title_fullname' => 'นายสมชาย ใจดี',
                    'fname' => 'สมชาย',
                    'lname' => 'ใจดี',
                    'position' => 'นักวิชาการ',
                    'department_name' => 'กองบริหารงานคณะ',
                ],
                [
                    'userid' => 90001,
                    'email' => 'other@kku.ac.th',
                    'title_fullname' => 'นางสาวทดสอบ',
                    'fname' => 'ทดสอบ',
                    'lname' => 'ระบบ',
                    'position' => 'เจ้าหน้าที่',
                    'department_name' => 'งานทั่วไป',
                ],
            ], 200),
            'sci.kku.ac.th/apihub/users/90612' => Http::response([
                'userid' => 90612,
                'email' => 'officer@kku.ac.th',
                'title_fullname' => 'นายสมชาย ใจดี',
                'fname' => 'สมชาย',
                'lname' => 'ใจดี',
                'position' => 'นักวิชาการ',
                'department_name' => 'กองบริหารงานคณะ',
            ], 200),
        ]);

        $super = User::factory()->create([
            'role' => UserRole::SuperAdmin,
            'email' => 'admin@kku.ac.th',
        ]);

        $this->actingAs($super)
            ->get(route('admin.users.apihub', ['q' => 'officer@kku.ac.th']))
            ->assertOk()
            ->assertJsonFragment([
                'email' => 'officer@kku.ac.th',
                'name' => 'นายสมชาย ใจดี',
            ]);

        $this->actingAs($super)
            ->get(route('admin.users'))
            ->assertOk()
            ->assertSee('พิมพ์แล้วระบบจะค้นหาให้อัตโนมัติ')
            ->assertSee('เจ้าหน้าที่ผู้รับผิดชอบคำขอ');

        $this->actingAs($super)
            ->post(route('admin.users.assign'), [
                'userid' => '90612',
                'email' => 'officer@kku.ac.th',
                'role' => UserRole::CctvAdmin->value,
            ])
            ->assertRedirect();

        $assigned = User::query()->where('email', 'officer@kku.ac.th')->first();
        $this->assertNotNull($assigned);
        $this->assertSame(UserRole::CctvAdmin, $assigned->role);
        $this->assertSame('นายสมชาย ใจดี', $assigned->name);
    }

    public function test_assigned_role_survives_google_style_user_update_path(): void
    {
        $user = User::factory()->create([
            'email' => 'director@kku.ac.th',
            'role' => UserRole::Director,
            'name' => 'ผอ. จาก ApiHub',
        ]);

        // Simulate what Google callback does for an existing pre-assigned user.
        $user->fill([
            'google_id' => 'gid-1',
            'name' => 'ชื่อจาก Google',
            'email' => 'director@kku.ac.th',
            'last_login_at' => now(),
        ]);
        $user->save();

        $this->assertSame(UserRole::Director, $user->fresh()->role);
    }

    public function test_only_super_admin_can_open_users_admin_page(): void
    {
        config([
            'sci.apihub.url' => 'https://sci.kku.ac.th/apihub',
            'sci.apihub.token' => 'test-token',
        ]);

        $super = User::factory()->create(['role' => UserRole::SuperAdmin]);
        $director = User::factory()->create(['role' => UserRole::Director]);
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin]);
        $dean = User::factory()->create(['role' => UserRole::AssociateDean]);

        $this->actingAs($super)->get(route('admin.users'))->assertOk();
        $this->actingAs($director)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($officer)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($dean)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($director)->get(route('admin.users.apihub', ['q' => 'test']))->assertForbidden();
        $this->actingAs($officer)->post(route('admin.users.assign'), [
            'email' => 'x@kku.ac.th',
            'role' => UserRole::CctvAdmin->value,
        ])->assertForbidden();
    }
}
