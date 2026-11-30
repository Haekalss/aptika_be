<?php

namespace App\Services\Smki;

use App\Models\DaftarAsetTi;
use App\Models\SmkiFormulirHardening;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SmkiFormulirHardeningService
{
    public static function getDefaultChecklistTemplate(): array
    {
        return [
            ['kategori' => 'Sistem Operasi', 'item_pengecekan' => 'Sistem operasi telah diperbarui ke versi terbaru', 'urutan' => 1, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Sistem Operasi', 'item_pengecekan' => 'Patch keamanan terkini sudah diinstal', 'urutan' => 2, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Sistem Operasi', 'item_pengecekan' => 'Firewall telah aktif dan dikonfigurasi dengan benar', 'urutan' => 3, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Perlindungan Kata Sandi', 'item_pengecekan' => 'Menggunakan kata sandi yang kuat (panjang, kombinasi huruf besar, kecil, angka, simbol)', 'urutan' => 4, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Perlindungan Kata Sandi', 'item_pengecekan' => 'Kata sandi admin dan akun pengguna default telah diubah', 'urutan' => 5, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Perangkat Lunak', 'item_pengecekan' => 'Perangkat lunak yang diinstal telah sesuai dengan whitelist software yang dimiliki', 'urutan' => 6, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Perangkat Lunak', 'item_pengecekan' => 'Antivirus dan anti-malware telah diinstal dan diperbarui', 'urutan' => 7, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Perangkat Lunak', 'item_pengecekan' => 'Pengaturan pembaruan otomatis untuk aplikasi telah diaktifkan', 'urutan' => 8, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Kontrol Akses', 'item_pengecekan' => 'Hak akses pengguna dibatasi (tidak semua pengguna memiliki hak admin) sesuai dengan matriks akses yang dimiliki', 'urutan' => 9, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Keamanan Fisik', 'item_pengecekan' => 'Layar dikunci otomatis setelah 10 menit tidak digunakan', 'urutan' => 10, 'checklist' => 'Pass', 'keterangan' => ''],
            ['kategori' => 'Penyimpanan', 'item_pengecekan' => 'Batas maksimal penyimpanan 90% dari total ruang (storage) yang tersedia', 'urutan' => 11, 'checklist' => 'Pass', 'keterangan' => ''],
        ];
    }

    public function generateSuggestedNoDokumen(): string
    {
        $nextNum = (SmkiFormulirHardening::withTrashed()->max('id') ?: 0) + 1;
        do {
            $suggested = 'FR-047-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (SmkiFormulirHardening::withTrashed()->where('no_dokumen', $suggested)->exists());

        return $suggested;
    }

    public function getLookupData(): array
    {
        $assets = DaftarAsetTi::with(['jenis', 'merek', 'tipe'])
            ->select('id', 'kode', 'nama_aset', 'nama_aset_id', 'jenis_id', 'merek_id', 'tipe_id', 'lokasi')
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($a) {
                $merekName = $a->merek?->nama_merek ?: '';
                $tipeName = $a->tipe?->nama_tipe ?: '';
                $combined = trim("{$merekName} {$tipeName}");

                return [
                    'id' => $a->id,
                    'nomor_aset' => $a->kode ?: 'AST-' . str_pad((string) $a->id, 3, '0', STR_PAD_LEFT),
                    'nama_aset' => $a->nama_aset,
                    'jenis_aset' => $a->jenis?->nama_jenis ?: 'Laptop/PC',
                    'merek_tipe' => $combined ?: ($a->nama_aset ?: 'Perangkat TI'),
                    'lokasi' => $a->lokasi ?: 'Bidang APTIKA',
                ];
            });

        return [
            'assets' => $assets,
            'default_checklists' => self::getDefaultChecklistTemplate(),
            'suggested_no_dokumen' => $this->generateSuggestedNoDokumen(),
            'status_options' => ['Selesai', 'Dalam Proses', 'Menunggu', 'Draft'],
            'jenis_aset_options' => ['Laptop/PC', 'Server', 'Router', 'Switch', 'Firewall', 'Storage', 'Lainnya'],
        ];
    }

    public function createForm(array $validated, ?User $user): SmkiFormulirHardening
    {
        return DB::transaction(function () use ($validated, $user) {
            $noDokumen = !empty($validated['no_dokumen'])
                ? $validated['no_dokumen']
                : $this->generateSuggestedNoDokumen();

            $checklistsData = $validated['checklists'];
            $total = count($checklistsData);
            $passed = count(array_filter($checklistsData, fn ($c) => $c['checklist'] === 'Pass'));
            $failed = $total - $passed;
            $rate = $total > 0 ? round(($passed / $total) * 100, 2) : 0;

            $form = SmkiFormulirHardening::create([
                'no_dokumen' => $noDokumen,
                'no_revisi' => $validated['no_revisi'] ?? '0.0',
                'tanggal_terbit' => $validated['tanggal_terbit'] ?? now()->toDateString(),
                'aset_id' => $validated['aset_id'] ?? null,
                'nomor_aset' => $validated['nomor_aset'],
                'jenis_aset' => $validated['jenis_aset'] ?? '-',
                'merek_tipe' => $validated['merek_tipe'] ?? null,
                'lokasi' => $validated['lokasi'] ?? null,
                'tanggal_check' => $validated['tanggal_check'] ?? now()->toDateString(),
                'status' => $validated['status'] ?? 'Draft',
                'kota' => $validated['kota'] ?? 'Bandung',
                'tanggal_pengesahan' => $validated['tanggal_pengesahan'] ?? ($validated['tanggal_check'] ?? now()->toDateString()),
                'nama_auditor' => $validated['nama_auditor'] ?? ($user?->name ?: 'Tim IT Security'),
                'nip_auditor' => $validated['nip_auditor'] ?? null,
                'jabatan_auditor' => $validated['jabatan_auditor'] ?? null,
                'compliance_rate' => $rate,
                'items_passed' => $passed,
                'items_failed' => $failed,
                'bidang_id' => $user?->bidang_id,
                'user_id' => $user?->id,
            ]);

            $this->syncChecklists($form, $checklistsData);
            $form->load(['checklists', 'aset']);

            return $form;
        });
    }

    public function updateForm(SmkiFormulirHardening $form, array $validated): SmkiFormulirHardening
    {
        return DB::transaction(function () use ($form, $validated) {
            $form->update([
                'no_dokumen' => $validated['no_dokumen'] ?? $form->no_dokumen,
                'no_revisi' => array_key_exists('no_revisi', $validated) ? $validated['no_revisi'] : $form->no_revisi,
                'tanggal_terbit' => array_key_exists('tanggal_terbit', $validated) ? $validated['tanggal_terbit'] : $form->tanggal_terbit,
                'aset_id' => $validated['aset_id'] ?? $form->aset_id,
                'nomor_aset' => $validated['nomor_aset'],
                'jenis_aset' => $validated['jenis_aset'] ?? $form->jenis_aset,
                'merek_tipe' => $validated['merek_tipe'] ?? null,
                'lokasi' => $validated['lokasi'] ?? null,
                'tanggal_check' => $validated['tanggal_check'] ?? $form->tanggal_check,
                'status' => $validated['status'] ?? $form->status,
                'kota' => $validated['kota'] ?? $form->kota,
                'tanggal_pengesahan' => $validated['tanggal_pengesahan'] ?? $form->tanggal_pengesahan,
                'nama_auditor' => $validated['nama_auditor'] ?? $form->nama_auditor,
                'nip_auditor' => $validated['nip_auditor'] ?? $form->nip_auditor,
                'jabatan_auditor' => $validated['jabatan_auditor'] ?? $form->jabatan_auditor,
            ]);

            if (isset($validated['checklists'])) {
                $form->checklists()->delete();
                $this->syncChecklists($form, $validated['checklists']);
            }

            $form->recalculateCompliance();
            $form->load(['checklists', 'aset']);

            return $form;
        });
    }

    private function syncChecklists(SmkiFormulirHardening $form, array $checklists): void
    {
        foreach ($checklists as $idx => $item) {
            $form->checklists()->create([
                'kategori' => $item['kategori'],
                'item_pengecekan' => $item['item_pengecekan'],
                'urutan' => $item['urutan'] ?? ($idx + 1),
                'checklist' => $item['checklist'],
                'keterangan' => $item['keterangan'] ?? null,
            ]);
        }
    }
}
