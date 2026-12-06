<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\OfficerCover;
use App\Models\User;
use App\Models\ViewingRequest;
use Throwable;

class RequestNotifier
{
    public function __construct(
        private readonly KkuMail $mail,
    ) {}

    public function notifySubmitted(ViewingRequest $request): void
    {
        if ($request->status !== RequestStatus::Submitted) {
            return;
        }

        $request->loadMissing('user');
        $link = $this->link($request);
        $subject = '[SCi-Safety] คำขอใหม่ '.$request->reference.' รอตรวจสอบ';
        $body = $this->html(
            'เรียน เจ้าหน้าที่ผู้รับผิดชอบคำขอ',
            [
                'มีผู้ยื่นคำขอดูภาพ CCTV เลขที่ <strong>'.$this->e($request->reference).'</strong>',
                $this->summaryLines($request),
                'กรุณาเข้าสู่ระบบเพื่อตรวจสอบรายละเอียดและพิจารณาคำขอ',
            ],
            $link,
            'เปิดคำขอในระบบ'
        );

        $this->safeSend($this->officerEmails(), $subject, $body);
    }

    public function notifyDirectorReview(ViewingRequest $request): void
    {
        if ($request->status !== RequestStatus::PendingDirector) {
            return;
        }

        $request->loadMissing('user');
        $link = $this->link($request);
        $subject = '[SCi-Safety] รอพิจารณา '.$request->reference;
        $body = $this->html(
            'เรียน ผู้อำนวยการกองบริหารงานคณะ',
            [
                'เจ้าหน้าที่ผู้รับผิดชอบคำขอผ่านเรื่องแล้ว',
                'เลขที่คำขอ <strong>'.$this->e($request->reference).'</strong>',
                $this->summaryLines($request),
                'กรุณาเข้าสู่ระบบเพื่อพิจารณาคำขอ',
            ],
            $link,
            'พิจารณาคำขอ'
        );

        $this->safeSend($this->emailsFor(UserRole::Director), $subject, $body);
    }

    public function notifyDeanReview(ViewingRequest $request): void
    {
        if ($request->status !== RequestStatus::PendingDean) {
            return;
        }

        $request->loadMissing('user');
        $link = $this->link($request);
        $subject = '[SCi-Safety] รอพิจารณา '.$request->reference;
        $body = $this->html(
            'เรียน รองคณบดีฝ่ายบริหาร',
            [
                'ผู้อำนวยการกองบริหารงานคณะส่งเรื่องให้พิจารณา',
                'เลขที่คำขอ <strong>'.$this->e($request->reference).'</strong>',
                $this->summaryLines($request),
                'กรุณาเข้าสู่ระบบเพื่อพิจารณาคำขอ',
            ],
            $link,
            'พิจารณาคำขอ'
        );

        $this->safeSend($this->emailsFor(UserRole::AssociateDean), $subject, $body);
    }

    public function notifyOfficersApproved(ViewingRequest $request): void
    {
        if ($request->status !== RequestStatus::Approved) {
            return;
        }

        $request->loadMissing('user');
        $link = $this->link($request);
        $subject = '[SCi-Safety] อนุมัติแล้ว '.$request->reference.' — ประสานผู้ยื่นคำขอ';
        $body = $this->html(
            'เรียน เจ้าหน้าที่ผู้รับผิดชอบคำขอ',
            [
                'คำขอเลขที่ <strong>'.$this->e($request->reference).'</strong> ได้รับการอนุมัติแล้ว',
                $this->summaryLines($request),
                'กรุณาประสานงานกับผู้ยื่นคำขอเพื่อนัดดูภาพต่อไป',
            ],
            $link,
            'เปิดคำขอในระบบ'
        );

        $this->safeSend($this->officerEmails(), $subject, $body);
    }

    /**
     * @return list<string>
     */
    private function officerEmails(): array
    {
        $emails = User::query()
            ->where('role', UserRole::CctvAdmin)
            ->pluck('email')
            ->all();

        $backupIds = OfficerCover::query()
            ->whereDate('starts_on', '<=', today())
            ->whereDate('ends_on', '>=', today())
            ->pluck('backup_user_id');

        if ($backupIds->isNotEmpty()) {
            $emails = array_merge(
                $emails,
                User::query()->whereIn('id', $backupIds)->pluck('email')->all()
            );
        }

        return $emails;
    }

    /**
     * @return list<string>
     */
    private function emailsFor(UserRole $role): array
    {
        return User::query()
            ->where('role', $role)
            ->pluck('email')
            ->all();
    }

    private function link(ViewingRequest $request): string
    {
        return route('requests.show', $request, absolute: true);
    }

    private function summaryLines(ViewingRequest $request): string
    {
        $requester = $request->user?->name ?: 'ผู้ยื่นคำขอ';
        $building = trim((string) $request->building);
        $location = trim((string) $request->location);
        $place = trim($building.($location !== '' ? ' · '.$location : ''));

        $lines = [
            'ผู้ยื่น: '.$this->e($requester),
        ];
        if ($place !== '') {
            $lines[] = 'สถานที่: '.$this->e($place);
        }
        if (filled($request->purpose)) {
            $lines[] = 'วัตถุประสงค์: '.$this->e((string) $request->purpose);
        }

        return implode('<br>', $lines);
    }

    /**
     * @param  list<string>  $paragraphs
     */
    private function html(string $greeting, array $paragraphs, string $link, string $buttonLabel): string
    {
        $parts = array_map(
            static fn (string $p): string => '<p style="margin:0 0 12px;">'.$p.'</p>',
            $paragraphs
        );

        return '<html><body style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.5;color:#1f2937;">'
            .'<p style="margin:0 0 12px;"><strong>'.$this->e($greeting).'</strong></p>'
            .implode('', $parts)
            .'<p style="margin:20px 0;">'
            .'<a href="'.$this->e($link).'" style="background:#0f766e;color:#fff;padding:10px 18px;text-decoration:none;border-radius:6px;display:inline-block;">'
            .$this->e($buttonLabel)
            .'</a></p>'
            .'<p style="margin:16px 0 0;color:#6b7280;font-size:13px;">หรือเปิดลิงก์: '
            .'<a href="'.$this->e($link).'">'.$this->e($link).'</a></p>'
            .'<p style="margin:20px 0 0;color:#6b7280;font-size:13px;">ระบบขออนุญาตดูภาพวงจรปิด · คณะวิทยาศาสตร์ มข.</p>'
            .'</body></html>';
    }

    /**
     * @param  list<string>  $recipients
     */
    private function safeSend(array $recipients, string $subject, string $body): void
    {
        if ($recipients === []) {
            return;
        }

        try {
            $this->mail->sendMany($recipients, $subject, $body);
        } catch (Throwable) {
            // Logging happens inside KkuMail; never block the workflow.
        }
    }

    private function e(string $value): string
    {
        return e($value);
    }
}
