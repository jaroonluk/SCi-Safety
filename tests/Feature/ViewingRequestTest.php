<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\Building;
use App\Models\User;
use App\Models\ViewingRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ViewingRequestTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_form_loads_buildings_from_catalog(): void
    {
        Building::query()->insert([
            ['rep_build' => 'SC.01', 'rep_room' => '1101'],
            ['rep_build' => 'SC.01', 'rep_room' => '1201'],
            ['rep_build' => 'SC.02', 'rep_room' => '2101'],
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('requests.create'))
            ->assertOk()
            ->assertSee('อาคาร SC.01', false)
            ->assertSee('อาคาร SC.02', false)
            ->assertSee('ค้นหาหรือเลือกอาคาร', false)
            ->assertSee('เพิ่มอาคารใหม่', false)
            ->assertSee('building-catalog-data', false)
            ->assertSee('ห้องหรือจุดที่จำได้', false)
            ->assertSee('ระบุห้องหรือจุดที่จำได้ด้วยตนเอง', false);
    }

    public function test_a_signed_in_user_can_submit_and_track_their_own_request(): void
    {
        $user = User::factory()->create(['email' => 'student@kkumail.com']);

        $this->actingAs($user)
            ->get(route('requests.create'))
            ->assertOk()
            ->assertDontSee('type="file"', false);

        $this->actingAs($user)
            ->post(route('requests.store'), $this->payload())
            ->assertRedirect();

        $request = ViewingRequest::query()->where('user_id', $user->id)->first();
        $this->assertNotNull($request);
        $this->assertSame('lost_property', $request->incident_type->value);

        $this->actingAs($user)
            ->get(route('requests.index'))
            ->assertOk()
            ->assertSee($request->reference)
            ->assertSee('รอเจ้าหน้าที่ตรวจสอบ')
            ->assertSee('เจ้าหน้าที่กำลังตรวจคำขอ')
            ->assertSee('อยู่ระหว่างดำเนินการ');

        $this->actingAs($user)
            ->get(route('requests.show', $request))
            ->assertOk()
            ->assertSee('รอเจ้าหน้าที่ตรวจสอบ')
            ->assertSee('ขั้นตอนการขอดูภาพ')
            ->assertSee('ตอนนี้อยู่ขั้นตอนที่ 2 จาก 5')
            ->assertSee('ยื่นคำขอ')
            ->assertSee('เจ้าหน้าที่ตรวจ')
            ->assertSee('ผู้บริหารพิจารณา')
            ->assertSee('นัดหมายดูภาพ')
            ->assertSee('ดูภาพและปิดเรื่อง')
            ->assertSee('กำลังดำเนินการ')
            ->assertSee('ข้อมูลที่ท่านกรอก')
            ->assertSee('เวลา')
            ->assertSee('น.')
            ->assertSee('ไม่มีการดาวน์โหลดหรือส่งมอบไฟล์ภาพ');
    }

    public function test_another_user_cannot_open_the_request(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $request = ViewingRequest::query()->create([
            'user_id' => $owner->id,
            'reference' => 'SCI-20260929-0001',
            'incident_type' => 'accident',
            'purpose' => 'ตรวจสอบอุบัติเหตุ',
            'started_at' => now()->subHour(),
            'ended_at' => now(),
            'building' => 'อาคาร 1',
            'location' => 'โถงชั้น 1',
            'urgency' => 'normal',
            'details' => 'ลื่นล้มบริเวณบันได',
            'status' => 'submitted',
            'privacy_notice_version' => ViewingRequest::PRIVACY_NOTICE_VERSION,
            'privacy_accepted_at' => now(),
        ]);

        $this->actingAs($other)
            ->get(route('requests.show', $request))
            ->assertNotFound();
    }

    public function test_privacy_acknowledgement_is_required(): void
    {
        $user = User::factory()->create();
        $payload = $this->payload();
        unset($payload['privacy_accepted']);

        $this->actingAs($user)
            ->from(route('requests.create'))
            ->post(route('requests.store'), $payload)
            ->assertRedirect(route('requests.create'))
            ->assertSessionHasErrors('privacy_accepted');

        $this->assertDatabaseCount('viewing_requests', 0);
    }

    public function test_officer_can_record_on_behalf_and_skip_own_approval(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin, 'email' => 'officer@kku.ac.th']);
        $director = User::factory()->create(['role' => UserRole::Director]);

        $this->actingAs($officer)
            ->get(route('requests.create'))
            ->assertOk()
            ->assertSee('บันทึกแทนผู้แจ้ง')
            ->assertSee('ข้ามขั้นอนุมัติของเจ้าหน้าที่');

        $this->actingAs($officer)
            ->post(route('requests.store'), $this->payload([
                'on_behalf' => '1',
                'intake_channel' => 'โทรศัพท์',
                'informant_name' => 'สมชาย ใจดี',
                'on_behalf_reason' => 'ผู้แจ้งไม่สะดวกใช้ระบบ',
                'technical_result' => 'found',
                'technical_note' => 'พบภาพชัดเจนในช่วงเวลาที่แจ้ง',
            ]))
            ->assertRedirect();

        $request = ViewingRequest::query()->latest('id')->first();
        $this->assertNotNull($request);
        $this->assertTrue($request->on_behalf);
        $this->assertSame('approve', $request->officer_decision);
        $this->assertSame($officer->id, $request->officer_reviewed_by_id);
        $this->assertSame($officer->id, $request->recorded_by_id);
        $this->assertSame(RequestStatus::PendingDirector, $request->status);
        $this->assertSame('สมชาย ใจดี', $request->informant_name);

        $this->actingAs($director)
            ->get(route('requests.show', $request))
            ->assertOk()
            ->assertSee('พิจารณาคำขอ')
            ->assertSee('เจ้าหน้าที่บันทึกแทนผู้แจ้ง')
            ->assertSee('สมชาย ใจดี')
            ->assertSee($officer->email)
            ->assertDontSee('ข้อมูลที่ท่านกรอก');
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'incident_type' => 'lost_property',
            'purpose' => 'ตามหาโน้ตบุ๊กที่หายในอาคารเรียน',
            'started_at' => now()->subHours(2)->format('Y-m-d\TH:i'),
            'ended_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'building' => 'อาคารวิทยาศาสตร์ 1',
            'floor' => '2',
            'location' => 'หน้าห้อง 220',
            'urgency' => 'normal',
            'details' => 'โน้ตบุ๊กสีดำหายระหว่างพักเที่ยง',
            'requester_kind' => 'student_sci',
            'phone' => '0812345678',
            'privacy_notice_version' => \App\Models\PrivacyNotice::current()->version,
            'privacy_accepted' => '1',
        ], $overrides);
    }
}
