<?php

namespace App\Services\Smki\Concerns;

use App\Models\SmkiKonfigurasiItem;
use App\Models\SmkiObjek;
use App\Models\SmkiPemantauan;
use App\Models\SmkiPemantauanObjek;
use Illuminate\Validation\ValidationException;

trait PemantauanKonfigurasiSerializerTrait
{
    public static function detailResource(SmkiPemantauan $p): array
    {
        $p->loadMissing(['jenis:id,nama', 'pelaksana:id,name', 'admin:id,name', 'objeks.items', 'riwayat' => fn ($q) => $q->orderBy('id')]);

        return [
            'id' => $p->id,
            'noFormulir' => $p->no_formulir ?? '',
            'noRevisi' => $p->no_revisi,
            'tanggalBerlaku' => optional($p->tanggal_berlaku)->format('Y-m-d'),
            'tanggalPemantauan' => optional($p->tanggal_pemantauan)->format('Y-m-d'),
            'periode' => $p->periode,
            'jenisKonfigurasiId' => $p->jenis_konfigurasi_id ?? 0,
            'jenisKonfigurasiNama' => $p->jenis?->nama ?? '',
            'status' => $p->status,
            'hasil' => $p->hasil,
            'jumlahSesuai' => (int) $p->jumlah_sesuai,
            'jumlahTidakSesuai' => (int) $p->jumlah_tidak_sesuai,
            'catatanTindakLanjut' => $p->catatan_tindak_lanjut ?? '',
            'catatanAdmin' => $p->catatan_admin,
            'pelaksanaId' => $p->pelaksana_id,
            'pelaksanaNama' => $p->pelaksana?->name ?? '',
            'adminId' => $p->admin_id,
            'adminNama' => $p->admin?->name,
            'tanggalTtdPelaksana' => $p->tanggal_ttd_pelaksana?->toISOString(),
            'tanggalTtdAdmin' => $p->tanggal_ttd_admin?->toISOString(),
            'ttdPelaksanaNama' => $p->ttd_pelaksana_nama,
            'ttdPelaksanaJabatan' => $p->ttd_pelaksana_jabatan,
            'ttdAdminNama' => $p->ttd_admin_nama,
            'ttdAdminJabatan' => $p->ttd_admin_jabatan,
            'siklus' => $p->siklus,
            'objekList' => $p->objeks->map(fn (SmkiPemantauanObjek $o) => [
                'id' => $o->id,
                'objekId' => $o->objek_id,
                'objekNama' => $o->objek_nama,
                'items' => $o->items->map(fn (SmkiKonfigurasiItem $i) => [
                    'id' => $i->id,
                    'objekId' => $o->objek_id,
                    'namaKonfigurasi' => $i->nama_konfigurasi,
                    'nilaiAktual' => $i->nilai_aktual ?? '',
                    'nilaiStandar' => $i->nilai_standar_salinan,
                    'nilaiStandarId' => $i->nilai_standar_id,
                    'kesesuaian' => $i->kesesuaian,
                    'isStandar' => (bool) $i->is_standar,
                    'keterangan' => $i->keterangan ?? '',
                ])->values()->all(),
            ])->values()->all(),
            'riwayat' => $p->riwayat->map(fn ($r) => [
                'id' => $r->id,
                'aksi' => $r->aksi,
                'pelaku' => $r->pelaku_nama,
                'siklus' => $r->siklus,
                'waktu' => $r->created_at?->toISOString(),
                'catatan' => $r->catatan,
                'hasil' => $r->hasil,
            ])->values()->all(),
            'createdAt' => $p->created_at?->toISOString(),
            'updatedAt' => $p->updated_at?->toISOString(),
        ];
    }

    public static function listItemResource(SmkiPemantauan $p): array
    {
        $p->loadMissing(['jenis:id,nama', 'pelaksana:id,name', 'admin:id,name', 'objeks']);

        return [
            'id' => $p->id,
            'noFormulir' => $p->no_formulir ?? '',
            'objekRingkas' => $p->objeks->pluck('objek_nama')->implode(', '),
            'tanggalPemantauan' => optional($p->tanggal_pemantauan)->format('Y-m-d'),
            'periode' => $p->periode,
            'jenisKonfigurasiNama' => $p->jenis?->nama ?? '',
            'status' => $p->status,
            'hasil' => $p->hasil,
            'siklus' => $p->siklus,
            'pelaksanaNama' => $p->pelaksana?->name ?? '',
            'adminNama' => $p->admin?->name,
            'updatedAt' => $p->updated_at?->toISOString(),
        ];
    }

    public static function snapshot(SmkiPemantauan $p): array
    {
        $resource = self::detailResource($p);
        return [
            'objekList' => $resource['objekList'],
            'jumlahSesuai' => $resource['jumlahSesuai'],
            'jumlahTidakSesuai' => $resource['jumlahTidakSesuai'],
            'hasil' => $resource['hasil'],
        ];
    }

    private static function createObjekWithStandars(SmkiPemantauan $p, int $objekId): void
    {
        $objek = SmkiObjek::with(['nilaiStandars' => fn ($q) => $q->where('is_active', true)->orderBy('nama_konfigurasi')])
            ->findOrFail($objekId);
        $po = $p->objeks()->create([
            'objek_id' => $objek->id,
            'objek_nama' => $objek->nama,
        ]);
        foreach ($objek->nilaiStandars as $standar) {
            $po->items()->create([
                'nilai_standar_id' => $standar->id,
                'nama_konfigurasi' => $standar->nama_konfigurasi,
                'nilai_standar_salinan' => $standar->nilai_standar,
                'nilai_aktual' => null,
                'kesesuaian' => null,
                'is_standar' => true,
            ]);
        }
    }

    private static function assertKeteranganTidakSesuai($items): void
    {
        foreach ($items as $item) {
            if ($item->kesesuaian === 'tidak_sesuai' && trim((string) $item->keterangan) === '') {
                throw ValidationException::withMessages([
                    'keterangan' => 'Keterangan wajib diisi pada baris Tidak Sesuai: ' . $item->nama_konfigurasi,
                ]);
            }
        }
    }

    private static function applyStandarPayload(array &$payload, ?SmkiKonfigurasiItem $existingItem): void
    {
        if (!$payload['is_standar']) {
            return;
        }
        if (!$existingItem || !$existingItem->is_standar) {
            throw ValidationException::withMessages([
                'items' => 'Baris standar tidak bisa dibuat/dihapus manual.',
            ]);
        }
        $payload['nama_konfigurasi'] = $existingItem->nama_konfigurasi;
        $payload['nilai_standar_salinan'] = $existingItem->nilai_standar_salinan;
        $payload['nilai_standar_id'] = $existingItem->nilai_standar_id;
    }
}
