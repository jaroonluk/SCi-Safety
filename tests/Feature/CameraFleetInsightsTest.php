<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\Camera;
use App\Models\CameraInspection;
use App\Models\CoverageGap;
use App\Models\RepairTicket;
use App\Models\User;
use App\Models\ViewingRequest;
use App\Services\CameraFleetInsights;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CameraFleetInsightsTest extends TestCase
{
    use RefreshDatabase;

    public function test_summary_counts_cameras_repairs_and_yearly_requests(): void
    {
        Camera::query()->create([
            'code' => 'CAM-A',
            'name' => 'กล้อง A',
            'building' => 'SC.01',
            'coverage' => 'โถง',
            'status' => 'normal',
            'retention_days' => 30,
        ]);
        $broken = Camera::query()->create([
            'code' => 'CAM-B',
            'name' => 'กล้อง B',
            'building' => 'SC.02',
            'coverage' => 'ลิฟต์',
            'status' => 'waiting_repair',
            'retention_days' => 30,
        ]);

        CoverageGap::query()->create([
            'building' => 'SC.03',
            'location' => 'บันไดหนีไฟ',
            'reason' => 'จุดอับ',
            'priority' => 'high',
        ]);

        $owner = User::factory()->create();
        ViewingRequest::query()->create([
            'user_id' => $owner->id,
            'reference' => 'SCI-FLEET-1',
            'incident_type' => 'lost_property',
            'purpose' => 'ตามหาของ',
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subHour(),
            'building' => 'SC.01',
            'location' => 'โถง',
            'urgency' => 'normal',
            'details' => 'รายละเอียด',
            'requester_kind' => 'student_sci',
            'phone' => '0811111111',
            'status' => RequestStatus::Viewed,
            'privacy_notice_version' => '2026-09-29',
            'privacy_accepted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $inspection = CameraInspection::query()->create([
            'camera_id' => $broken->id,
            'period' => now()->format('Y-m'),
            'result' => 'no_signal',
            'note' => 'ไม่มีสัญญาณ',
        ]);
        RepairTicket::query()->create([
            'camera_inspection_id' => $inspection->id,
            'status' => 'open',
            'note' => 'รอซ่อม',
        ]);

        $summary = app(CameraFleetInsights::class)->summary(3);

        $this->assertSame(2, $summary['cameras_total']);
        $this->assertSame(1, $summary['cameras_normal']);
        $this->assertSame(1, $summary['cameras_faulty']);
        $this->assertSame(1, $summary['gaps_total']);
        $this->assertSame(1, $summary['gaps_high']);
        $this->assertSame(1, $summary['requests_total']);
        $this->assertSame(1, $summary['requests_served']);
        $this->assertSame(1, $summary['open_repairs']);

        $thisYear = collect($summary['yearly'])->firstWhere('year_ce', (int) now()->format('Y'));
        $this->assertNotNull($thisYear);
        $this->assertSame(1, $thisYear['requests']);
        $this->assertSame(1, $thisYear['served']);
        $this->assertSame(1, $thisYear['viewed']);
        $this->assertSame(1, $thisYear['repairs']);
        $this->assertSame(1, $thisYear['faults']);
    }

    public function test_cameras_page_shows_value_dashboard(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin]);
        Camera::query()->create([
            'code' => 'CAM-DASH',
            'name' => 'กล้องแดชบอร์ด',
            'building' => 'SC.01',
            'coverage' => 'โถง',
            'status' => 'normal',
            'retention_days' => 30,
        ]);

        $this->actingAs($officer)
            ->get(route('cameras.index'))
            ->assertOk()
            ->assertSee('แดชบอร์ดความคุ้มค่ากล้องวงจรปิด')
            ->assertSee('กล้องทั้งหมด')
            ->assertSee('การใช้บริการขอดูภาพรายปี')
            ->assertSee('การชำรุด / ซ่อมรายปี');
    }
}
