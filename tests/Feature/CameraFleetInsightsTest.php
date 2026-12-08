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

        $summary = app(CameraFleetInsights::class)->summary();

        $this->assertSame(2, $summary['cameras_total']);
        $this->assertSame(1, $summary['cameras_normal']);
        $this->assertSame(1, $summary['cameras_faulty']);
        $this->assertSame(1, $summary['gaps_total']);
        $this->assertSame(1, $summary['gaps_high']);
        $this->assertSame(1, $summary['requests_total']);
        $this->assertSame(1, $summary['requests_served']);
        $this->assertSame(1, $summary['open_repairs']);
        $this->assertSame((int) now()->format('Y'), $summary['selected_year_ce']);

        $thisYear = collect($summary['yearly'])->firstWhere('year_ce', (int) now()->format('Y'));
        $this->assertNotNull($thisYear);
        $this->assertSame(1, $thisYear['requests']);
        $this->assertSame(1, $thisYear['served']);
        $this->assertSame(1, $thisYear['viewed']);
        $this->assertSame(1, $thisYear['repairs']);
        $this->assertSame(1, $thisYear['faults']);
    }

    public function test_yearly_rows_only_include_years_with_data_newest_first(): void
    {
        $owner = User::factory()->create();
        $current = (int) now()->format('Y');
        $older = $current - 2;

        $this->makeRequest($owner, 'SCI-YR-NEW', now());
        $this->makeRequest($owner, 'SCI-YR-OLD', now()->copy()->year($older)->month(6)->day(15));

        $summary = app(CameraFleetInsights::class)->summary();
        $years = collect($summary['yearly'])->pluck('year_ce')->all();

        $this->assertSame([$current, $older], $years);
        $this->assertNotContains($current - 1, $years);
        $this->assertSame($current, $summary['selected_year_ce']);
        $this->assertSame(1, $summary['requests_total']);
    }

    public function test_selected_year_filters_dashboard_activity_metrics(): void
    {
        $owner = User::factory()->create();
        $current = (int) now()->format('Y');
        $older = $current - 1;

        $this->makeRequest($owner, 'SCI-SEL-NEW', now(), RequestStatus::Viewed);
        $this->makeRequest($owner, 'SCI-SEL-OLD-1', now()->copy()->year($older)->month(3)->day(1), RequestStatus::Viewed);
        $this->makeRequest($owner, 'SCI-SEL-OLD-2', now()->copy()->year($older)->month(8)->day(1), RequestStatus::NoFootage);

        $summary = app(CameraFleetInsights::class)->summary($older);

        $this->assertSame($older, $summary['selected_year_ce']);
        $this->assertSame($older + 543, $summary['selected_year_be']);
        $this->assertSame(2, $summary['requests_total']);
        $this->assertSame(1, $summary['requests_served']);
        $this->assertSame(1, $summary['requests_no_footage']);
    }

    public function test_cameras_page_shows_value_dashboard_and_year_filter(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin]);
        $owner = User::factory()->create();
        Camera::query()->create([
            'code' => 'CAM-DASH',
            'name' => 'กล้องแดชบอร์ด',
            'building' => 'SC.01',
            'coverage' => 'โถง',
            'status' => 'normal',
            'retention_days' => 30,
        ]);
        $this->makeRequest($owner, 'SCI-DASH-1', now());

        $year = (int) now()->format('Y');
        $yearBe = $year + 543;

        $this->actingAs($officer)
            ->get(route('cameras.index', ['year' => $year]))
            ->assertOk()
            ->assertSee('แดชบอร์ดความคุ้มค่ากล้องวงจรปิด')
            ->assertSee('กล้องทั้งหมด')
            ->assertSee('การใช้บริการขอดูภาพรายปี')
            ->assertSee('การชำรุด / ซ่อมรายปี')
            ->assertSee('เลือกปี')
            ->assertSee('พ.ศ. '.$yearBe)
            ->assertSee('กำลังแสดงข้อมูลปี');
    }

    private function makeRequest(
        User $owner,
        string $reference,
        $createdAt,
        RequestStatus $status = RequestStatus::Submitted,
    ): ViewingRequest {
        $record = ViewingRequest::query()->create([
            'user_id' => $owner->id,
            'reference' => $reference,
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
            'status' => $status,
            'privacy_notice_version' => '2026-09-29',
            'privacy_accepted_at' => now(),
        ]);

        $record->forceFill([
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ])->saveQuietly();

        return $record->fresh();
    }
}
