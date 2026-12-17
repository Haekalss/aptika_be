<?php

namespace App\Services;

use App\Models\Magang;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class MagangCredentialMailer
{
    /**
     * Generate a readable, secure temporary password (10 chars, mixed case + digits,
     * excluding visually ambiguous characters like 0/O/1/l/I).
     */
    public static function generateTemporaryPassword(int $length = 10): string
    {
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $lower = 'abcdefghjkmnpqrstuvwxyz';
        $digits = '23456789';
        $all = $upper . $lower . $digits;

        $chars = [
            $upper[random_int(0, strlen($upper) - 1)],
            $upper[random_int(0, strlen($upper) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $lower[random_int(0, strlen($lower) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
            $digits[random_int(0, strlen($digits) - 1)],
        ];

        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        // Fisher-Yates shuffle using CSPRNG
        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }

    /**
     * Send portal login credentials to the intern's registered email via Brevo HTTP API
     * or Resend HTTP API (falls back to Laravel Mail when neither API key is configured).
     *
     * @return array{sent: bool, provider: string, error: ?string}
     */
    public function sendCredentials(Magang $magang, string $email, string $plainPassword): array
    {
        $bidangName = $magang->bidang?->name ?? 'Diskominfo Provinsi Jawa Barat';
        $portalUrl = rtrim((string) config('services.resend.frontend_url', 'https://aptika-fe.vercel.app'), '/');
        $startStr = $magang->tgl_mulai_magang ? $magang->tgl_mulai_magang->format('d/m/Y') : '-';
        $endStr = $magang->tgl_selesai_magang ? $magang->tgl_selesai_magang->format('d/m/Y') : '-';

        $subject = 'Akun Portal Peserta Magang - APTIKA Tools Diskominfo Jabar';
        $html = view('emails.magang-credentials', [
            'nama' => $magang->nama,
            'email' => $email,
            'password' => $plainPassword,
            'namaKampus' => $magang->nama_kampus,
            'bidangName' => $bidangName,
            'periode' => "{$startStr} s.d. {$endStr}",
            'portalUrl' => $portalUrl,
        ])->render();

        return $this->sendHtmlEmail($email, $magang->nama, $subject, $html);
    }

    /**
     * Send any transactional HTML email via Brevo HTTP API, Resend HTTP API, or Laravel Mail fallback.
     *
     * @return array{sent: bool, provider: string, error: ?string}
     */
    public function sendHtmlEmail(string $email, string $toName, string $subject, string $html): array
    {
        $brevoKey = trim((string) config('services.brevo.key', ''));
        if ($brevoKey !== '') {
            return $this->sendViaBrevo($brevoKey, $email, $toName, $subject, $html);
        }

        $resendKey = trim((string) config('services.resend.key', ''));
        if ($resendKey !== '') {
            return $this->sendViaResend($resendKey, $email, $subject, $html);
        }

        return $this->sendViaLaravelMailer($email, $subject, $html);
    }

    /**
     * @return array{sent: bool, provider: string, error: ?string}
     */
    private function sendViaBrevo(
        string $apiKey,
        string $to,
        string $toName,
        string $subject,
        string $html
    ): array {
        $fromAddress = trim((string) config('services.brevo.from_address', ''));
        $fromName = trim((string) config('services.brevo.from_name', 'APTIKA Tools Diskominfo Jabar'));

        if ($fromAddress === '' || $fromAddress === 'hello@example.com') {
            return [
                'sent' => false,
                'provider' => 'brevo',
                'error' => 'BREVO_FROM_ADDRESS belum diisi dengan email pengirim terverifikasi di Brevo.',
            ];
        }

        try {
            $response = Http::withHeaders([
                'api-key' => $apiKey,
                'accept' => 'application/json',
                'content-type' => 'application/json',
            ])
                ->timeout(15)
                ->post('https://api.brevo.com/v3/smtp/email', [
                    'sender' => [
                        'name' => $fromName !== '' ? $fromName : 'APTIKA Tools Diskominfo Jabar',
                        'email' => $fromAddress,
                    ],
                    'to' => [
                        [
                            'email' => $to,
                            'name' => $toName !== '' ? $toName : $to,
                        ],
                    ],
                    'subject' => $subject,
                    'htmlContent' => $html,
                ]);

            if ($response->successful()) {
                return [
                    'sent' => true,
                    'provider' => 'brevo',
                    'error' => null,
                ];
            }

            $apiError = $response->json('message') ?? $response->body();
            Log::error('Brevo API gagal mengirim kredensial magang', [
                'to' => $to,
                'status' => $response->status(),
                'error' => $apiError,
            ]);

            return [
                'sent' => false,
                'provider' => 'brevo',
                'error' => is_string($apiError) ? $apiError : 'Brevo API menolak pengiriman email.',
            ];
        } catch (\Throwable $e) {
            Log::error('Exception saat menghubungi Brevo API', [
                'to' => $to,
                'error' => $e->getMessage(),
            ]);

            return [
                'sent' => false,
                'provider' => 'brevo',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{sent: bool, provider: string, error: ?string}
     */
    private function sendViaResend(string $apiKey, string $to, string $subject, string $html): array
    {
        $fromAddress = trim((string) config('services.resend.from_address', 'onboarding@resend.dev'));
        $fromName = trim((string) config('services.resend.from_name', 'APTIKA Tools Diskominfo Jabar'));
        $fromHeader = $fromName !== '' ? "{$fromName} <{$fromAddress}>" : $fromAddress;

        try {
            $response = Http::withToken($apiKey)
                ->timeout(15)
                ->acceptJson()
                ->post('https://api.resend.com/emails', [
                    'from' => $fromHeader,
                    'to' => [$to],
                    'subject' => $subject,
                    'html' => $html,
                ]);

            if ($response->successful()) {
                return [
                    'sent' => true,
                    'provider' => 'resend',
                    'error' => null,
                ];
            }

            $apiError = $response->json('message') ?? $response->body();
            Log::error('Resend API gagal mengirim kredensial magang', [
                'to' => $to,
                'status' => $response->status(),
                'error' => $apiError,
            ]);

            return [
                'sent' => false,
                'provider' => 'resend',
                'error' => is_string($apiError) ? $apiError : 'Resend API menolak pengiriman email.',
            ];
        } catch (\Throwable $e) {
            Log::error('Exception saat menghubungi Resend API', [
                'to' => $to,
                'error' => $e->getMessage(),
            ]);

            return [
                'sent' => false,
                'provider' => 'resend',
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * @return array{sent: bool, provider: string, error: ?string}
     */
    private function sendViaLaravelMailer(string $to, string $subject, string $html): array
    {
        $driver = (string) config('mail.default', 'log');
        try {
            Mail::html($html, function ($message) use ($to, $subject) {
                $message->to($to)->subject($subject);
            });

            return [
                'sent' => $driver !== 'log' && $driver !== 'array',
                'provider' => $driver,
                'error' => $driver === 'log'
                    ? 'BREVO_API_KEY / RESEND_API_KEY belum dikonfigurasi; email dicatat pada log server.'
                    : null,
            ];
        } catch (\Throwable $e) {
            Log::error('Laravel Mail gagal mengirim kredensial magang', [
                'to' => $to,
                'driver' => $driver,
                'error' => $e->getMessage(),
            ]);

            return [
                'sent' => false,
                'provider' => $driver,
                'error' => $e->getMessage(),
            ];
        }
    }
}
