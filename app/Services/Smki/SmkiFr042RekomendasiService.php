<?php

namespace App\Services\Smki;

use App\Models\AsetSistemInformasi;
use App\Models\GeneralOpd;
use App\Models\Pegawai;
use App\Models\SmkiFr042Rekomendasi;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SmkiFr042RekomendasiService
{
    public function generateSuggestedNoDokumen(): string
    {
        $nextNum = (SmkiFr042Rekomendasi::withTrashed()->max('id') ?: 0) + 1;
        do {
            $suggested = 'FR-042-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (SmkiFr042Rekomendasi::withTrashed()->where('no_dokumen', $suggested)->exists());

        return $suggested;
    }

    public function getLookupData(): array
    {
        return [
            'applications' => AsetSistemInformasi::query()
                ->select('id', 'kode_sistem_info', 'nama_sistem', 'pemilik')
                ->orderBy('nama_sistem', 'asc')
                ->get(),
            'opds' => GeneralOpd::query()->select('id', 'name')->orderBy('name', 'asc')->get(),
            'pegawais' => Pegawai::query()->select('id', 'nama', 'nip', 'jabatan')->orderBy('nama', 'asc')->get(),
            'default_items' => SmkiFr042ChecklistTemplate::getDefaultItems(),
            'suggested_no_dokumen' => $this->generateSuggestedNoDokumen(),
            'status_options' => ['Selesai', 'Dalam Proses', 'Menunggu', 'Draft'],
        ];
    }

    public function createRecord(array $validated, ?User $user): SmkiFr042Rekomendasi
    {
        return DB::transaction(function () use ($validated, $user) {
            $noDokumen = !empty($validated['no_dokumen'])
                ? $validated['no_dokumen']
                : $this->generateSuggestedNoDokumen();
            $summary = $this->calculateSummary($validated['items']);

            $record = SmkiFr042Rekomendasi::create([
                'no_dokumen'        => $noDokumen,
                'no_revisi'         => $validated['no_revisi'] ?? '0.0',
                'tanggal_terbit'    => $validated['tanggal_terbit'] ?? now()->toDateString(),
                'aplikasi_id'       => $validated['aplikasi_id'] ?? null,
                'nama_instansi'     => $validated['nama_instansi'] ?? 'Dinas Komunikasi dan Informatika Provinsi Jawa Barat',
                'nama_aplikasi'     => $validated['nama_aplikasi'],
                'pic'               => $validated['pic'] ?? null,
                'jabatan'           => $validated['jabatan'] ?? null,
                'tanggal_penilaian' => $validated['tanggal_penilaian'] ?? now()->toDateString(),
                'status'            => $validated['status'] ?? 'Dalam Proses',
                'total_items'       => $summary['total_items'],
                'items_done'        => $summary['items_done'],
                'items_not_done'    => $summary['items_not_done'],
                'items_na'          => $summary['items_na'],
                'compliance_rate'   => $summary['compliance_rate'],
                'bidang_id'         => $user?->bidang_id,
                'user_id'           => $user?->id,
            ]);

            $this->syncItems($record, $validated['items']);
            $record->load(['items', 'aplikasi']);

            return $record;
        });
    }

    public function updateRecord(SmkiFr042Rekomendasi $record, array $validated): SmkiFr042Rekomendasi
    {
        return DB::transaction(function () use ($record, $validated) {
            $record->update([
                'no_dokumen'        => $validated['no_dokumen'] ?? $record->no_dokumen,
                'no_revisi'         => $validated['no_revisi'] ?? $record->no_revisi,
                'tanggal_terbit'    => array_key_exists('tanggal_terbit', $validated) ? $validated['tanggal_terbit'] : $record->tanggal_terbit,
                'aplikasi_id'       => array_key_exists('aplikasi_id', $validated) ? $validated['aplikasi_id'] : $record->aplikasi_id,
                'nama_instansi'     => array_key_exists('nama_instansi', $validated) ? $validated['nama_instansi'] : $record->nama_instansi,
                'nama_aplikasi'     => $validated['nama_aplikasi'],
                'pic'               => array_key_exists('pic', $validated) ? $validated['pic'] : $record->pic,
                'jabatan'           => array_key_exists('jabatan', $validated) ? $validated['jabatan'] : $record->jabatan,
                'tanggal_penilaian' => $validated['tanggal_penilaian'] ?? $record->tanggal_penilaian,
                'status'            => $validated['status'] ?? $record->status,
            ]);

            if (isset($validated['items'])) {
                $this->syncItems($record, $validated['items']);
                $record->update($this->calculateSummary($validated['items']));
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
            $st = $item['checklist_penerapan'] ?? 'Not Done';
            if ($st === 'Done') {
                $done++;
            } elseif ($st === 'N/A') {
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

    private function syncItems(SmkiFr042Rekomendasi $record, array $itemsData): void
    {
        $record->items()->delete();
        $rows = [];
        $now = now();

        foreach ($itemsData as $idx => $item) {
            $rows[] = [
                'fr042_id'            => $record->id,
                'kode_kategori'       => $item['kode_kategori'],
                'nama_kategori'       => $item['nama_kategori'],
                'no_item'             => $item['no_item'],
                'urutan'              => $item['urutan'] ?? ($idx + 1),
                'rekomendasi'         => $item['rekomendasi'],
                'checklist_penerapan' => $item['checklist_penerapan'],
                'evidence'            => $item['evidence'] ?? null,
                'created_at'          => $now,
                'updated_at'          => $now,
            ];
        }

        if (!empty($rows)) {
            $record->items()->insert($rows);
        }
    }
}
