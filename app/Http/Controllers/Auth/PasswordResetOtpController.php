<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Magang;
use App\Models\User;
use App\Services\MagangCredentialMailer;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PasswordResetOtpController extends Controller
{
    private const OTP_EXPIRES_MINUTES = 15;

    /**
     * Step 1: Request a 6-digit password reset OTP via email (Brevo/Resend).
     */
    public function sendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|string|email|max:255',
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
        ]);

        $email = strtolower(trim($validated['email']));
        $user = User::where('email', $email)->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Email tersebut tidak terdaftar di sistem APTIKA Tools.',
            ], 404);
        }

        if (isset($user->is_active) && (int) $user->is_active === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda sedang nonaktif. Hubungi Administrator Bidang APTIKA.',
            ], 403);
        }

        if ($user->role === 'magang') {
            $hasMagangRecord = Magang::where('user_id', $user->id)
                ->orWhere('email', $user->email)
                ->exists();
            if (!$hasMagangRecord) {
                return response()->json([
                    'success' => false,
                    'message' => 'Data pendaftaran magang untuk akun ini sudah tidak aktif atau telah dihapus.',
                ], 403);
            }
        }

        $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => Hash::make($otp),
                'created_at' => now(),
            ]
        );

        $html = view('emails.password-reset-otp', [
            'nama' => $user->name ?: 'Pengguna APTIKA Tools',
            'email' => $email,
            'otp' => $otp,
            'expiresMinutes' => self::OTP_EXPIRES_MINUTES,
        ])->render();

        $mailResult = (new MagangCredentialMailer())->sendHtmlEmail(
            $email,
            $user->name ?: $email,
            'Kode Reset Kata Sandi - APTIKA Tools Diskominfo Jabar',
            $html
        );

        if (!$mailResult['sent']) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengirim email kode verifikasi. Silakan coba beberapa saat lagi atau hubungi Administrator.',
                'error' => $mailResult['error'],
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode verifikasi 6 digit telah dikirim ke email Anda. Berlaku selama ' . self::OTP_EXPIRES_MINUTES . ' menit.',
        ]);
    }

    /**
     * Step 2: Verify that the 6-digit OTP matches and has not expired before showing the new password form.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|string|email|max:255',
            'otp' => 'required|string|size:6',
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'otp.required' => 'Kode verifikasi 6 digit wajib diisi.',
            'otp.size' => 'Kode verifikasi harus terdiri dari 6 digit.',
        ]);

        $email = strtolower(trim($validated['email']));
        $otp = trim($validated['otp']);

        $record = DB::table('password_reset_tokens')
            ->where('email', $email)
            ->first();

        if (!$record) {
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi tidak ditemukan atau sudah digunakan. Silakan minta kode baru.',
            ], 422);
        }

        $createdAt = Carbon::parse($record->created_at);
        if ($createdAt->addMinutes(self::OTP_EXPIRES_MINUTES)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi sudah kedaluwarsa. Silakan minta kode baru.',
            ], 422);
        }

        if (!Hash::check($otp, $record->token)) {
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi salah. Periksa kembali kode 6 digit di email Anda.',
            ], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode verifikasi valid. Silakan buat kata sandi baru Anda.',
        ]);
    }

    /**
     * Step 3: Verify the 6-digit OTP and set a new password.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => 'required|string|email|max:255',
            'otp' => 'required|string|size:6',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'otp.required' => 'Kode verifikasi 6 digit wajib diisi.',
            'otp.size' => 'Kode verifikasi harus terdiri dari 6 digit.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $email = strtolower(trim($validated['email']));
        $otp = trim($validated['otp']);

        $record = DB::table('password_reset_tokens')
            ->where('email', $email)
            ->first();

        if (!$record) {
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi tidak ditemukan atau sudah digunakan. Silakan minta kode baru.',
            ], 422);
        }

        $createdAt = Carbon::parse($record->created_at);
        if ($createdAt->addMinutes(self::OTP_EXPIRES_MINUTES)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi sudah kedaluwarsa. Silakan minta kode baru.',
            ], 422);
        }

        if (!Hash::check($otp, $record->token)) {
            return response()->json([
                'success' => false,
                'message' => 'Kode verifikasi salah. Periksa kembali kode 6 digit di email Anda.',
            ], 422);
        }

        $user = User::where('email', $email)->first();
        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Akun tidak ditemukan.',
            ], 404);
        }

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        // Cabut token sesi lama agar login ulang dengan kata sandi baru
        $user->tokens()->delete();
        DB::table('password_reset_tokens')->where('email', $email)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Kata sandi berhasil diperbarui. Silakan masuk menggunakan kata sandi baru Anda.',
        ]);
    }
}
