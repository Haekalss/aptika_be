<?php

namespace App\Http\Controllers;

use App\Models\Magang;
use App\Models\User;
use App\Services\MagangCredentialMailer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class MagangController extends Controller
{
    private function getCvUrl($cvPath)
    {
        if (!$cvPath) return null;
        if (str_starts_with($cvPath, 'http://') || str_starts_with($cvPath, 'https://')) {
            return $cvPath;
        }
        $cleanPath = ltrim($cvPath, '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, 8);
        }
        return url('api/storage/' . $cleanPath);
    }

    private function formatMagangItem(Magang $item): array
    {
        return [
            'id' => $item->id,
            'user_id' => $item->user_id,
            'nama' => $item->nama,
            'email' => $item->email ?? $item->user?->email,
            'nama_kampus' => $item->nama_kampus,
            'tgl_mulai' => $item->tgl_mulai_magang,
            'tgl_selesai' => $item->tgl_selesai_magang,
            'status_magang' => $item->status_magang,
            'sertifikat' => $item->sertifikat,
            'cv_magang' => $this->getCvUrl($item->cv_magang),
            'nda_file' => $this->getCvUrl($item->nda_file),
            'dpmpt_file' => $this->getCvUrl($item->dpmpt_file),
            'penilaian_kampus_file' => $this->getCvUrl($item->penilaian_kampus_file),
            'penilaian_hasil_file' => $this->getCvUrl($item->penilaian_hasil_file),
            'nilai_akhir' => $item->nilai_akhir !== null ? (float) $item->nilai_akhir : null,
            'catatan_penilaian' => $item->catatan_penilaian,
            'dinilai_oleh' => $item->dinilai_oleh,
            'dinilai_at' => $item->dinilai_at,
            'keterangan' => $item->keterangan,
            'bidang_id' => $item->bidang_id,
            'created_at' => $item->created_at,
            'bidang' => $item->bidang ? [
                'id' => $item->bidang->id,
                'code' => $item->bidang->code,
                'name' => $item->bidang->name,
            ] : null,
        ];
    }

    /**
     * SERVE FILE VIA API ROUTE (Bypasses webserver static file 404 blocks)
     */
    public function serveFile($path)
    {
        $cleanPath = ltrim(urldecode($path), '/');
        if (str_starts_with($cleanPath, 'storage/')) {
            $cleanPath = substr($cleanPath, 8);
        }

        $fullPath = storage_path('app/public/' . $cleanPath);

        if (!file_exists($fullPath)) {
            $altPath = storage_path('app/' . $cleanPath);
            if (file_exists($altPath)) {
                $fullPath = $altPath;
            } else {
                return response()->json([
                    'success' => false,
                    'message' => 'File tidak ditemukan di server disk.'
                ], 404);
            }
        }

        return response()->file($fullPath);
    }

    public function index()
    {
        $data = Magang::with(['bidang', 'user'])
            ->latest()
            ->get()
            ->map(fn (Magang $item) => $this->formatMagangItem($item));

        return response()->json([
            'success' => true,
            'data' => $data,
        ]);
    }

    /**
     * STORE
     * - Public registration (guest): automatically creates User (role = 'magang') linked via user_id.
     * - Staff/Admin manual entry: creates Magang directly (and linked User if email/password supplied).
     */
    public function store(Request $request)
    {
        $actor = $request->user('sanctum');

        if ($actor && !$request->filled('bidang_id') && $actor->bidang_id) {
            $request->merge(['bidang_id' => $actor->bidang_id]);
        }

        $requireAccount = !$actor;
        $wantsAccount = $requireAccount || $request->filled('email') || $request->filled('password');

        $rules = [
            'nama' => 'required|string|max:255',
            'nama_kampus' => 'required|string|max:255',
            'bidang_id' => $actor ? 'nullable|exists:bidangs,id' : 'required|exists:bidangs,id',

            'tgl_mulai_magang' => 'required|date',
            'tgl_selesai_magang' => 'required|date',

            'cv_magang' => 'required|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120',
            'nda_file' => 'nullable|file|mimes:pdf|max:10240',
            'dpmpt_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',

            'sertifikat' => 'nullable|in:Sudah menerima,Belum menerima',
            'keterangan' => 'nullable|string',
        ];

        if ($wantsAccount) {
            // Bersihkan akun yatim (orphan) ber-role 'magang' yang data magangnya sudah terhapus agar email bisa dipakai daftar ulang
            if ($request->filled('email')) {
                $normalizedEmail = strtolower(trim((string) $request->input('email')));
                $existingOrphan = User::where('email', $normalizedEmail)
                    ->where('role', 'magang')
                    ->first();

                if ($existingOrphan) {
                    $stillHasMagang = Magang::where('user_id', $existingOrphan->id)
                        ->orWhere('email', $existingOrphan->email)
                        ->exists();
                    if (!$stillHasMagang) {
                        $existingOrphan->tokens()->delete();
                        $existingOrphan->delete();
                    }
                }
            }

            $rules['email'] = 'required|string|email|max:255|unique:users,email';
            $rules['password'] = 'nullable|string|min:8';
        }

        $validated = $request->validate($rules, [
            'email.unique' => 'Email sudah terdaftar. Silakan masuk menggunakan akun yang sudah ada atau gunakan email lain.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        if (empty($validated['bidang_id']) && $actor && $actor->bidang_id) {
            $validated['bidang_id'] = $actor->bidang_id;
        }

        $cvPath = null;
        $ndaPath = null;
        $dpmptPath = null;

        if ($request->hasFile('cv_magang')) {
            $cvPath = $request->file('cv_magang')->store('cv-magang', 'public');
            $validated['cv_magang'] = $cvPath;
        }

        if ($request->hasFile('nda_file')) {
            $ndaPath = $request->file('nda_file')->store('nda-file', 'public');
            $validated['nda_file'] = $ndaPath;
        }

        if ($request->hasFile('dpmpt_file')) {
            $dpmptPath = $request->file('dpmpt_file')->store('dpmpt-file', 'public');
            $validated['dpmpt_file'] = $dpmptPath;
        }

        $validated['sertifikat'] = $validated['sertifikat'] ?? 'Belum menerima';

        $plainPassword = null;
        if ($wantsAccount) {
            $plainPassword = !empty($validated['password'])
                ? (string) $validated['password']
                : MagangCredentialMailer::generateTemporaryPassword(10);
        }

        try {
            [$magang, $createdUser] = DB::transaction(function () use ($validated, $wantsAccount, $plainPassword) {
                $user = null;

                if ($wantsAccount) {
                    $user = User::create([
                        'name' => $validated['nama'],
                        'email' => strtolower(trim($validated['email'])),
                        'password' => Hash::make($plainPassword),
                        'role' => 'magang',
                        'bidang_id' => $validated['bidang_id'],
                        'position' => 'Peserta Magang',
                        'is_active' => 1,
                    ]);
                }

                $magangData = [
                    'user_id' => $user?->id,
                    'nama' => $validated['nama'],
                    'email' => $user ? $user->email : ($validated['email'] ?? null),
                    'nama_kampus' => $validated['nama_kampus'],
                    'bidang_id' => $validated['bidang_id'],
                    'tgl_mulai_magang' => $validated['tgl_mulai_magang'],
                    'tgl_selesai_magang' => $validated['tgl_selesai_magang'],
                    'cv_magang' => $validated['cv_magang'],
                    'nda_file' => $validated['nda_file'] ?? null,
                    'dpmpt_file' => $validated['dpmpt_file'] ?? null,
                    'sertifikat' => $validated['sertifikat'],
                    'keterangan' => $validated['keterangan'] ?? null,
                ];

                $record = Magang::create($magangData);
                $record->load(['bidang', 'user']);

                return [$record, $user];
            });
        } catch (\Throwable $e) {
            if ($cvPath && Storage::disk('public')->exists($cvPath)) {
                Storage::disk('public')->delete($cvPath);
            }
            if ($ndaPath && Storage::disk('public')->exists($ndaPath)) {
                Storage::disk('public')->delete($ndaPath);
            }
            if ($dpmptPath && Storage::disk('public')->exists($dpmptPath)) {
                Storage::disk('public')->delete($dpmptPath);
            }
            throw $e;
        }

        $mailResult = null;
        if ($createdUser && $plainPassword !== null) {
            $mailResult = (new MagangCredentialMailer())->sendCredentials(
                $magang,
                $createdUser->email,
                $plainPassword
            );
        }

        $emailSent = $mailResult ? (bool) $mailResult['sent'] : false;
        $message = $createdUser
            ? ($emailSent
                ? 'Pendaftaran berhasil. Kata sandi login Portal Magang telah dikirim ke email Anda.'
                : 'Pendaftaran berhasil dan akun dibuat, namun pengiriman email kredensial belum berhasil. Hubungi Administrator APTIKA bila email tidak masuk.')
            : 'Data pendaftaran magang berhasil dikirim.';

        return response()->json([
            'success' => true,
            'message' => $message,
            'email_sent' => $emailSent,
            'email_warning' => $mailResult && !$emailSent ? $mailResult['error'] : null,
            'data' => $this->formatMagangItem($magang),
            'account' => $createdUser ? [
                'id' => $createdUser->id,
                'name' => $createdUser->name,
                'email' => $createdUser->email,
                'role' => $createdUser->role,
            ] : null,
        ], 201);
    }

    /**
     * PORTAL ANAK MAGANG: Ambil profil & data magang milik akun yang sedang login.
     */
    public function myProfile(Request $request)
    {
        $user = $request->user();

        $magang = Magang::with(['bidang', 'user'])
            ->where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->latest()
            ->first();

        if (!$magang) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran magang untuk akun ini tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data' => $this->formatMagangItem($magang),
        ]);
    }

    /**
     * PORTAL ANAK MAGANG: Upload PDF NDA bertanda tangan milik akun yang sedang login.
     */
    public function uploadMyNda(Request $request)
    {
        $user = $request->user();

        $magang = Magang::where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->latest()
            ->first();

        if (!$magang) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran magang untuk akun ini tidak ditemukan.',
            ], 404);
        }

        $request->validate([
            'nda_file' => 'required|file|mimes:pdf|max:10240',
        ]);

        if ($magang->nda_file && Storage::disk('public')->exists($magang->nda_file)) {
            Storage::disk('public')->delete($magang->nda_file);
        }

        $path = $request->file('nda_file')->store('nda-file', 'public');
        $magang->update(['nda_file' => $path]);
        $magang->load(['bidang', 'user']);

        return response()->json([
            'success' => true,
            'message' => 'Dokumen NDA bertanda tangan berhasil diunggah.',
            'data' => $this->formatMagangItem($magang),
        ]);
    }

    /**
     * PORTAL ANAK MAGANG: Upload file DPMPT (PDF/JPG/PNG, maks 10MB) milik akun yang sedang login.
     */
    public function uploadMyDpmpt(Request $request)
    {
        $user = $request->user();

        $magang = Magang::where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->latest()
            ->first();

        if (!$magang) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran magang untuk akun ini tidak ditemukan.',
            ], 404);
        }

        $request->validate([
            'dpmpt_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'dpmpt_file.mimes' => 'File DPMPT harus berformat PDF, JPG, atau PNG.',
            'dpmpt_file.max' => 'Ukuran file DPMPT tidak boleh melebihi 10MB.',
        ]);

        if ($magang->dpmpt_file && Storage::disk('public')->exists($magang->dpmpt_file)) {
            Storage::disk('public')->delete($magang->dpmpt_file);
        }

        $path = $request->file('dpmpt_file')->store('dpmpt-file', 'public');
        $magang->update(['dpmpt_file' => $path]);
        $magang->load(['bidang', 'user']);

        return response()->json([
            'success' => true,
            'message' => 'Dokumen DPMPT berhasil diunggah.',
            'data' => $this->formatMagangItem($magang),
        ]);
    }

    /**
     * PORTAL ANAK MAGANG: Upload file form penilaian dari kampus (format bebas PDF/Word/Excel/Gambar, maks 10MB).
     */
    public function uploadMyPenilaianKampus(Request $request)
    {
        $user = $request->user();

        $magang = Magang::where('user_id', $user->id)
            ->orWhere('email', $user->email)
            ->latest()
            ->first();

        if (!$magang) {
            return response()->json([
                'success' => false,
                'message' => 'Data pendaftaran magang untuk akun ini tidak ditemukan.',
            ], 404);
        }

        $request->validate([
            'penilaian_kampus_file' => 'required|file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|max:10240',
        ], [
            'penilaian_kampus_file.mimes' => 'File penilaian kampus harus berformat PDF, DOC/DOCX, XLS/XLSX, JPG, atau PNG.',
            'penilaian_kampus_file.max' => 'Ukuran file penilaian kampus tidak boleh melebihi 10MB.',
        ]);

        if ($magang->penilaian_kampus_file && Storage::disk('public')->exists($magang->penilaian_kampus_file)) {
            Storage::disk('public')->delete($magang->penilaian_kampus_file);
        }

        $path = $request->file('penilaian_kampus_file')->store('penilaian-kampus', 'public');
        $magang->update(['penilaian_kampus_file' => $path]);
        $magang->load(['bidang', 'user']);

        return response()->json([
            'success' => true,
            'message' => 'File form penilaian dari kampus berhasil diunggah. Menunggu penilaian mentor.',
            'data' => $this->formatMagangItem($magang),
        ]);
    }

    /**
     * SHOW
     */
    public function show($id)
    {
        $magang = Magang::with(['bidang', 'user'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $this->formatMagangItem($magang),
        ]);
    }

    /**
     * UPDATE
     */
    public function update(Request $request, $id)
    {
        $magang = Magang::findOrFail($id);

        // Bersihkan 1 akun yatim (orphan) ber-role 'magang' yang data magangnya sudah terhapus
        if ($request->filled('email')) {
            $normalizedEmail = strtolower(trim((string) $request->input('email')));
            $existingOrphan = User::where('email', $normalizedEmail)
                ->where('role', 'magang')
                ->when($magang->user_id, fn ($q) => $q->where('id', '!=', $magang->user_id))
                ->first();

            if ($existingOrphan) {
                $stillHasMagang = Magang::where('user_id', $existingOrphan->id)
                    ->orWhere('email', $existingOrphan->email)
                    ->exists();
                if (!$stillHasMagang) {
                    $existingOrphan->tokens()->delete();
                    $existingOrphan->delete();
                }
            }
        }

        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'email' => [
                'nullable',
                'string',
                'email',
                'max:255',
                function ($attribute, $value, $fail) use ($magang) {
                    if (!$value) {
                        return;
                    }
                    $normalized = strtolower(trim($value));
                    $exists = User::where('email', $normalized)
                        ->when($magang->user_id, fn ($q) => $q->where('id', '!=', $magang->user_id))
                        ->exists();
                    if ($exists) {
                        $fail('Email sudah digunakan oleh akun lain.');
                    }
                },
            ],
            'nama_kampus' => 'required|string|max:255',
            'bidang_id' => 'nullable|exists:bidangs,id',

            'tgl_mulai_magang' => 'required|date',
            'tgl_selesai_magang' => 'required|date',

            'cv_magang' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120',
            'nda_file' => 'nullable|file|mimes:pdf|max:10240',
            'dpmpt_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',

            'sertifikat' => 'required|in:Sudah menerima,Belum menerima',
            'keterangan' => 'nullable|string',
        ]);

        if (array_key_exists('email', $validated) && $validated['email'] !== null) {
            $validated['email'] = strtolower(trim($validated['email']));
        }

        if ($request->hasFile('cv_magang')) {
            if ($magang->cv_magang && Storage::disk('public')->exists($magang->cv_magang)) {
                Storage::disk('public')->delete($magang->cv_magang);
            }

            $validated['cv_magang'] = $request
                ->file('cv_magang')
                ->store('cv-magang', 'public');
        }

        if ($request->hasFile('nda_file')) {
            if ($magang->nda_file && Storage::disk('public')->exists($magang->nda_file)) {
                Storage::disk('public')->delete($magang->nda_file);
            }

            $validated['nda_file'] = $request
                ->file('nda_file')
                ->store('nda-file', 'public');
        }

        if ($request->hasFile('dpmpt_file')) {
            if ($magang->dpmpt_file && Storage::disk('public')->exists($magang->dpmpt_file)) {
                Storage::disk('public')->delete($magang->dpmpt_file);
            }

            $validated['dpmpt_file'] = $request
                ->file('dpmpt_file')
                ->store('dpmpt-file', 'public');
        }

        $createdUser = null;
        $plainPassword = null;

        DB::transaction(function () use ($magang, &$validated, &$createdUser, &$plainPassword) {
            if (!$magang->user_id && !empty($validated['email'])) {
                $plainPassword = MagangCredentialMailer::generateTemporaryPassword(10);
                $createdUser = User::create([
                    'name' => $validated['nama'],
                    'email' => $validated['email'],
                    'password' => Hash::make($plainPassword),
                    'role' => 'magang',
                    'bidang_id' => $validated['bidang_id'] ?? $magang->bidang_id,
                    'position' => 'Peserta Magang',
                    'is_active' => 1,
                ]);
                $validated['user_id'] = $createdUser->id;
            }

            $magang->update($validated);

            if (!$createdUser && $magang->user_id && $magang->user) {
                $userSync = ['name' => $validated['nama']];
                if (!empty($validated['email'])) {
                    $userSync['email'] = $validated['email'];
                }
                if (!empty($validated['bidang_id'])) {
                    $userSync['bidang_id'] = $validated['bidang_id'];
                }
                $magang->user->update($userSync);
            }
        });

        $magang->load(['bidang', 'user']);

        $mailResult = null;
        if ($createdUser && $plainPassword !== null) {
            $mailResult = (new MagangCredentialMailer())->sendCredentials(
                $magang,
                $createdUser->email,
                $plainPassword
            );
        }

        $emailSent = $mailResult ? (bool) $mailResult['sent'] : false;
        $message = $createdUser
            ? ($emailSent
                ? 'Data diperbarui dan akun Portal Magang berhasil dibuat. Kata sandi login telah dikirim ke email peserta.'
                : 'Data diperbarui dan akun Portal Magang dibuat, namun pengiriman email kata sandi belum berhasil.')
            : 'Data berhasil diupdate.';

        return response()->json([
            'success' => true,
            'message' => $message,
            'account_created' => (bool) $createdUser,
            'email_sent' => $emailSent,
            'email_warning' => $mailResult && !$emailSent ? $mailResult['error'] : null,
            'data' => $this->formatMagangItem($magang),
        ]);
    }

    /**
     * UPLOAD NDA
     */
    public function uploadNda(Request $request, $id)
    {
        $magang = Magang::findOrFail($id);

        $request->validate([
            'nda_file' => 'required|file|mimes:pdf|max:10240'
        ]);

        if ($magang->nda_file && Storage::disk('public')->exists($magang->nda_file)) {
            Storage::disk('public')->delete($magang->nda_file);
        }

        $path = $request->file('nda_file')->store('nda-file', 'public');
        $magang->update(['nda_file' => $path]);

        return response()->json([
            'success' => true,
            'message' => 'File NDA berhasil diupload.',
            'data' => [
                'nda_file' => $this->getCvUrl($path)
            ]
        ]);
    }

    /**
     * UPLOAD DPMPT (Staff/Admin)
     */
    public function uploadDpmpt(Request $request, $id)
    {
        $magang = Magang::findOrFail($id);

        $request->validate([
            'dpmpt_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ], [
            'dpmpt_file.mimes' => 'File DPMPT harus berformat PDF, JPG, atau PNG.',
            'dpmpt_file.max' => 'Ukuran file DPMPT tidak boleh melebihi 10MB.',
        ]);

        if ($magang->dpmpt_file && Storage::disk('public')->exists($magang->dpmpt_file)) {
            Storage::disk('public')->delete($magang->dpmpt_file);
        }

        $path = $request->file('dpmpt_file')->store('dpmpt-file', 'public');
        $magang->update(['dpmpt_file' => $path]);

        return response()->json([
            'success' => true,
            'message' => 'File DPMPT berhasil diupload.',
            'data' => [
                'dpmpt_file' => $this->getCvUrl($path),
            ],
        ]);
    }

    /**
     * SUBMIT PENILAIAN MAGANG (Mentor / Staf / Admin)
     * Mentor mengisi nilai akhir, catatan evaluasi, dan/atau mengunggah kembali file penilaian kampus yang sudah diisi nilai.
     */
    public function submitPenilaian(Request $request, $id)
    {
        $magang = Magang::findOrFail($id);

        $validated = $request->validate([
            'nilai_akhir' => 'nullable|numeric|min:0|max:100',
            'catatan_penilaian' => 'nullable|string|max:2000',
            'penilaian_hasil_file' => 'nullable|file|mimes:pdf,doc,docx,xls,xlsx,jpg,jpeg,png|max:10240',
        ], [
            'nilai_akhir.numeric' => 'Nilai akhir harus berupa angka.',
            'nilai_akhir.min' => 'Nilai akhir minimal 0.',
            'nilai_akhir.max' => 'Nilai akhir maksimal 100.',
            'penilaian_hasil_file.mimes' => 'File hasil penilaian harus berformat PDF, DOC/DOCX, XLS/XLSX, JPG, atau PNG.',
            'penilaian_hasil_file.max' => 'Ukuran file hasil penilaian tidak boleh melebihi 10MB.',
        ]);

        $hasNilai = array_key_exists('nilai_akhir', $validated) && $validated['nilai_akhir'] !== null && $validated['nilai_akhir'] !== '';
        $hasFile = $request->hasFile('penilaian_hasil_file');

        if (!$hasNilai && !$hasFile && !$magang->penilaian_hasil_file && $magang->nilai_akhir === null) {
            return response()->json([
                'success' => false,
                'message' => 'Masukkan nilai akhir atau unggah file penilaian yang sudah diisi minimal salah satu.',
            ], 422);
        }

        $updateData = [
            'catatan_penilaian' => $validated['catatan_penilaian'] ?? $magang->catatan_penilaian,
            'dinilai_oleh' => $request->user()?->name ?? 'Mentor Diskominfo Jabar',
            'dinilai_at' => now(),
        ];

        if ($hasNilai) {
            $updateData['nilai_akhir'] = round((float) $validated['nilai_akhir'], 2);
        }

        if ($hasFile) {
            if ($magang->penilaian_hasil_file && Storage::disk('public')->exists($magang->penilaian_hasil_file)) {
                Storage::disk('public')->delete($magang->penilaian_hasil_file);
            }
            $updateData['penilaian_hasil_file'] = $request
                ->file('penilaian_hasil_file')
                ->store('penilaian-hasil', 'public');
        }

        $magang->update($updateData);
        $magang->load(['bidang', 'user']);

        return response()->json([
            'success' => true,
            'message' => 'Penilaian magang berhasil disimpan dan dapat diunduh oleh peserta.',
            'data' => $this->formatMagangItem($magang),
        ]);
    }

    /**
     * DELETE
     */
    public function destroy($id)
    {
        $magang = Magang::findOrFail($id);

        foreach ([
            $magang->cv_magang,
            $magang->nda_file,
            $magang->dpmpt_file,
            $magang->penilaian_kampus_file,
            $magang->penilaian_hasil_file,
        ] as $filePath) {
            if ($filePath && Storage::disk('public')->exists($filePath)) {
                Storage::disk('public')->delete($filePath);
            }
        }

        $linkedUserId = $magang->user_id;
        $linkedEmail = $magang->email;

        $magang->delete();

        // Hapus juga akun portal magang terkait agar tidak tersisa akun yatim yang masih bisa login
        $portalUser = null;
        if ($linkedUserId) {
            $portalUser = User::where('id', $linkedUserId)
                ->where('role', 'magang')
                ->first();
        } elseif ($linkedEmail) {
            $portalUser = User::where('email', $linkedEmail)
                ->where('role', 'magang')
                ->first();
        }

        if ($portalUser) {
            $hasOtherMagang = Magang::where('user_id', $portalUser->id)
                ->orWhere('email', $portalUser->email)
                ->exists();
            if (!$hasOtherMagang) {
                $portalUser->tokens()->delete();
                $portalUser->delete();
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Data magang dan akun portal terkait berhasil dihapus.'
        ]);
    }
}
