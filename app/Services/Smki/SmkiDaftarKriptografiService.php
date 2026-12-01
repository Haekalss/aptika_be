<?php

namespace App\Services\Smki;

use App\Models\Pegawai;
use App\Models\SmkiDaftarKriptografi;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SmkiDaftarKriptografiService
{
    public function generateSuggestedNoDokumen(): string
    {
        $nextNum = (SmkiDaftarKriptografi::withTrashed()->max('id') ?: 0) + 1;
        do {
            $suggested = 'DKR-' . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
            $nextNum++;
        } while (SmkiDaftarKriptografi::withTrashed()->where('no_dokumen', $suggested)->exists());

        return $suggested;
    }

    public function getLookupData(): array
    {
        $pegawais = Pegawai::query()
            ->select('id', 'nama', 'nip', 'jabatan')
            ->orderBy('nama', 'asc')
            ->get();

        return [
            'pegawais'             => $pegawais,
            'suggested_no_dokumen' => $this->generateSuggestedNoDokumen(),
            'status_options'       => ['Aktif', 'Draft', 'Arsip'],
            'algoritma_options'    => ['Simetris', 'Asimetris', 'Hashing', 'Hybrid'],
            'default_items'        => [
                [
                    'urutan'             => 1,
                    'enkripsi'           => 'SHA-256',
                    'tempat_diterapkan'  => 'Pada semua domain *.jabarprov.go.id',
                    'algoritma_enkripsi' => 'Simetris',
                    'key_management'     => 'Config File',
                    'pemegang_kunci'     => 'Sandiman',
                    'penerbit'           => 'DigiCert',
                ],
            ],
        ];
    }

    public function createRecord(array $validated, ?User $user): SmkiDaftarKriptografi
    {
        return DB::transaction(function () use ($validated, $user) {
            $noDokumen = !empty($validated['no_dokumen'])
                ? $validated['no_dokumen']
                : $this->generateSuggestedNoDokumen();

            $record = SmkiDaftarKriptografi::create([
                'no_dokumen'              => $noDokumen,
                'kategori_dokumen'        => $validated['kategori_dokumen'] ?? 'Internal',
                'versi'                   => $validated['versi'] ?? '1.0',
                'tanggal_berlaku_efektif' => $validated['tanggal_berlaku_efektif'] ?? now()->toDateString(),
                'terakhir_update'         => $validated['terakhir_update'] ?? now()->toDateString(),
                'disusun_oleh'            => $validated['disusun_oleh'] ?? 'Tim SMKI',
                'diperiksa_oleh'          => $validated['diperiksa_oleh'] ?? 'Sekretaris SMKI',
                'status'                  => $validated['status'] ?? 'Aktif',
                'bidang_id'               => $user?->bidang_id,
                'user_id'                 => $user?->id,
            ]);

            $this->syncItems($record, $validated['items']);
            $record->load('items');

            return $record;
        });
    }

    public function updateRecord(SmkiDaftarKriptografi $record, array $validated): SmkiDaftarKriptografi
    {
        return DB::transaction(function () use ($record, $validated) {
            $record->update([
                'no_dokumen'              => $validated['no_dokumen'] ?? $record->no_dokumen,
                'kategori_dokumen'        => $validated['kategori_dokumen'] ?? $record->kategori_dokumen,
                'versi'                   => $validated['versi'] ?? $record->versi,
                'tanggal_berlaku_efektif' => array_key_exists('tanggal_berlaku_efektif', $validated) ? $validated['tanggal_berlaku_efektif'] : $record->tanggal_berlaku_efektif,
                'terakhir_update'         => array_key_exists('terakhir_update', $validated) ? $validated['terakhir_update'] : now()->toDateString(),
                'disusun_oleh'            => array_key_exists('disusun_oleh', $validated) ? $validated['disusun_oleh'] : $record->disusun_oleh,
                'diperiksa_oleh'          => array_key_exists('diperiksa_oleh', $validated) ? $validated['diperiksa_oleh'] : $record->diperiksa_oleh,
                'status'                  => $validated['status'] ?? $record->status,
            ]);

            if (isset($validated['items'])) {
                $this->syncItems($record, $validated['items']);
            }

            $record->load('items');

            return $record;
        });
    }

    private function syncItems(SmkiDaftarKriptografi $record, array $itemsData): void
    {
        $record->items()->delete();
        $rows = [];
        $now = now();

        foreach ($itemsData as $idx => $item) {
            $rows[] = [
                'daftar_kriptografi_id' => $record->id,
                'urutan'                => $item['urutan'] ?? ($idx + 1),
                'enkripsi'              => $item['enkripsi'],
                'tempat_diterapkan'     => $item['tempat_diterapkan'],
                'algoritma_enkripsi'    => $item['algoritma_enkripsi'] ?? null,
                'key_management'        => $item['key_management'] ?? null,
                'pemegang_kunci'        => $item['pemegang_kunci'] ?? null,
                'penerbit'              => $item['penerbit'] ?? null,
                'created_at'            => $now,
                'updated_at'            => $now,
            ];
        }

        if (!empty($rows)) {
            $record->items()->insert($rows);
        }
    }
}
