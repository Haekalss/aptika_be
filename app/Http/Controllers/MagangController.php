<?php

namespace App\Http\Controllers;

use App\Models\Magang;
use App\Models\User;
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

            'sertifikat' => 'nullable|in:Sudah menerima,Belum menerima',
            'keterangan' => 'nullable|string',
        ];

        if ($wantsAccount) {
            $rules['email'] = 'required|string|email|max:255|unique:users,email';
            $rules['password'] = 'required|string|min:8';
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

        if ($request->hasFile('cv_magang')) {
            $cvPath = $request->file('cv_magang')->store('cv-magang', 'public');
            $validated['cv_magang'] = $cvPath;
        }

        if ($request->hasFile('nda_file')) {
            $ndaPath = $request->file('nda_file')->store('nda-file', 'public');
            $validated['nda_file'] = $ndaPath;
        }

        $validated['sertifikat'] = $validated['sertifikat'] ?? 'Belum menerima';

        try {
            [$magang, $createdUser] = DB::transaction(function () use ($validated, $wantsAccount) {
                $user = null;

                if ($wantsAccount) {
                    $user = User::create([
                        'name' => $validated['nama'],
                        'email' => strtolower(trim($validated['email'])),
                        'password' => Hash::make($validated['password']),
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
            throw $e;
        }

        return response()->json([
            'success' => true,
            'message' => $createdUser
                ? 'Pendaftaran berhasil dan akun peserta magang telah dibuat.'
                : 'Data pendaftaran magang berhasil dikirim.',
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

        $validated = $request->validate([
            'nama' => 'required|string|max:255',
            'nama_kampus' => 'required|string|max:255',
            'bidang_id' => 'nullable|exists:bidangs,id',

            'tgl_mulai_magang' => 'required|date',
            'tgl_selesai_magang' => 'required|date',

            'cv_magang' => 'nullable|file|mimes:pdf,doc,docx,jpg,jpeg,png|max:5120',
            'nda_file' => 'nullable|file|mimes:pdf|max:10240',

            'sertifikat' => 'required|in:Sudah menerima,Belum menerima',
            'keterangan' => 'nullable|string',
        ]);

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

        $magang->update($validated);
        $magang->load(['bidang', 'user']);

        return response()->json([
            'success' => true,
            'message' => 'Data berhasil diupdate.',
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
     * DELETE
     */
    public function destroy($id)
    {
        $magang = Magang::findOrFail($id);

        if ($magang->cv_magang && Storage::disk('public')->exists($magang->cv_magang)) {
            Storage::disk('public')->delete($magang->cv_magang);
        }

        if ($magang->nda_file && Storage::disk('public')->exists($magang->nda_file)) {
            Storage::disk('public')->delete($magang->nda_file);
        }

        $magang->delete();

        return response()->json([
            'success' => true,
            'message' => 'Data berhasil dihapus.'
        ]);
    }
}
