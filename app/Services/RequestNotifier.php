<?php

namespace App\Services;

use App\Enums\RequestStatus;
use App\Enums\UserRole;
use App\Models\OfficerCover;
use App\Models\User;
use App\Models\ViewingRequest;
use App\Support\ThaiDate;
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
        $subject = '[SCi-Safety] แจ้งคำขอใหม่เลขที่ '.$request->reference.' — รอตรวจสอบ';
        $body = $this->html(
            'เรียน เจ้าหน้าที่ผู้รับผิดชอบคำขอ',
            [
                'ขอแจ้งว่ามีผู้ยื่นคำขออนุญาตดูภาพจากระบบวงจรปิด (CCTV) เข้าสู่ระบบแล้ว',
                'เลขที่คำขอ <strong>'.$this->e($request->reference).'</strong>',
                $this->summaryBlock($request),
                'กรุณาตรวจสอบรายละเอียดและพิจารณาคำขอผ่านระบบ',
            ],
            $link,
            'ตรวจสอบและพิจารณาคำขอ'
        );

        $this->safeSend($this->officerEmails(), $subject, $body);
    }

    public function notifyDirectorReview(ViewingRequest $request): void
    {
        if ($request->status !== RequestStatus::PendingDirector) {
            return;
        }

        $request->loadMissing(['user', 'officerReviewer']);
        $officer = $this->officerLabel($request);
        $link = $this->link($request);
        $subject = '[SCi-Safety] ขอความอนุเคราะห์พิจารณาคำขอเลขที่ '.$request->reference;
        $paragraphs = [
            'เจ้าหน้าที่ผู้รับผิดชอบคำขอได้ตรวจสอบและผ่านเรื่องมายังท่านแล้ว',
            'ผู้ดำเนินการ: <strong>'.$this->e($officer).'</strong>',
            'เลขที่คำขอ <strong>'.$this->e($request->reference).'</strong>',
            $this->summaryBlock($request),
        ];
        if (filled($request->technical_note)) {
            $paragraphs[] = 'ข้อความจากเจ้าหน้าที่:<br><em>'.$this->e((string) $request->technical_note).'</em>';
        }
        $paragraphs[] = 'กรุณาพิจารณาคำขอผ่านระบบ';

        $body = $this->html(
            'เรียน ผู้อำนวยการกองบริหารงานคณะ',
            $paragraphs,
            $link,
            'พิจารณาคำขอผ่านระบบ'
        );

        $this->safeSend($this->emailsFor(UserRole::Director), $subject, $body);
    }

    public function notifyRequesterRejected(ViewingRequest $request): void
    {
        if ($request->status !== RequestStatus::Rejected) {
            return;
        }

        $request->loadMissing(['user', 'officerReviewer']);
        $to = strtolower(trim((string) ($request->user?->email ?? '')));
        if ($to === '') {
            return;
        }

        $officer = $this->officerLabel($request);
        $requesterName = $request->user?->name ?: 'ผู้ยื่นคำขอ';
        $link = $this->link($request);
        $subject = '[SCi-Safety] แจ้งผลการพิจารณาคำขอเลขที่ '.$request->reference;
        $paragraphs = [
            'คำขออนุญาตดูภาพวงจรปิดเลขที่ <strong>'.$this->e($request->reference).'</strong> ไม่ได้รับความเห็นชอบ',
            'เจ้าหน้าที่ผู้ตรวจสอบ: <strong>'.$this->e($officer).'</strong>',
            $this->summaryBlock($request),
        ];
        if (filled($request->technical_note)) {
            $paragraphs[] = 'เหตุผล / ข้อความจากเจ้าหน้าที่:<br><em>'.$this->e((string) $request->technical_note).'</em>';
        }
        $paragraphs[] = 'ท่านสามารถเข้าดูรายละเอียดในระบบได้จากลิงก์ด้านล่าง';

        $body = $this->html(
            'เรียน '.$requesterName,
            $paragraphs,
            $link,
            'เปิดคำขอในระบบ'
        );

        $this->safeSend([$to], $subject, $body);
    }

    public function notifyRequesterReferSecurity(ViewingRequest $request, string $note): void
    {
        if ($request->status !== RequestStatus::ReferSecurity) {
            return;
        }

        $request->loadMissing(['user', 'officerReviewer']);
        $to = strtolower(trim((string) ($request->user?->email ?? '')));
        if ($to === '') {
            return;
        }

        $officer = $this->officerLabel($request);
        $requesterName = $request->user?->name ?: 'ผู้ยื่นคำขอ';
        $link = $this->link($request);
        $subject = '[SCi-Safety] แจ้งให้ไปติดต่อสำนักงาน รปภ.มข. · คำขอเลขที่ '.$request->reference;
        $body = $this->html(
            'เรียน '.$requesterName,
            [
                'คำขออนุญาตดูภาพวงจรปิดเลขที่ <strong>'.$this->e($request->reference).'</strong> ได้รับการพิจารณาแล้วว่า<strong>ควรไปติดต่อสำนักงาน รปภ.มข.</strong> โดยตรง',
                'เจ้าหน้าที่ผู้ดำเนินการ: <strong>'.$this->e($officer).'</strong>',
                $this->summaryBlock($request),
                'ข้อความจากเจ้าหน้าที่ผู้รับผิดชอบคำขอ:<br><em>'.$this->e($note).'</em>',
                'คำขอนี้ไม่ได้ส่งต่อไปยังผู้บริหารของคณะ ท่านสามารถเข้าดูรายละเอียดในระบบได้จากลิงก์ด้านล่าง',
            ],
            $link,
            'เปิดคำขอในระบบ'
        );

        $this->safeSend([$to], $subject, $body);
    }

    public function notifyRequesterMoreInfo(ViewingRequest $request, string $note): void
    {
        if ($request->status !== RequestStatus::MoreInfo) {
            return;
        }

        $request->loadMissing(['user', 'officerReviewer']);
        $to = strtolower(trim((string) ($request->user?->email ?? '')));
        if ($to === '') {
            return;
        }

        $officer = $this->officerLabel($request);
        $requesterName = $request->user?->name ?: 'ผู้ยื่นคำขอ';
        $link = $this->link($request);
        $subject = '[SCi-Safety] ขอข้อมูลเพิ่มสำหรับคำขอเลขที่ '.$request->reference;
        $body = $this->html(
            'เรียน '.$requesterName,
            [
                'เจ้าหน้าที่ผู้รับผิดชอบคำขอขอข้อมูลเพิ่มเติมเพื่อประกอบการตรวจสอบ',
                'เลขที่คำขอ <strong>'.$this->e($request->reference).'</strong>',
                'เจ้าหน้าที่ผู้ขอข้อมูล: <strong>'.$this->e($officer).'</strong>',
                $this->summaryBlock($request),
                'ข้อความจากเจ้าหน้าที่:<br><em>'.$this->e($note).'</em>',
                'กรุณาเข้าสู่ระบบด้วยบัญชีที่ใช้ยื่นคำขอ แล้วพิมพ์ข้อมูลเพิ่มในหน้าคำขอนี้ จากนั้นกด <strong>ส่งข้อมูลเพิ่ม</strong>',
            ],
            $link,
            'แก้ไข / ส่งข้อมูลเพิ่มผ่านระบบ'
        );

        $this->safeSend([$to], $subject, $body);
    }

    public function notifyDeanReview(ViewingRequest $request): void
    {
        if ($request->status !== RequestStatus::PendingDean) {
            return;
        }

        $request->loadMissing(['user', 'directorReviewer', 'officerReviewer']);
        $director = $request->directorReviewer;
        $directorLabel = $director
            ? trim($director->name.(filled($director->email) ? ' ('.$director->email.')' : ''))
            : 'ผู้อำนวยการกองบริหารงานคณะ';
        $link = $this->link($request);
        $subject = '[SCi-Safety] ขอความอนุเคราะห์พิจารณาคำขอเลขที่ '.$request->reference;
        $paragraphs = [
            'ผู้อำนวยการกองบริหารงานคณะได้ส่งเรื่องมายังท่านเพื่อโปรดพิจารณา',
            'ผู้ส่งเรื่อง: <strong>'.$this->e($directorLabel).'</strong>',
            'เลขที่คำขอ <strong>'.$this->e($request->reference).'</strong>',
            $this->summaryBlock($request),
        ];
        if (filled($request->director_note)) {
            $paragraphs[] = 'ข้อความจากผู้อำนวยการกองบริหารงานคณะ:<br><em>'.$this->e((string) $request->director_note).'</em>';
        }
        $paragraphs[] = 'กรุณาพิจารณาคำขอผ่านระบบ';

        $body = $this->html(
            'เรียน รองคณบดีฝ่ายบริหาร',
            $paragraphs,
            $link,
            'พิจารณาคำขอผ่านระบบ'
        );

        $this->safeSend($this->emailsFor(UserRole::AssociateDean), $subject, $body);
    }

    /**
     * Notify only the officer who forwarded this request to the director.
     */
    public function notifyResponsibleOfficerDecision(ViewingRequest $request, string $decision): void
    {
        if (! in_array($decision, ['approve', 'reject'], true)) {
            return;
        }

        if ($decision === 'approve' && $request->status !== RequestStatus::Approved) {
            return;
        }
        if ($decision === 'reject' && $request->status !== RequestStatus::Rejected) {
            return;
        }

        $request->loadMissing(['user', 'officerReviewer', 'directorReviewer', 'deanReviewer']);
        $to = strtolower(trim((string) ($request->officerReviewer?->email ?? '')));
        if ($to === '') {
            return;
        }

        $officerName = $request->officerReviewer?->name ?: 'เจ้าหน้าที่ผู้รับผิดชอบคำขอ';
        $fromDean = $request->dean_reviewed_by_id !== null;
        $decider = $fromDean ? $request->deanReviewer : $request->directorReviewer;
        $roleLabel = $fromDean ? 'รองคณบดีฝ่ายบริหาร' : 'ผู้อำนวยการกองบริหารงานคณะ';
        $deciderLabel = $decider
            ? trim($roleLabel.' · '.$decider->name.(filled($decider->email) ? ' ('.$decider->email.')' : ''))
            : $roleLabel;
        $note = $fromDean
            ? (string) ($request->dean_note ?? '')
            : (string) ($request->director_note ?? '');
        $link = $this->link($request);

        if ($decision === 'approve') {
            $subject = '[SCi-Safety] แจ้งผลการอนุมัติคำขอเลขที่ '.$request->reference;
            $paragraphs = [
                'คำขอเลขที่ <strong>'.$this->e($request->reference).'</strong> ที่ท่านส่งให้พิจารณา ได้รับการอนุมัติแล้ว',
                'ผู้พิจารณา: <strong>'.$this->e($deciderLabel).'</strong>',
                $this->summaryBlock($request),
            ];
            if ($note !== '') {
                $paragraphs[] = 'ข้อความประกอบ:<br><em>'.$this->e($note).'</em>';
            }
            $paragraphs[] = 'กรุณาประสานงานกับผู้ยื่นคำขอเพื่อนัดหมายดูภาพตามขั้นตอนของระบบต่อไป';
            $button = 'เปิดคำขอในระบบ';
        } else {
            $subject = '[SCi-Safety] แจ้งผลการไม่อนุมัติคำขอเลขที่ '.$request->reference;
            $paragraphs = [
                'คำขอเลขที่ <strong>'.$this->e($request->reference).'</strong> ที่ท่านส่งให้พิจารณา ไม่ได้รับการอนุมัติ',
                'ผู้พิจารณา: <strong>'.$this->e($deciderLabel).'</strong>',
                $this->summaryBlock($request),
            ];
            if ($note !== '') {
                $paragraphs[] = 'เหตุผล:<br><em>'.$this->e($note).'</em>';
            }
            $paragraphs[] = 'ท่านสามารถเข้าดูรายละเอียดในระบบได้จากลิงก์ด้านล่าง';
            $button = 'เปิดคำขอในระบบ';
        }

        $body = $this->html(
            'เรียน คุณ'.$officerName,
            $paragraphs,
            $link,
            $button
        );

        $this->safeSend([$to], $subject, $body);
    }

    /** @deprecated Use notifyResponsibleOfficerDecision() */
    public function notifyOfficersApproved(ViewingRequest $request): void
    {
        $this->notifyResponsibleOfficerDecision($request, 'approve');
    }

    public function notifyRequesterAppointment(ViewingRequest $request): void
    {
        if ($request->status !== RequestStatus::Scheduled || $request->appointment_at === null) {
            return;
        }

        $request->loadMissing(['user', 'officerReviewer']);
        $to = strtolower(trim((string) ($request->user?->email ?? '')));
        if ($to === '') {
            return;
        }

        $requesterName = $request->user?->name ?: 'ผู้ยื่นคำขอ';
        $when = ThaiDate::datetime($request->appointment_at, true);
        $place = trim((string) $request->appointment_place) ?: '-';
        $participants = trim((string) $request->participants) ?: '-';
        $officer = $this->officerLabel($request);
        $link = $this->link($request);

        $details = '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;margin:4px 0 8px;">'
            .'<table style="width:100%;border-collapse:collapse;font-size:14px;">'
            .'<tr><td style="padding:4px 8px 4px 0;color:#64748b;vertical-align:top;white-space:nowrap;">วันเวลา</td>'
            .'<td style="padding:4px 0;color:#0f172a;"><strong>'.$this->e($when).'</strong></td></tr>'
            .'<tr><td style="padding:4px 8px 4px 0;color:#64748b;vertical-align:top;white-space:nowrap;">สถานที่</td>'
            .'<td style="padding:4px 0;color:#0f172a;">'.$this->e($place).'</td></tr>'
            .'<tr><td style="padding:4px 8px 4px 0;color:#64748b;vertical-align:top;white-space:nowrap;">ผู้ร่วม</td>'
            .'<td style="padding:4px 0;color:#0f172a;">'.$this->e($participants).'</td></tr>'
            .'<tr><td style="padding:4px 8px 4px 0;color:#64748b;vertical-align:top;white-space:nowrap;">เจ้าหน้าที่</td>'
            .'<td style="padding:4px 0;color:#0f172a;">'.$this->e($officer).'</td></tr>'
            .'</table></div>';

        $body = $this->html(
            'เรียน '.$requesterName,
            [
                'เจ้าหน้าที่ได้กำหนดนัดหมายดูภาพวงจรปิดสำหรับคำขอเลขที่ <strong>'.$this->e($request->reference).'</strong> แล้ว',
                $details,
                'กรุณาเข้าสู่ระบบเพื่อยืนยันว่ามาตามนัดได้ และอ่านรายละเอียดเพิ่มเติม',
                'การดูภาพต้องทำต่อหน้าเจ้าหน้าที่ และห้ามคัดลอก ถ่ายภาพหน้าจอ หรือส่งมอบไฟล์ภาพ',
            ],
            $link,
            'เปิดคำขอและยืนยันนัดหมาย'
        );

        $this->safeSend(
            [$to],
            '[SCi-Safety] แจ้งนัดหมายดูภาพ · '.$request->reference,
            $body
        );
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

    private function officerLabel(ViewingRequest $request): string
    {
        $officer = $request->officerReviewer;
        if ($officer === null) {
            return 'เจ้าหน้าที่ผู้รับผิดชอบคำขอ';
        }

        $label = trim($officer->name);
        if (filled($officer->email)) {
            $label .= ' ('.$officer->email.')';
        }

        return $label !== '' ? $label : 'เจ้าหน้าที่ผู้รับผิดชอบคำขอ';
    }

    private function summaryBlock(ViewingRequest $request): string
    {
        $requester = $request->user?->name ?: 'ผู้ยื่นคำขอ';
        $building = trim((string) $request->building);
        $location = trim((string) $request->location);
        $place = trim($building.($location !== '' ? ' · '.$location : ''));

        $rows = [
            ['ผู้ยื่นคำขอ', $requester],
        ];
        if ($place !== '') {
            $rows[] = ['สถานที่', $place];
        }
        if (filled($request->purpose)) {
            $rows[] = ['วัตถุประสงค์', (string) $request->purpose];
        }
        if ($request->technical_result) {
            $rows[] = ['ผลตรวจกล้อง', $request->technical_result->label()];
        }

        $html = '<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px 14px;margin:4px 0 8px;">'
            .'<table style="width:100%;border-collapse:collapse;font-size:14px;">';
        foreach ($rows as [$label, $value]) {
            $html .= '<tr>'
                .'<td style="padding:4px 8px 4px 0;color:#64748b;vertical-align:top;white-space:nowrap;">'.$this->e($label).'</td>'
                .'<td style="padding:4px 0;color:#0f172a;">'.$this->e($value).'</td>'
                .'</tr>';
        }

        return $html.'</table></div>';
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

        $testNote = '';
        if ($this->redirectTo() !== null) {
            $testNote = '<p style="margin:0 0 14px;padding:8px 10px;background:#fff7ed;border:1px solid #fed7aa;border-radius:6px;color:#9a3412;font-size:13px;">'
                .'อีเมลทดสอบระบบ · เนื้อหาจัดทำสำหรับผู้รับตามสถานะด้านบน'
                .'</p>';
        }

        return '<html><body style="font-family:Tahoma,Arial,sans-serif;font-size:15px;line-height:1.6;color:#1f2937;">'
            .$testNote
            .'<p style="margin:0 0 12px;"><strong>'.$this->e($greeting).'</strong></p>'
            .implode('', $parts)
            .'<p style="margin:20px 0;">'
            .'<a href="'.$this->e($link).'" style="background:#0f766e;color:#fff;padding:11px 20px;text-decoration:none;border-radius:6px;display:inline-block;font-weight:600;">'
            .$this->e($buttonLabel)
            .'</a></p>'
            .'<p style="margin:16px 0 0;color:#6b7280;font-size:13px;">หากปุ่มด้านบนใช้งานไม่ได้ กรุณาเปิดลิงก์นี้:<br>'
            .'<a href="'.$this->e($link).'">'.$this->e($link).'</a></p>'
            .'<p style="margin:24px 0 0;color:#6b7280;font-size:13px;">ขอแสดงความนับถือ<br>ระบบขออนุญาตดูภาพวงจรปิด (SCi-Safety)<br>คณะวิทยาศาสตร์ มหาวิทยาลัยขอนแก่น</p>'
            .'</body></html>';
    }

    /**
     * @param  list<string>  $recipients
     */
    private function safeSend(array $recipients, string $subject, string $body): void
    {
        $redirect = $this->redirectTo();
        if ($redirect !== null) {
            $recipients = [$redirect];
        } elseif ($recipients === []) {
            return;
        }

        try {
            $this->mail->sendMany($recipients, $subject, $body);
        } catch (Throwable) {
            // Logging happens inside KkuMail; never block the workflow.
        }
    }

    private function redirectTo(): ?string
    {
        $email = strtolower(trim((string) config('sci.kku_mail.redirect_to', '')));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }

        return $email;
    }

    private function e(string $value): string
    {
        return e($value);
    }
}
