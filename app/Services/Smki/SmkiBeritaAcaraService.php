<?php

namespace App\Services\Smki;

use App\Models\BeritaAcara;
use App\Models\DetailMedia;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SmkiBeritaAcaraService
{
    /**
     * Rekomendasi Nomor Dokumen Otomatis.
     */
    public function generateRecommendedDocNo(?string $date = null): string
    {
        $currentYear = $date ? date('Y', strtotime($date)) : date('Y');
        $countThisYear = BeritaAcara::withTrashed()
            ->whereYear('created_at', $currentYear)
            ->count();
        $nextSequence = str_pad($countThisYear + 1, 3, '0', STR_PAD_LEFT);
        return "BA-{$nextSequence}/SMKI/{$currentYear}";
    }

    /**
     * Simpan Berita Acara baru beserta detail media.
     */
    public function createBeritaAcara(array $validated, ?int $bidangId = 3): BeritaAcara
    {
        if (empty($validated['nomor_dokumen'])) {
            $validated['nomor_dokumen'] = $this->generateRecommendedDocNo($validated['tanggal_pelaksanaan'] ?? null);
        }

        $this->resolveUserNames($validated);
        $validated['bidang_id'] = $bidangId ?? 3;

        $mediaItems = $validated['detail_media'] ?? [];
        unset($validated['detail_media']);

        return DB::transaction(function () use ($validated, $mediaItems) {
            $ba = BeritaAcara::create($validated);
            $this->saveDetailMedia($ba->id_ba, $mediaItems);
            return $ba->load(['detailMedia', 'pelaksana', 'diketahui']);
        });
    }

    /**
     * Perbarui data Berita Acara dan daftar rincian media.
     */
    public function updateBeritaAcara(BeritaAcara $ba, array $validated): BeritaAcara
    {
        $this->resolveUserNames($validated);
        $mediaItems = $validated['detail_media'] ?? null;
        unset($validated['detail_media']);

        return DB::transaction(function () use ($ba, $validated, $mediaItems) {
            $ba->update($validated);

            if ($mediaItems !== null) {
                DetailMedia::where('id_pelaksanaan', $ba->id_ba)->delete();
                $this->saveDetailMedia($ba->id_ba, $mediaItems);
            }

            return $ba->load(['detailMedia', 'pelaksana', 'diketahui']);
        });
    }

    /**
     * Resolusi nama user jika ID user disediakan tanpa nama.
     */
    private function resolveUserNames(array &$data): void
    {
        if (!empty($data['id_pelaksana']) && empty($data['nama_pelaksana'])) {
            $data['nama_pelaksana'] = User::find($data['id_pelaksana'])?->name;
        }

        if (!empty($data['id_diketahui']) && empty($data['nama_diketahui'])) {
            $data['nama_diketahui'] = User::find($data['id_diketahui'])?->name;
        }
    }

    /**
     * Menyimpan rincian media items.
     */
    private function saveDetailMedia(int $baId, array $items): void
    {
        $noUrut = 1;
        foreach ($items as $item) {
            $row = $this->buildMediaItemPayload($baId, $noUrut++, $item);
            DetailMedia::create($row);
        }
    }

    private function buildMediaItemPayload(int $baId, int $noUrut, array $item): array
    {
        return [
            'id_pelaksanaan' => $baId,
            'no_urut'        => $noUrut,
            'nama_perangkat' => trim($item['nama_perangkat']),
            'spesifikasi'    => $item['spesifikasi'] ?? null,
            'jenis_media'    => $item['jenis_media'] ?? null,
            'serial_number'  => $item['serial_number'] ?? null,
            'jumlah'         => (int) ($item['jumlah'] ?? 1),
            'satuan'         => $item['satuan'] ?? 'Unit',
            'keterangan'     => $item['keterangan'] ?? null,
        ];
    }
}
