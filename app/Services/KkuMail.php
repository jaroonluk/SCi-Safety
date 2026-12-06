<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class KkuMail
{
    public function configured(): bool
    {
        return config('sci.kku_mail.client_id') !== ''
            && config('sci.kku_mail.secret_key') !== '';
    }

    public function send(string $to, string $subject, string $htmlMessage): bool
    {
        $to = strtolower(trim($to));
        if ($to === '' || ! filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (! $this->configured()) {
            Log::warning('KkuMail skipped: missing client credentials', ['to' => $to, 'subject' => $subject]);

            return false;
        }

        try {
            $response = Http::asForm()
                ->withToken($this->token())
                ->timeout(20)
                ->post((string) config('sci.kku_mail.send_url'), [
                    'from' => (string) config('sci.kku_mail.from'),
                    'fromName' => (string) config('sci.kku_mail.from_name'),
                    'to' => $to,
                    'subject' => $subject,
                    'message' => $htmlMessage,
                ])
                ->throw();

            Log::info('KkuMail sent', [
                'to' => $to,
                'subject' => $subject,
                'status' => $response->status(),
            ]);

            return true;
        } catch (Throwable $e) {
            Log::error('KkuMail failed', [
                'to' => $to,
                'subject' => $subject,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * @param  list<string>  $recipients
     */
    public function sendMany(array $recipients, string $subject, string $htmlMessage): int
    {
        $sent = 0;
        foreach (array_unique(array_filter(array_map(
            static fn (string $email): string => strtolower(trim($email)),
            $recipients
        ))) as $to) {
            if ($this->send($to, $subject, $htmlMessage)) {
                $sent++;
            }
        }

        return $sent;
    }

    private function token(): string
    {
        $ttl = max(60, (int) config('sci.kku_mail.token_cache_seconds', 3000));

        return Cache::remember('sci.kku_mail.token', $ttl, function (): string {
            try {
                $response = Http::asForm()
                    ->timeout(15)
                    ->post((string) config('sci.kku_mail.token_url'), [
                        'client_id' => (string) config('sci.kku_mail.client_id'),
                        'secret_key' => (string) config('sci.kku_mail.secret_key'),
                    ])
                    ->throw();
            } catch (RequestException $e) {
                throw new RuntimeException('ขอ token ส่งอีเมล KKU ไม่สำเร็จ: '.$e->getMessage(), 0, $e);
            }

            $token = (string) ($response->json('token') ?? '');
            if ($token === '') {
                throw new RuntimeException('ตอบกลับ token ส่งอีเมล KKU ไม่ถูกต้อง');
            }

            return $token;
        });
    }
}
