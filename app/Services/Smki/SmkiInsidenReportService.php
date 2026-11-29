<?php

namespace App\Services\Smki;

use App\Models\SmkiInsidenReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SmkiInsidenReportService
{
    public function isAdmin(): bool
    {
        return (bool) auth()->user()?->isAdminAptika();
    }

    public function findForUser($id): SmkiInsidenReport
    {
        $item = SmkiInsidenReport::with(['bidang:id,name,code'])->findOrFail($id);
        if (!$this->isAdmin() && $item->user_id !== auth()->id()) {
            abort(404);
        }
        return $item;
    }

    public function getFilteredList(Request $request): array
    {
        $query = SmkiInsidenReport::with(['bidang:id,name,code'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        if (!$this->isAdmin()) {
            $query->where('smki_insiden_reports.user_id', auth()->id());
        }

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_pelapor', 'like', "%{$search}%")
                    ->orWhere('nama_sistem', 'like', "%{$search}%")
                    ->orWhere('kategori_insiden', 'like', "%{$search}%")
                    ->orWhere('instansi_pelapor', 'like', "%{$search}%");
            });
        }

        if ($request->filled('kategori')) {
            $query->where('kategori_insiden', $request->input('kategori'));
        }

        if ($request->filled('status')) {
            $query->where('status_laporan', $request->input('status'));
        }

        $perPage = (int) $request->input('per_page', 10);
        $paginated = $perPage === -1 ? null : $query->paginate($perPage);
        $items = $paginated ? $paginated->items() : $query->get();

        $base = SmkiInsidenReport::query();
        if (!$this->isAdmin()) {
            $base->where('smki_insiden_reports.user_id', auth()->id());
        }

        return [
            'data' => $items,
            'stats' => [
                'total' => (clone $base)->count(),
                'menunggu' => (clone $base)->where('status_laporan', 'Menunggu Pemilik Sistem')->count(),
                'dalam_penanganan' => (clone $base)->where('status_laporan', 'Dalam Penanganan')->count(),
                'selesai' => (clone $base)->where('status_laporan', 'Selesai')->count(),
            ],
            'meta' => $paginated ? [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ] : ['total' => count($items)],
        ];
    }

    public function handleFileUploadOnStore(Request $request, array &$validated): void
    {
        foreach (['bukti_pelapor', 'bukti_pemilik'] as $field) {
            if ($request->hasFile($field)) {
                $file = $request->file($field);
                $validated[$field] = $file->store('insiden_bukti', 'public');
                $validated[$field . '_nama'] = $file->getClientOriginalName();
            }
        }
    }

    public function handleFileUploadOnUpdate(Request $request, SmkiInsidenReport $item, array &$validated): void
    {
        foreach (['bukti_pelapor', 'bukti_pemilik'] as $field) {
            $this->processSingleBuktiField($request, $item, $validated, $field);
        }
    }

    private function processSingleBuktiField(Request $request, SmkiInsidenReport $item, array &$validated, string $field): void
    {
        $hapusKey = 'hapus_' . $field;
        if ($request->boolean($hapusKey)) {
            $this->deleteStoredFile($item->{$field});
            $validated[$field] = null;
            $validated[$field . '_nama'] = null;
        }

        if ($request->hasFile($field)) {
            $this->deleteStoredFile($item->{$field});
            $file = $request->file($field);
            $validated[$field] = $file->store('insiden_bukti', 'public');
            $validated[$field . '_nama'] = $file->getClientOriginalName();
        }

        unset($validated[$hapusKey]);
    }

    public function deleteAllBuktiFiles(SmkiInsidenReport $item): void
    {
        foreach (['bukti_pelapor', 'bukti_pemilik'] as $field) {
            $this->deleteStoredFile($item->{$field});
        }
    }

    private function deleteStoredFile(?string $path): void
    {
        if ($path && Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    public function validatePayload(Request $request, bool $isUpdate = false): array
    {
        $reqRule = $isUpdate ? 'sometimes' : 'required';
        $ownerReq = $isUpdate ? 'required' : 'nullable';

        $rules = [
            'kategori_insiden' => [$reqRule, Rule::in(SmkiInsidenReport::KATEGORI)],
            'kategori_lainnya' => 'nullable|string|max:255',
            'jenis_layanan' => [$reqRule, Rule::in(SmkiInsidenReport::JENIS_LAYANAN)],
            'tanggal_laporan' => $reqRule . '|date',
            'nama_pelapor' => $reqRule . '|string|max:255',
            'jabatan_pelapor' => 'nullable|string|max:255',
            'instansi_pelapor' => $reqRule . '|string|max:255',
            'nip_pelapor' => 'nullable|string|max:100',
            'no_hp_pelapor' => 'nullable|string|max:50',
            'email_pelapor' => $reqRule . '|email|max:255',
            'waktu_kejadian' => $reqRule . '|date',
            'nama_sistem' => $reqRule . '|string|max:255',
            'jenis_sistem' => ['nullable', Rule::in(SmkiInsidenReport::JENIS_SISTEM)],
            'url' => 'nullable|string|max:255',
            'ip_address' => 'nullable|string|max:100',
            'os' => 'nullable|string|max:255',
            'web_server' => 'nullable|string|max:255',
            'bukti_pelapor' => 'nullable|file|mimes:png,jpg,jpeg,pdf,docx|max:5120',
            'nama_instansi_pemilik' => $ownerReq . '|string|max:255',
            'alamat_instansi' => 'nullable|string',
            'telp_fax_instansi' => 'nullable|string|max:100',
            'email_instansi' => 'nullable|email|max:255',
            'nama_pic' => $ownerReq . '|string|max:255',
            'jabatan_pic' => 'nullable|string|max:255',
            'nip_pic' => 'nullable|string|max:100',
            'no_hp_pic' => 'nullable|string|max:50',
            'email_pic' => 'nullable|email|max:255',
            'lokasi_insiden' => 'nullable|string|max:255',
            'deskripsi_kejadian' => $ownerReq,
            'isp' => 'nullable|string|max:255',
            'is_downtime' => 'nullable|boolean',
            'durasi_downtime' => 'nullable|string|max:255',
            'tindakan_awal' => 'nullable|string',
            'bukti_pemilik' => 'nullable|file|mimes:png,jpg,jpeg,pdf,docx|max:5120',
            'hapus_bukti_pelapor' => 'nullable|boolean',
            'hapus_bukti_pemilik' => 'nullable|boolean',
        ];

        if ($isUpdate) {
            $rules['deskripsi_kejadian'] = 'required|string';
            $rules['status_laporan'] = ['nullable', Rule::in(SmkiInsidenReport::STATUS)];
        } else {
            $rules['deskripsi_kejadian'] = 'nullable|string';
        }

        return $request->validate($rules, [
            'kategori_insiden.required' => 'Kategori insiden wajib dipilih.',
            'nama_pelapor.required' => 'Nama pelapor wajib diisi.',
            'nama_sistem.required' => 'Nama sistem wajib diisi.',
            'nama_instansi_pemilik.required' => 'Nama instansi wajib diisi.',
            'nama_pic.required' => 'Nama PIC wajib diisi.',
            'deskripsi_kejadian.required' => 'Deskripsi kejadian wajib diisi.',
            'bukti_pelapor.max' => 'Ukuran bukti maksimal 5MB.',
            'bukti_pemilik.max' => 'Ukuran bukti maksimal 5MB.',
        ]);
    }
}
