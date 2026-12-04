<?php

namespace App\Services\Smki\AsetInformasi;

use App\Models\SmkiAsetInformasiIntangible;
use App\Models\SmkiAsetInformasiUnitKerja;
use App\Models\SmkiFormulirAsetInformasi;
use Illuminate\Support\Facades\DB;

class AsetInformasiWriterService
{
    public function create(array $data): SmkiFormulirAsetInformasi
    {
        return DB::transaction(function () use ($data) {
            $user = auth()->user();

            $formulir = SmkiFormulirAsetInformasi::create([
                'no_formulir' => $data['no_formulir'] ?? 'FR-028-SMKI',
                'revisi' => $data['revisi'] ?? '0',
                'tanggal' => $data['tanggal'],
                'bidang_nama' => $data['bidang_nama'] ?? 'Bidang APTIKA',
                'klasifikasi_dokumen' => $data['klasifikasi_dokumen'] ?? 'Dokumen Terbatas',
                'bidang_id' => $user?->bidang_id ?? 3,
                'user_id' => $user?->id,
                'catatan' => $data['catatan'] ?? null,
            ]);

            if (array_key_exists('unit_kerja_details', $data)) {
                $this->insertUnitKerja($formulir->id, $data['unit_kerja_details']);
            }

            if (array_key_exists('intangible_details', $data)) {
                $this->insertIntangible($formulir->id, $data['intangible_details']);
            }

            AsetInformasiQueryService::flushStatsCache();

            return $formulir->load(['unitKerjaDetails', 'intangibleDetails']);
        });
    }

    public function update(SmkiFormulirAsetInformasi $formulir, array $data): SmkiFormulirAsetInformasi
    {
        return DB::transaction(function () use ($formulir, $data) {
            $formulir->update([
                'no_formulir' => $data['no_formulir'] ?? $formulir->no_formulir,
                'revisi' => $data['revisi'] ?? $formulir->revisi,
                'tanggal' => $data['tanggal'] ?? $formulir->tanggal,
                'bidang_nama' => $data['bidang_nama'] ?? $formulir->bidang_nama,
                'klasifikasi_dokumen' => $data['klasifikasi_dokumen'] ?? $formulir->klasifikasi_dokumen,
                'catatan' => $data['catatan'] ?? $formulir->catatan,
            ]);

            if (array_key_exists('unit_kerja_details', $data)) {
                SmkiAsetInformasiUnitKerja::where('formulir_id', $formulir->id)->delete();
                $this->insertUnitKerja($formulir->id, $data['unit_kerja_details']);
            }

            if (array_key_exists('intangible_details', $data)) {
                SmkiAsetInformasiIntangible::where('formulir_id', $formulir->id)->delete();
                $this->insertIntangible($formulir->id, $data['intangible_details']);
            }

            AsetInformasiQueryService::flushStatsCache();

            return $formulir->load(['unitKerjaDetails', 'intangibleDetails']);
        });
    }

    public function delete(SmkiFormulirAsetInformasi $formulir): void
    {
        DB::transaction(function () use ($formulir) {
            SmkiAsetInformasiUnitKerja::where('formulir_id', $formulir->id)->delete();
            SmkiAsetInformasiIntangible::where('formulir_id', $formulir->id)->delete();
            $formulir->delete();
            AsetInformasiQueryService::flushStatsCache();
        });
    }

    /**
     * Satu query INSERT untuk seluruh baris Tab 1 (bukan N query per baris).
     */
    private function insertUnitKerja(int $formulirId, array $rows): void
    {
        $now = now();
        $payload = [];

        foreach ($rows as $index => $row) {
            if (empty(trim($row['nama_aset'] ?? ''))) {
                continue;
            }

            $payload[] = [
                'formulir_id' => $formulirId,
                'no_urut' => $index + 1,
                'kode_aset' => $row['kode_aset'] ?? null,
                'nama_aset' => $row['nama_aset'],
                'klasifikasi' => $row['klasifikasi'] ?? 'Internal',
                'tahun_pembuatan' => $row['tahun_pembuatan'] ?? null,
                'tahun_update' => $row['tahun_update'] ?? null,
                'deskripsi' => $row['deskripsi'] ?? null,
                'format_penyimpanan' => $row['format_penyimpanan'] ?? 'Softcopy',
                'masa_simpan' => $row['masa_simpan'] ?? null,
                'lokasi_penyimpanan' => $row['lokasi_penyimpanan'] ?? null,
                'pemilik_aset' => $row['pemilik_aset'] ?? null,
                'keterangan' => $row['keterangan'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($payload !== []) {
            SmkiAsetInformasiUnitKerja::insert($payload);
        }
    }

    /**
     * Satu query INSERT untuk seluruh baris Tab 2 (bukan N query per baris).
     */
    private function insertIntangible(int $formulirId, array $rows): void
    {
        $now = now();
        $payload = [];

        foreach ($rows as $index => $row) {
            if (empty(trim($row['nama_aset'] ?? ''))) {
                continue;
            }

            $c = (int) ($row['kerahasiaan'] ?? 1);
            $i = (int) ($row['integritas'] ?? 1);
            $a = (int) ($row['ketersediaan'] ?? 1);
            $nilai = max($c, $i, $a);

            $payload[] = [
                'formulir_id' => $formulirId,
                'no_urut' => $index + 1,
                'kode_aset' => $row['kode_aset'] ?? ('INT-'.str_pad((string) ($index + 1), 3, '0', STR_PAD_LEFT)),
                'layanan' => $row['layanan'] ?? null,
                'nama_aset' => $row['nama_aset'],
                'sub_klasifikasi' => $row['sub_klasifikasi'] ?? null,
                'pemilik_aset' => $row['pemilik_aset'] ?? null,
                'kerahasiaan' => $c,
                'integritas' => $i,
                'ketersediaan' => $a,
                'nilai' => $nilai,
                'keterangan' => $row['keterangan'] ?? ($nilai >= 3 ? 'Tinggi' : ($nilai === 2 ? 'Sedang' : 'Rendah')),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($payload !== []) {
            SmkiAsetInformasiIntangible::insert($payload);
        }
    }
}
