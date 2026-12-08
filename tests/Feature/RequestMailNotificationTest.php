<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Models\ViewingRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RequestMailNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'sci.kku_mail.client_id' => 'test-client',
            'sci.kku_mail.secret_key' => 'test-secret',
            'sci.kku_mail.token_url' => 'https://api.kku.ac.th/v3/auth/token',
            'sci.kku_mail.send_url' => 'https://api.kku.ac.th/v3/email/send',
            'sci.kku_mail.redirect_to' => 'jaroonluk@kku.ac.th',
            'app.url' => 'https://safety.sc.kku.ac.th',
        ]);

        Http::fake([
            'api.kku.ac.th/v3/auth/token' => Http::response(['token' => 'fake-token'], 200),
            'api.kku.ac.th/v3/email/send' => Http::response(['ok' => true], 200),
        ]);
    }

    public function test_new_request_redirects_to_test_inbox_with_officer_wording(): void
    {
        User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'email' => 'officer@kku.ac.th',
        ]);
        $requester = User::factory()->create(['name' => 'ผู้ยื่นทดสอบ']);

        $this->actingAs($requester)
            ->post(route('requests.store'), $this->payload())
            ->assertRedirect();

        $record = ViewingRequest::query()->latest('id')->first();
        $this->assertNotNull($record);

        Http::assertSent(function ($request) use ($record) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'jaroonluk@kku.ac.th'
                && str_contains((string) $request['subject'], $record->reference)
                && str_contains((string) $request['message'], 'เรียน เจ้าหน้าที่ผู้รับผิดชอบคำขอ')
                && str_contains((string) $request['message'], 'ตรวจสอบและพิจารณาคำขอ')
                && str_contains((string) $request['message'], route('requests.show', $record, absolute: true));
        });
    }

    public function test_officer_approve_redirects_with_director_wording(): void
    {
        $officer = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'name' => 'เจ้าหน้าที่ทดสอบ',
            'email' => 'officer-test@kku.ac.th',
        ]);
        User::factory()->create([
            'role' => UserRole::Director,
            'email' => 'director@kku.ac.th',
        ]);
        $record = $this->request(User::factory()->create());

        $this->actingAs($officer)->post(route('requests.technical', $record), [
            'technical_result' => 'found',
            'technical_note' => 'พบภาพ',
            'decision' => 'approve',
        ])->assertRedirect();

        $fresh = $record->fresh();
        $this->assertSame(RequestStatus::PendingDirector, $fresh->status);
        $this->assertSame($officer->id, $fresh->officer_reviewed_by_id);

        Http::assertSent(function ($request) use ($record, $officer) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'jaroonluk@kku.ac.th'
                && str_contains((string) $request['subject'], $record->reference)
                && str_contains((string) $request['message'], 'เรียน ผู้อำนวยการกองบริหารงานคณะ')
                && str_contains((string) $request['message'], $officer->name)
                && str_contains((string) $request['message'], 'พิจารณาคำขอผ่านระบบ')
                && str_contains((string) $request['message'], route('requests.show', $record, absolute: true));
        });
    }

    public function test_officer_reject_emails_requester_with_reason_and_officer_name(): void
    {
        $officer = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'name' => 'เจ้าหน้าที่ไม่เห็นชอบ',
            'email' => 'reject-officer@kku.ac.th',
        ]);
        $requester = User::factory()->create([
            'name' => 'ผู้ยื่นที่ถูกปฏิเสธ',
            'email' => 'requester@kkumail.com',
        ]);
        $record = $this->request($requester);

        $this->actingAs($officer)->post(route('requests.technical', $record), [
            'technical_result' => 'found',
            'technical_note' => 'ตรวจสอบแล้วไม่เข้าข่าย',
            'decision' => 'reject',
            'reject_reason' => 'เอกสารไม่ครบถ้วน',
        ])->assertRedirect();

        $fresh = $record->fresh();
        $this->assertSame(RequestStatus::Rejected, $fresh->status);
        $this->assertSame($officer->id, $fresh->officer_reviewed_by_id);
        $this->assertStringContainsString('เอกสารไม่ครบถ้วน', (string) $fresh->technical_note);

        Http::assertSent(function ($request) use ($record, $officer) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'jaroonluk@kku.ac.th'
                && str_contains((string) $request['subject'], $record->reference)
                && str_contains((string) $request['message'], 'ผู้ยื่นที่ถูกปฏิเสธ')
                && str_contains((string) $request['message'], $officer->name)
                && str_contains((string) $request['message'], 'เอกสารไม่ครบถ้วน')
                && str_contains((string) $request['message'], 'ไม่ได้รับความเห็นชอบ');
        });
    }

    public function test_officer_more_info_emails_requester_with_note_and_edit_link(): void
    {
        $officer = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'name' => 'เจ้าหน้าที่ขอข้อมูล',
            'email' => 'more-info-officer@kku.ac.th',
        ]);
        $requester = User::factory()->create([
            'name' => 'ผู้ยื่นที่ต้องเติมข้อมูล',
            'email' => 'need-more@kkumail.com',
        ]);
        $record = $this->request($requester, ['reference' => 'SCI-MAIL-MORE']);

        $this->actingAs($officer)->post(route('requests.more', $record), [
            'more_info_note' => 'ขอเลขที่หนังสือราชการเพิ่มเติม',
        ])->assertRedirect();

        $fresh = $record->fresh();
        $this->assertSame(RequestStatus::MoreInfo, $fresh->status);
        $this->assertSame($officer->id, $fresh->officer_reviewed_by_id);
        $this->assertStringContainsString('ขอเลขที่หนังสือราชการเพิ่มเติม', (string) $fresh->technical_note);

        Http::assertSent(function ($request) use ($officer, $record) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'jaroonluk@kku.ac.th'
                && str_contains((string) $request['subject'], 'SCI-MAIL-MORE')
                && str_contains((string) $request['message'], 'ผู้ยื่นที่ต้องเติมข้อมูล')
                && str_contains((string) $request['message'], $officer->name)
                && str_contains((string) $request['message'], 'ขอเลขที่หนังสือราชการเพิ่มเติม')
                && str_contains((string) $request['message'], 'ส่งข้อมูลเพิ่ม')
                && str_contains((string) $request['message'], route('requests.show', $record, absolute: true));
        });
    }

    public function test_officer_refer_security_emails_requester_with_message_and_skips_executives(): void
    {
        $officer = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'name' => 'เจ้าหน้าที่แนะ รปภ.',
            'email' => 'refer-officer@kku.ac.th',
        ]);
        $requester = User::factory()->create([
            'name' => 'ผู้ยื่นที่ต้องติดต่อ รปภ.',
            'email' => 'refer-requester@kkumail.com',
        ]);
        $record = $this->request($requester, ['reference' => 'SCI-MAIL-REFER']);

        $this->actingAs($officer)->post(route('requests.refer-security', $record), [
            'message' => 'กรุณาติดต่อสำนักงาน รปภ.มข. ที่อาคารอธิการ เพื่อดำเนินการต่อ',
        ])->assertRedirect();

        $fresh = $record->fresh();
        $this->assertSame(RequestStatus::ReferSecurity, $fresh->status);
        $this->assertSame('refer_security', $fresh->officer_decision);
        $this->assertSame($officer->id, $fresh->officer_reviewed_by_id);
        $this->assertStringContainsString('กรุณาติดต่อสำนักงาน รปภ.มข.', (string) $fresh->technical_note);

        Http::assertSent(function ($request) use ($officer, $record) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'jaroonluk@kku.ac.th'
                && str_contains((string) $request['subject'], 'SCI-MAIL-REFER')
                && str_contains((string) $request['subject'], 'รปภ.มข.')
                && str_contains((string) $request['message'], 'ผู้ยื่นที่ต้องติดต่อ รปภ.')
                && str_contains((string) $request['message'], $officer->name)
                && str_contains((string) $request['message'], 'กรุณาติดต่อสำนักงาน รปภ.มข. ที่อาคารอธิการ เพื่อดำเนินการต่อ')
                && str_contains((string) $request['message'], 'ไม่ได้ส่งต่อไปยังผู้บริหาร')
                && str_contains((string) $request['message'], route('requests.show', $record, absolute: true));
        });

        Http::assertNotSent(function ($request) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && (
                    str_contains((string) $request['message'], 'เรียน ผู้อำนวยการกองบริหารงานคณะ')
                    || str_contains((string) $request['message'], 'เรียน รองคณบดีฝ่ายบริหาร')
                );
        });
    }

    public function test_director_escalate_and_approve_redirect_with_role_wording(): void
    {
        $responsible = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'name' => 'เจ้าหน้าที่ผู้ส่งเรื่อง',
            'email' => 'officer-main@kku.ac.th',
        ]);
        User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'email' => 'officer-other@kku.ac.th',
        ]);
        $director = User::factory()->create(['role' => UserRole::Director]);
        User::factory()->create([
            'role' => UserRole::AssociateDean,
            'email' => 'dean@kku.ac.th',
        ]);

        $escalated = $this->request(User::factory()->create(), [
            'status' => RequestStatus::PendingDirector,
            'reference' => 'SCI-MAIL-ESC',
            'officer_decision' => 'approve',
            'officer_reviewed_by_id' => $responsible->id,
        ]);

        $this->actingAs($director)->post(route('requests.decide', $escalated), [
            'decision' => 'escalate',
        ])->assertRedirect();

        Http::assertSent(function ($request) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'jaroonluk@kku.ac.th'
                && str_contains((string) $request['subject'], 'SCI-MAIL-ESC')
                && str_contains((string) $request['message'], 'เรียน รองคณบดีฝ่ายบริหาร')
                && str_contains((string) $request['message'], 'ผู้อำนวยการกองบริหารงานคณะได้ส่งเรื่อง');
        });

        config(['sci.kku_mail.redirect_to' => '']);

        $approved = $this->request(User::factory()->create(), [
            'status' => RequestStatus::PendingDirector,
            'reference' => 'SCI-MAIL-OK',
            'officer_decision' => 'approve',
            'officer_reviewed_by_id' => $responsible->id,
        ]);

        $this->actingAs($director)->post(route('requests.decide', $approved), [
            'decision' => 'approve',
        ])->assertRedirect();

        Http::assertSent(function ($request) use ($responsible) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === $responsible->email
                && str_contains((string) $request['subject'], 'SCI-MAIL-OK')
                && str_contains((string) $request['message'], $responsible->name)
                && str_contains((string) $request['message'], 'ได้รับการอนุมัติแล้ว')
                && str_contains((string) $request['message'], 'ประสานงานกับผู้ยื่นคำขอ');
        });

        Http::assertNotSent(function ($request) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'officer-other@kku.ac.th';
        });

        $rejected = $this->request(User::factory()->create(), [
            'status' => RequestStatus::PendingDirector,
            'reference' => 'SCI-MAIL-NO',
            'officer_decision' => 'approve',
            'officer_reviewed_by_id' => $responsible->id,
        ]);

        $this->actingAs($director)->post(route('requests.decide', $rejected), [
            'decision' => 'reject',
            'comment' => 'เอกสารไม่ครบ',
        ])->assertRedirect();

        Http::assertSent(function ($request) use ($responsible) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === $responsible->email
                && str_contains((string) $request['subject'], 'SCI-MAIL-NO')
                && str_contains((string) $request['message'], 'ไม่ได้รับการอนุมัติ')
                && str_contains((string) $request['message'], 'เอกสารไม่ครบ');
        });
    }

    public function test_associate_dean_decision_emails_only_responsible_officer(): void
    {
        config(['sci.kku_mail.redirect_to' => '']);

        $responsible = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'name' => 'เจ้าหน้าที่ส่งเรื่อง',
            'email' => 'dean-officer@kku.ac.th',
        ]);
        User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'email' => 'other-officer@kku.ac.th',
        ]);
        $dean = User::factory()->create([
            'role' => UserRole::AssociateDean,
            'name' => 'รองคณบดีทดสอบ',
            'email' => 'dean-actor@kku.ac.th',
        ]);

        $approved = $this->request(User::factory()->create(), [
            'status' => RequestStatus::PendingDean,
            'reference' => 'SCI-DEAN-OK',
            'officer_decision' => 'approve',
            'officer_reviewed_by_id' => $responsible->id,
        ]);

        $this->actingAs($dean)->post(route('requests.decide', $approved), [
            'decision' => 'approve',
        ])->assertRedirect();

        $this->assertSame(RequestStatus::Approved, $approved->fresh()->status);
        $this->assertSame($dean->id, $approved->fresh()->dean_reviewed_by_id);

        Http::assertSent(function ($request) use ($responsible) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === $responsible->email
                && str_contains((string) $request['subject'], 'SCI-DEAN-OK')
                && str_contains((string) $request['message'], $responsible->name)
                && str_contains((string) $request['message'], 'รองคณบดีฝ่ายบริหาร')
                && str_contains((string) $request['message'], 'ได้รับการอนุมัติแล้ว');
        });
        Http::assertNotSent(function ($request) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'other-officer@kku.ac.th';
        });

        $rejected = $this->request(User::factory()->create(), [
            'status' => RequestStatus::PendingDean,
            'reference' => 'SCI-DEAN-NO',
            'officer_decision' => 'approve',
            'officer_reviewed_by_id' => $responsible->id,
        ]);

        $this->actingAs($dean)->post(route('requests.decide', $rejected), [
            'decision' => 'reject',
            'comment' => 'ยังไม่เข้าเงื่อนไข',
        ])->assertRedirect();

        Http::assertSent(function ($request) use ($responsible) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === $responsible->email
                && str_contains((string) $request['subject'], 'SCI-DEAN-NO')
                && str_contains((string) $request['message'], 'ไม่ได้รับการอนุมัติ')
                && str_contains((string) $request['message'], 'ยังไม่เข้าเงื่อนไข')
                && str_contains((string) $request['message'], 'รองคณบดีฝ่ายบริหาร');
        });
        Http::assertNotSent(function ($request) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && ($request['to'] ?? '') === 'other-officer@kku.ac.th'
                && str_contains((string) ($request['subject'] ?? ''), 'SCI-DEAN-NO');
        });
    }

    public function test_schedule_emails_requester_with_appointment_details(): void
    {
        $officer = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'name' => 'เจ้าหน้าที่นัดหมาย',
            'email' => 'scheduler@kku.ac.th',
        ]);
        $requester = User::factory()->create([
            'name' => 'ผู้ยื่นที่ได้รับนัด',
            'email' => 'appointment-user@kkumail.com',
        ]);
        $record = $this->request($requester, [
            'status' => RequestStatus::Approved,
            'reference' => 'SCI-MAIL-APT',
            'officer_decision' => 'approve',
            'officer_reviewed_by_id' => $officer->id,
        ]);

        $when = now()->addDay()->setTime(10, 30);

        $this->actingAs($officer)->post(route('requests.schedule', $record), [
            'appointment_at' => $when->format('Y-m-d H:i:s'),
            'appointment_place' => 'ห้องควบคุมความปลอดภัย',
            'participants' => 'ผู้ยื่นและเจ้าหน้าที่',
        ])->assertRedirect();

        $this->assertSame(RequestStatus::Scheduled, $record->fresh()->status);

        Http::assertSent(function ($request) use ($record) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === 'jaroonluk@kku.ac.th'
                && str_contains((string) $request['subject'], 'SCI-MAIL-APT')
                && str_contains((string) $request['message'], 'ผู้ยื่นที่ได้รับนัด')
                && str_contains((string) $request['message'], 'ห้องควบคุมความปลอดภัย')
                && str_contains((string) $request['message'], 'ผู้ยื่นและเจ้าหน้าที่')
                && str_contains((string) $request['message'], 'ยืนยันนัดหมาย')
                && str_contains((string) $request['message'], route('requests.show', $record, absolute: true));
        });
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function payload(array $extra = []): array
    {
        return array_merge([
            'requester_kind' => 'student_sci',
            'identifier' => '653040001-1',
            'phone' => '0812345678',
            'incident_type' => 'lost_property',
            'purpose' => 'ตามหาของหาย',
            'started_at' => now()->subHours(3)->format('Y-m-d\TH:i'),
            'ended_at' => now()->subHour()->format('Y-m-d\TH:i'),
            'building' => 'SC.01',
            'location' => 'โถงชั้น 1',
            'urgency' => 'normal',
            'details' => 'รายละเอียดสั้น ๆ',
            'privacy_notice_version' => \App\Models\PrivacyNotice::current()->version,
            'privacy_accepted' => '1',
        ], $extra);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function request(User $owner, array $extra = []): ViewingRequest
    {
        return ViewingRequest::query()->create(array_merge([
            'user_id' => $owner->id,
            'reference' => 'SCI-MAIL-'.str_pad((string) random_int(1, 9999), 4, '0', STR_PAD_LEFT),
            'incident_type' => 'lost_property',
            'purpose' => 'ตามหาของ',
            'started_at' => now()->subHours(2),
            'ended_at' => now()->subHour(),
            'building' => 'SC01',
            'location' => 'โถงชั้น 1',
            'urgency' => 'normal',
            'details' => 'รายละเอียดเหตุการณ์',
            'requester_kind' => 'student_sci',
            'phone' => '0811111111',
            'status' => RequestStatus::Submitted,
            'privacy_notice_version' => '2026-09-29',
            'privacy_accepted_at' => now(),
        ], $extra));
    }
}
