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
            'app.url' => 'https://safety.sc.kku.ac.th',
        ]);

        Http::fake([
            'api.kku.ac.th/v3/auth/token' => Http::response(['token' => 'fake-token'], 200),
            'api.kku.ac.th/v3/email/send' => Http::response(['ok' => true], 200),
        ]);
    }

    public function test_new_request_emails_officers_with_system_link(): void
    {
        $officer = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'email' => 'officer@kku.ac.th',
        ]);
        $requester = User::factory()->create(['name' => 'ผู้ยื่นทดสอบ']);

        $this->actingAs($requester)
            ->post(route('requests.store'), $this->payload())
            ->assertRedirect();

        $record = ViewingRequest::query()->latest('id')->first();
        $this->assertNotNull($record);

        Http::assertSent(function ($request) use ($officer, $record) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === $officer->email
                && str_contains((string) $request['subject'], $record->reference)
                && str_contains((string) $request['message'], route('requests.show', $record, absolute: true))
                && str_contains((string) $request['message'], 'เจ้าหน้าที่ผู้รับผิดชอบคำขอ');
        });
    }

    public function test_officer_approve_emails_director(): void
    {
        $officer = User::factory()->create(['role' => UserRole::CctvAdmin]);
        $director = User::factory()->create([
            'role' => UserRole::Director,
            'email' => 'director@kku.ac.th',
        ]);
        $record = $this->request(User::factory()->create());

        $this->actingAs($officer)->post(route('requests.technical', $record), [
            'technical_result' => 'found',
            'technical_note' => 'พบภาพ',
            'decision' => 'approve',
        ])->assertRedirect();

        $this->assertSame(RequestStatus::PendingDirector, $record->fresh()->status);

        Http::assertSent(function ($request) use ($director, $record) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === $director->email
                && str_contains((string) $request['subject'], $record->reference)
                && str_contains((string) $request['message'], 'ผู้อำนวยการกองบริหารงานคณะ')
                && str_contains((string) $request['message'], route('requests.show', $record, absolute: true));
        });
    }

    public function test_director_escalate_emails_dean_and_approve_emails_officers(): void
    {
        $officer = User::factory()->create([
            'role' => UserRole::CctvAdmin,
            'email' => 'officer@kku.ac.th',
        ]);
        $director = User::factory()->create(['role' => UserRole::Director]);
        $dean = User::factory()->create([
            'role' => UserRole::AssociateDean,
            'email' => 'dean@kku.ac.th',
        ]);

        $escalated = $this->request(User::factory()->create(), [
            'status' => RequestStatus::PendingDirector,
            'reference' => 'SCI-MAIL-ESC',
            'officer_decision' => 'approve',
        ]);

        $this->actingAs($director)->post(route('requests.decide', $escalated), [
            'decision' => 'escalate',
        ])->assertRedirect();

        Http::assertSent(function ($request) use ($dean) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === $dean->email
                && str_contains((string) $request['subject'], 'SCI-MAIL-ESC')
                && str_contains((string) $request['message'], 'รองคณบดีฝ่ายบริหาร');
        });

        $approved = $this->request(User::factory()->create(), [
            'status' => RequestStatus::PendingDirector,
            'reference' => 'SCI-MAIL-OK',
            'officer_decision' => 'approve',
        ]);

        $this->actingAs($director)->post(route('requests.decide', $approved), [
            'decision' => 'approve',
        ])->assertRedirect();

        Http::assertSent(function ($request) use ($officer) {
            return $request->url() === 'https://api.kku.ac.th/v3/email/send'
                && $request['to'] === $officer->email
                && str_contains((string) $request['subject'], 'SCI-MAIL-OK')
                && str_contains((string) $request['message'], 'ได้รับการอนุมัติแล้ว')
                && str_contains((string) $request['message'], 'ประสานงานกับผู้ยื่นคำขอ');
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
