<?php

namespace App\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SciApiHub
{
    /**
     * @return Collection<int, array{userid: int|string, email: string, name: string, department: string, position: string, raw: array<string, mixed>}>
     */
    public function users(bool $fresh = false): Collection
    {
        $ttl = (int) config('sci.apihub.cache_seconds', 300);
        $key = 'sci.apihub.users';

        if ($fresh) {
            Cache::forget($key);
        }

        /** @var list<array<string, mixed>> $rows */
        $rows = Cache::remember($key, $ttl, function (): array {
            return $this->fetchUsers();
        });

        return collect($rows)
            ->map(fn (array $row) => $this->normalize($row))
            ->filter(fn (array $row) => $row['email'] !== '')
            ->values();
    }

    /**
     * @return array{userid: int|string, email: string, name: string, department: string, position: string, raw: array<string, mixed>}|null
     */
    public function findByEmail(string $email): ?array
    {
        $email = strtolower(trim($email));

        return $this->users()
            ->first(fn (array $row) => $row['email'] === $email);
    }

    /**
     * @return array{userid: int|string, email: string, name: string, department: string, position: string, raw: array<string, mixed>}|null
     */
    public function findById(int|string $id): ?array
    {
        $base = rtrim((string) config('sci.apihub.url'), '/');
        $token = (string) config('sci.apihub.token');

        if ($base === '' || $token === '') {
            throw new RuntimeException('ยังไม่ได้ตั้งค่า SCIKKU ApiHub');
        }

        try {
            $response = Http::withToken($token)
                ->acceptJson()
                ->timeout(20)
                ->get($base.'/users/'.$id)
                ->throw();
        } catch (RequestException) {
            return $this->users()->first(fn (array $row) => (string) $row['userid'] === (string) $id);
        }

        $payload = $response->json();
        if (! is_array($payload) || $payload === []) {
            return null;
        }

        $normalized = $this->normalize($payload);

        return $normalized['email'] !== '' ? $normalized : null;
    }

    /**
     * @return Collection<int, array{userid: int|string, email: string, name: string, department: string, position: string, raw: array<string, mixed>}>
     */
    public function search(string $query): Collection
    {
        $q = mb_strtolower(trim($query));
        if ($q === '') {
            return collect();
        }

        return $this->users()
            ->filter(function (array $row) use ($q): bool {
                $haystack = mb_strtolower(implode(' ', [
                    $row['email'],
                    $row['name'],
                    $row['department'],
                    $row['position'],
                    (string) $row['userid'],
                    (string) ($row['raw']['fname'] ?? ''),
                    (string) ($row['raw']['lname'] ?? ''),
                    (string) ($row['raw']['username'] ?? ''),
                ]));

                return str_contains($haystack, $q);
            })
            ->take(20)
            ->values();
    }

    public function configured(): bool
    {
        return filled(config('sci.apihub.url')) && filled(config('sci.apihub.token'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fetchUsers(): array
    {
        $base = rtrim((string) config('sci.apihub.url'), '/');
        $token = (string) config('sci.apihub.token');

        if ($base === '' || $token === '') {
            throw new RuntimeException('ยังไม่ได้ตั้งค่า SCIKKU ApiHub');
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout(30)
            ->get($base.'/users')
            ->throw();

        $payload = $response->json();
        if (! is_array($payload)) {
            throw new RuntimeException('ApiHub ตอบกลับไม่ถูกต้อง');
        }

        if (array_is_list($payload)) {
            return $payload;
        }

        foreach (['data', 'users', 'result'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key]) && array_is_list($payload[$key])) {
                return $payload[$key];
            }
        }

        throw new RuntimeException('ไม่พบรายการผู้ใช้จาก ApiHub');
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{userid: int|string, email: string, name: string, department: string, position: string, raw: array<string, mixed>}
     */
    private function normalize(array $row): array
    {
        $email = strtolower(trim((string) ($row['email'] ?? '')));
        $name = trim((string) ($row['title_fullname'] ?? ''));
        if ($name === '') {
            $name = trim(trim((string) ($row['fname'] ?? '')).' '.trim((string) ($row['lname'] ?? '')));
        }
        if ($name === '') {
            $name = $email !== '' ? $email : 'ไม่ระบุชื่อ';
        }

        return [
            'userid' => $row['userid'] ?? $row['id'] ?? '',
            'email' => $email,
            'name' => $name,
            'department' => trim((string) ($row['department_name'] ?? '')),
            'position' => trim((string) ($row['position'] ?? $row['posit_name'] ?? '')),
            'raw' => $row,
        ];
    }
}
