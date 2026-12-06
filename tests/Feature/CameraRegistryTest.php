<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Camera;
use App\Models\CoverageGap;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CameraRegistryTest extends TestCase
{
    use RefreshDatabase;

    public function test_officer_can_create_update_and_delete_camera(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin]);

        $this->actingAs($officer)->post(route('cameras.store'), [
            'code' => 'CAM-01',
            'name' => 'กล้องโถง',
            'building' => 'SC.01',
            'floor' => '1',
            'coverage' => 'โถงชั้น 1',
            'status' => 'normal',
            'retention_days' => 30,
        ])->assertRedirect(route('cameras.index'));

        $camera = Camera::query()->where('code', 'CAM-01')->first();
        $this->assertNotNull($camera);

        $this->actingAs($officer)->put(route('cameras.update', $camera), [
            'code' => 'CAM-01',
            'name' => 'กล้องโถงหลัก',
            'building' => 'SC.01',
            'floor' => '1',
            'coverage' => 'โถงชั้น 1 ฝั่งตะวันออก',
            'status' => 'waiting_repair',
            'retention_days' => 45,
        ])->assertRedirect(route('cameras.index'));

        $this->assertSame('กล้องโถงหลัก', $camera->fresh()->name);
        $this->assertSame(45, $camera->fresh()->retention_days);

        $this->actingAs($officer)
            ->get(route('cameras.index'))
            ->assertOk()
            ->assertSee('CAM-01')
            ->assertSee('แก้ไข')
            ->assertSee('ตรวจเช็กเดือน');

        $this->actingAs($officer)
            ->delete(route('cameras.destroy', $camera))
            ->assertRedirect(route('cameras.index'));

        $this->assertDatabaseMissing('cameras', ['id' => $camera->id]);
    }

    public function test_officer_can_create_update_and_delete_coverage_gap(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin]);

        $this->actingAs($officer)->post(route('cameras.gaps'), [
            'building' => 'SC.02',
            'location' => 'บันไดหนีไฟ',
            'reason' => 'จุดอับ',
            'priority' => 'high',
        ])->assertRedirect(route('cameras.index'));

        $gap = CoverageGap::query()->first();
        $this->assertNotNull($gap);

        $this->actingAs($officer)->put(route('cameras.gaps.update', $gap), [
            'building' => 'SC.02',
            'location' => 'บันไดหนีไฟด้านหลัง',
            'reason' => 'จุดอับและแสงน้อย',
            'priority' => 'medium',
        ])->assertRedirect(route('cameras.index'));

        $this->assertSame('บันไดหนีไฟด้านหลัง', $gap->fresh()->location);

        $this->actingAs($officer)
            ->get(route('cameras.index', ['edit_gap' => $gap->id]))
            ->assertOk()
            ->assertSee('แก้ไขจุดเสี่ยง')
            ->assertSee('บันไดหนีไฟด้านหลัง');

        $this->actingAs($officer)
            ->delete(route('cameras.gaps.destroy', $gap))
            ->assertRedirect(route('cameras.index'));

        $this->assertDatabaseMissing('coverage_gaps', ['id' => $gap->id]);
    }

    public function test_requester_cannot_manage_cameras(): void
    {
        $user = User::factory()->create();
        $camera = Camera::query()->create([
            'code' => 'CAM-X',
            'name' => 'ทดสอบ',
            'building' => 'SC.01',
            'coverage' => 'โถง',
            'status' => 'normal',
            'retention_days' => 30,
        ]);

        $this->actingAs($user)->get(route('cameras.index'))->assertForbidden();
        $this->actingAs($user)->post(route('cameras.store'), [
            'code' => 'CAM-Y',
            'name' => 'ใหม่',
            'building' => 'SC.01',
            'coverage' => 'โถง',
            'status' => 'normal',
            'retention_days' => 30,
        ])->assertForbidden();
        $this->actingAs($user)->delete(route('cameras.destroy', $camera))->assertForbidden();
    }
}
