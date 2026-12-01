<?php

namespace App\Services\Smki;

use App\Models\AsetSistemInformasi;
use App\Models\GeneralOpd;
use App\Models\Pegawai;
use App\Models\SmkiKerentananWeb;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SmkiKerentananWebService
{
    public function generateSuggestedNoDokumen(): string
    {
        $nextNum = (SmkiKerentananWeb::withTrashed()->max('id') ?: 0) + 1;
        do {
            $suggested = 'PKW-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (SmkiKerentananWeb::withTrashed()->where('no_dokumen', $suggested)->exists());

        return $suggested;
    }

    public function getLookupData(): array
    {
        $applications = AsetSistemInformasi::query()
            ->select('id', 'kode_sistem_info', 'nama_sistem', 'ip_address', 'pemilik', 'kategori_sistem')
            ->orderBy('nama_sistem', 'asc')
            ->get();

        $opds = GeneralOpd::query()
            ->select('id', 'name')
            ->orderBy('name', 'asc')
            ->get();

        $pegawais = Pegawai::query()
            ->select('id', 'nama', 'nip', 'jabatan')
            ->orderBy('nama', 'asc')
            ->get();

        return [
            'applications'         => $applications,
            'opds'                 => $opds,
            'pegawais'             => $pegawais,
            'default_items'        => SmkiKerentananWebChecklistTemplate::getDefaultItems(),
            'suggested_no_dokumen' => $this->generateSuggestedNoDokumen(),
            'status_options'       => ['Selesai', 'Dalam Proses', 'Menunggu', 'Draft'],
            'checkbox_options'     => ['Done', 'Not Done', 'N/A'],
        ];
    }

    public function createAssessment(array $validated, ?User $user): SmkiKerentananWeb
    {
        return DB::transaction(function () use ($validated, $user) {
            $noDokumen = !empty($validated['no_dokumen'])
                ? $validated['no_dokumen']
                : $this->generateSuggestedNoDokumen();

            $itemsData = $validated['items'];
            $summary = $this->calculateSummary($itemsData);

            $record = SmkiKerentananWeb::create([
                'no_dokumen'         => $noDokumen,
                'no_revisi'          => $validated['no_revisi'] ?? '0.0',
                'tanggal_terbit'     => $validated['tanggal_terbit'] ?? now()->toDateString(),
                'aplikasi_id'        => $validated['aplikasi_id'] ?? null,
                'nama_instansi'      => $validated['nama_instansi'] ?? 'Dinas Komunikasi dan Informatika Provinsi Jawa Barat',
                'nama_aplikasi'      => $validated['nama_aplikasi'],
                'pic'                => $validated['pic'] ?? null,
                'jabatan'            => $validated['jabatan'] ?? null,
                'tanggal_penilaian'  => $validated['tanggal_penilaian'] ?? now()->toDateString(),
                'status'             => $validated['status'] ?? 'Dalam Proses',
                'kota'               => $validated['kota'] ?? 'Bandung',
                'tanggal_pengesahan' => $validated['tanggal_pengesahan'] ?? ($validated['tanggal_penilaian'] ?? now()->toDateString()),
                'nama_penilai'       => $validated['nama_penilai'] ?? ($user?->name ?: 'Tim Keamanan Informasi'),
                'nip_penilai'        => $validated['nip_penilai'] ?? null,
                'jabatan_penilai'    => $validated['jabatan_penilai'] ?? null,
                'total_items'        => $summary['total_items'],
                'items_done'         => $summary['items_done'],
                'items_not_done'     => $summary['items_not_done'],
                'items_na'           => $summary['items_na'],
                'compliance_rate'    => $summary['compliance_rate'],
                'bidang_id'          => $user?->bidang_id,
                'user_id'            => $user?->id,
            ]);

            $this->syncItems($record, $itemsData);
            $record->load(['items', 'aplikasi']);

            return $record;
        });
    }

    public function updateAssessment(SmkiKerentananWeb $record, array $validated): SmkiKerentananWeb
    {
        return DB::transaction(function () use ($record, $validated) {
            $record->update([
                'no_dokumen'         => $validated['no_dokumen'] ?? $record->no_dokumen,
                'no_revisi'          => array_key_exists('no_revisi', $validated) ? $validated['no_revisi'] : $record->no_revisi,
                'tanggal_terbit'     => array_key_exists('tanggal_terbit', $validated) ? $validated['tanggal_terbit'] : $record->tanggal_terbit,
                'aplikasi_id'        => array_key_exists('aplikasi_id', $validated) ? $validated['aplikasi_id'] : $record->aplikasi_id,
                'nama_instansi'      => array_key_exists('nama_instansi', $validated) ? $validated['nama_instansi'] : $record->nama_instansi,
                'nama_aplikasi'      => $validated['nama_aplikasi'],
                'pic'                => array_key_exists('pic', $validated) ? $validated['pic'] : $record->pic,
                'jabatan'            => array_key_exists('jabatan', $validated) ? $validated['jabatan'] : $record->jabatan,
                'tanggal_penilaian'  => $validated['tanggal_penilaian'] ?? $record->tanggal_penilaian,
                'status'             => $validated['status'] ?? $record->status,
                'kota'               => array_key_exists('kota', $validated) ? $validated['kota'] : $record->kota,
                'tanggal_pengesahan' => array_key_exists('tanggal_pengesahan', $validated) ? $validated['tanggal_pengesahan'] : $record->tanggal_pengesahan,
                'nama_penilai'       => array_key_exists('nama_penilai', $validated) ? $validated['nama_penilai'] : $record->nama_penilai,
                'nip_penilai'        => array_key_exists('nip_penilai', $validated) ? $validated['nip_penilai'] : $record->nip_penilai,
                'jabatan_penilai'    => array_key_exists('jabatan_penilai', $validated) ? $validated['jabatan_penilai'] : $record->jabatan_penilai,
            ]);

            if (isset($validated['items'])) {
                $this->syncItems($record, $validated['items']);
                $summary = $this->calculateSummary($validated['items']);
                $record->update($summary);
            }

            $record->load(['items', 'aplikasi']);

            return $record;
        });
    }

    public function calculateSummary(array $itemsData): array
    {
        $total = count($itemsData);
        $done = 0;
        $notDone = 0;
        $na = 0;

        foreach ($itemsData as $item) {
            $status = $item['status_checkbox'] ?? 'Not Done';
            if ($status === 'Done') {
                $done++;
            } elseif ($status === 'N/A') {
                $na++;
            } else {
                $notDone++;
            }
        }

        $applicable = $total - $na;
        $rate = $applicable > 0 ? round(($done / $applicable) * 100, 2) : ($total > 0 ? 100.0 : 0.0);

        return [
            'total_items'     => $total,
            'items_done'      => $done,
            'items_not_done'  => $notDone,
            'items_na'        => $na,
            'compliance_rate' => $rate,
        ];
    }

    private function syncItems(SmkiKerentananWeb $record, array $itemsData): void
    {
        $record->items()->delete();
        $rows = [];
        $now = now();

        foreach ($itemsData as $index => $item) {
            $rows[] = [
                'kerentanan_web_id' => $record->id,
                'no_kategori'       => $item['no_kategori'],
                'jenis_kerentanan'  => $item['jenis_kerentanan'],
                'sub_kategori'      => $item['sub_kategori'] ?? null,
                'urutan'            => $item['urutan'] ?? ($index + 1),
                'status_checkbox'   => $item['status_checkbox'],
                'aktivitas'         => $item['aktivitas'],
                'keterangan'        => $item['keterangan'] ?? null,
                'created_at'        => $now,
                'updated_at'        => $now,
            ];
        }

        if (!empty($rows)) {
            $record->items()->insert($rows);
        }
    }
}
