<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Camera;
use App\Models\CameraInspection;
use App\Models\RepairTicket;
use App\Models\User;
use App\Services\CameraInspectionReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CameraInspectionRoundsTest extends TestCase
{
    use RefreshDatabase;

    public function test_same_camera_can_be_inspected_and_repaired_three_times_in_one_month(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin]);
        $camera = Camera::query()->create([
            'code' => 'CAM-R3',
            'name' => 'กล้องซ่อมซ้ำ',
            'building' => 'SC.01',
            'coverage' => 'โถง',
            'status' => 'normal',
            'retention_days' => 30,
        ]);

        $this->actingAs($officer)->get(route('cameras.index'))->assertOk();

        $period = now()->format('Y-m');
        $round1 = CameraInspection::query()
            ->where('camera_id', $camera->id)
            ->where('period', $period)
            ->where('round', 1)
            ->first();
        $this->assertNotNull($round1);

        for ($round = 1; $round <= 3; $round++) {
            $inspection = CameraInspection::query()
                ->where('camera_id', $camera->id)
                ->where('period', $period)
                ->where('round', $round)
                ->firstOrFail();

            $this->actingAs($officer)->post(route('inspections.update', $inspection), [
                'result' => 'no_signal',
                'note' => 'รอบ '.$round,
            ])->assertRedirect();

            $ticket = RepairTicket::query()
                ->where('camera_inspection_id', $inspection->id)
                ->latest('id')
                ->first();
            $this->assertNotNull($ticket);
            $this->assertSame('open', $ticket->status);
            $this->assertSame('waiting_repair', $camera->fresh()->status);

            $this->actingAs($officer)->post(route('tickets.update', $ticket), [
                'status' => 'done',
            ])->assertRedirect();
            $this->assertSame('normal', $camera->fresh()->status);

            if ($round < 3) {
                $this->actingAs($officer)
                    ->post(route('inspections.new-round', $camera))
                    ->assertRedirect();
            }
        }

        $this->assertSame(3, CameraInspection::query()
            ->where('camera_id', $camera->id)
            ->where('period', $period)
            ->whereNotNull('result')
            ->count());
        $this->assertSame(3, RepairTicket::query()
            ->whereHas('inspection', fn ($q) => $q->where('camera_id', $camera->id)->where('period', $period))
            ->where('status', 'done')
            ->count());

        $summary = app(CameraInspectionReport::class)->summarize('month', (int) now()->format('Y'), $period);
        $this->assertSame(3, $summary['rounds_total']);
        $this->assertSame(3, $summary['problems_total']);
        $this->assertSame(3, $summary['repairs_total']);
        $this->assertSame('CAM-R3', $summary['top_problem_cameras'][0]['code']);
        $this->assertSame(3, $summary['top_problem_cameras'][0]['problems']);
    }

    public function test_cameras_page_shows_inspection_summary_panel(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin]);
        Camera::query()->create([
            'code' => 'CAM-SUM',
            'name' => 'กล้องสรุป',
            'building' => 'SC.02',
            'coverage' => 'ลิฟต์',
            'status' => 'normal',
            'retention_days' => 30,
        ]);

        $this->actingAs($officer)
            ->get(route('cameras.index'))
            ->assertOk()
            ->assertSee('สรุปการตรวจ / ปัญหาของกล้อง')
            ->assertSee('เปิดรอบตรวจใหม่', false)
            ->assertSee('รอบตรวจที่บันทึกแล้ว');
    }
}
