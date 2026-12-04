<?php

namespace App\Services\Smki;

use App\Models\SmkiKonfigurasiItem;
use App\Models\SmkiPemantauan;
use App\Models\SmkiPemantauanObjek;
use App\Models\User;
use App\Services\Smki\Concerns\PemantauanKonfigurasiSerializerTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Logic bisnis FR-048 — Pemantauan Manajemen Konfigurasi. */
class SmkiPemantauanKonfigurasiService
{
    use PemantauanKonfigurasiSerializerTrait;

    public static function createDraft(User $user): SmkiPemantauan
    {
        return DB::transaction(function () use ($user) {
            $p = SmkiPemantauan::create([
                'tanggal_pemantauan' => now()->toDateString(),
                'periode' => (int) ceil((int) now()->month / 3),
                'jenis_konfigurasi_id' => null,
                'status' => 'draft',
                'pelaksana_id' => $user->id,
            ]);
            $p->riwayat()->create([
                'pelaku_id' => $user->id,
                'pelaku_nama' => $user->name,
                'aksi' => 'dibuat',
                'siklus' => 1,
                'hasil' => null,
                'catatan' => null,
                'snapshot' => null,
            ]);

            return $p;
        });
    }

    public static function updateIdentifikasi(SmkiPemantauan $p, array $data): SmkiPemantauan
    {
        return DB::transaction(function () use ($p, $data) {
            $p->update([
                'no_formulir' => trim($data['noFormulir']),
                'no_revisi' => trim($data['noRevisi']),
                'tanggal_berlaku' => $data['tanggalBerlaku'],
                'tanggal_pemantauan' => $data['tanggalPemantauan'],
                'periode' => (int) $data['periode'],
                'jenis_konfigurasi_id' => (int) $data['jenisKonfigurasiId'],
                'version' => $p->version + 1,
            ]);

            $existing = $p->objeks()->pluck('objek_id')->all();
            $selected = $data['objekIds'];

            $removed = array_diff($existing, $selected);
            if ($removed) {
                $p->objeks()->whereIn('objek_id', $removed)->delete();
            }

            foreach (array_diff($selected, $existing) as $objekId) {
                self::createObjekWithStandars($p, (int) $objekId);
            }

            return $p->fresh();
        });
    }

    public static function saveKonfigurasi(SmkiPemantauan $p, array $rows): SmkiPemantauan
    {
        return DB::transaction(function () use ($p, $rows) {
            $objeks = $p->objeks()->with('items')->get()->keyBy('objek_id');

            foreach ($objeks as $po) {
                $rowsForObjek = array_values(array_filter($rows, fn ($r) => (int) $r['objekId'] === (int) $po->objek_id));
                self::saveObjekKonfigurasi($po, $rowsForObjek);
            }

            self::rekap($p);
            return $p->fresh();
        });
    }

    public static function periksa(SmkiPemantauan $p): SmkiPemantauan
    {
        return DB::transaction(function () use ($p) {
            $items = $p->objeks()->with('items')->get()->flatMap(fn ($po) => $po->items);

            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Belum ada baris konfigurasi.']);
            }

            foreach ($items as $item) {
                self::validateAndScoreItem($item);
            }

            self::rekap($p);
            return $p->fresh();
        });
    }

    public static function ajukan(SmkiPemantauan $p, array $data, User $actor): SmkiPemantauan
    {
        return DB::transaction(function () use ($p, $data, $actor) {
            $p = SmkiPemantauan::whereKey($p->id)->lockForUpdate()->firstOrFail();

            if (!in_array($p->status, ['draft', 'revisi'], true)) {
                throw ValidationException::withMessages(['status' => 'Pemantauan hanya dapat diajukan pada status Draft / Revisi.']);
            }
            if ($p->pelaksana_id !== $actor->id) {
                throw ValidationException::withMessages(['pelaksana' => 'Anda bukan Pelaksana pemantauan ini.']);
            }

            $admin = User::where('id', $data['adminId'])->where('role', 'admin')->where('is_active', 1)->firstOrFail();
            if ($admin->id === $actor->id) {
                throw ValidationException::withMessages(['adminId' => 'Admin yang dipilih tidak boleh sama dengan Pelaksana.']);
            }

            $items = $p->objeks()->with('items')->get()->flatMap(fn ($po) => $po->items);
            if ($items->isEmpty()) {
                throw ValidationException::withMessages(['items' => 'Belum ada baris konfigurasi.']);
            }
            if ($items->whereNull('kesesuaian')->isNotEmpty()) {
                throw ValidationException::withMessages(['periksa' => 'Periksa kesesuaian terlebih dahulu.']);
            }

            self::assertKeteranganTidakSesuai($items);

            $adaTidakSesuai = $items->where('kesesuaian', 'tidak_sesuai')->isNotEmpty();
            $catatan = trim((string) ($data['catatanTindakLanjut'] ?? ''));
            if ($adaTidakSesuai && $catatan === '') {
                throw ValidationException::withMessages(['catatanTindakLanjut' => 'Catatan Tindak Lanjut wajib diisi karena terdapat baris Tidak Sesuai.']);
            }

            $isResubmit = $p->status === 'revisi';
            if ($isResubmit) {
                $p->siklus += 1;
            }

            $p->fill([
                'admin_id' => $admin->id,
                'catatan_tindak_lanjut' => $catatan,
                'catatan_admin' => null,
                'tanggal_ttd_pelaksana' => now(),
                'tanggal_ttd_admin' => null,
                'ttd_pelaksana_nama' => $actor->name,
                'ttd_pelaksana_jabatan' => $actor->position ?: 'Pengelola Sistem Informasi / SMKI',
                'ttd_admin_nama' => null,
                'ttd_admin_jabatan' => null,
                'status' => 'diajukan',
                'version' => $p->version + 1,
            ])->save();

            $p->riwayat()->create([
                'pelaku_id' => $actor->id,
                'pelaku_nama' => $actor->name,
                'aksi' => $isResubmit ? 'diajukan_ulang' : 'diajukan',
                'siklus' => $p->siklus,
                'hasil' => $p->hasil,
                'catatan' => $catatan !== '' ? $catatan : null,
                'snapshot' => self::snapshot($p),
            ]);

            return $p->fresh();
        });
    }

    public static function selesaikan(SmkiPemantauan $p, User $actor): SmkiPemantauan
    {
        return DB::transaction(function () use ($p, $actor) {
            $p = SmkiPemantauan::whereKey($p->id)->lockForUpdate()->firstOrFail();

            if ($p->status !== 'diajukan') {
                throw ValidationException::withMessages(['status' => 'Pemantauan hanya dapat diselesaikan saat status Menunggu Persetujuan.']);
            }
            if ($p->admin_id !== $actor->id) {
                throw ValidationException::withMessages(['adminId' => 'Hanya Admin yang dipilih yang dapat menyelesaikan pemantauan ini.']);
            }

            $p->update([
                'status' => 'selesai',
                'tanggal_ttd_admin' => now(),
                'ttd_admin_nama' => $actor->name,
                'ttd_admin_jabatan' => $actor->position ?: 'Pengelola Sistem Informasi / SMKI',
                'version' => $p->version + 1,
            ]);

            $p->riwayat()->create([
                'pelaku_id' => $actor->id,
                'pelaku_nama' => $actor->name,
                'aksi' => 'disetujui',
                'siklus' => $p->siklus,
                'hasil' => $p->hasil,
                'catatan' => null,
                'snapshot' => self::snapshot($p),
            ]);

            return $p->fresh();
        });
    }

    public static function kembalikan(SmkiPemantauan $p, string $catatan, User $actor): SmkiPemantauan
    {
        return DB::transaction(function () use ($p, $catatan, $actor) {
            $p = SmkiPemantauan::whereKey($p->id)->lockForUpdate()->firstOrFail();

            if ($p->status !== 'diajukan') {
                throw ValidationException::withMessages(['status' => 'Pemantauan hanya dapat dikembalikan saat status Menunggu Persetujuan.']);
            }
            if ($p->admin_id !== $actor->id) {
                throw ValidationException::withMessages(['adminId' => 'Hanya Admin yang dipilih yang dapat mengembalikan pemantauan ini.']);
            }

            $p->update([
                'status' => 'revisi',
                'catatan_admin' => $catatan,
                'version' => $p->version + 1,
            ]);

            $p->riwayat()->create([
                'pelaku_id' => $actor->id,
                'pelaku_nama' => $actor->name,
                'aksi' => 'dikembalikan',
                'siklus' => $p->siklus,
                'hasil' => $p->hasil,
                'catatan' => $catatan,
                'snapshot' => self::snapshot($p),
            ]);

            return $p->fresh();
        });
    }

    public static function hapusDraft(SmkiPemantauan $p, User $actor): void
    {
        DB::transaction(function () use ($p, $actor) {
            $p = SmkiPemantauan::whereKey($p->id)->lockForUpdate()->firstOrFail();

            if ($p->status !== 'draft') {
                throw ValidationException::withMessages(['status' => 'Hanya pemantauan berstatus Draft yang dapat dihapus.']);
            }
            if ($p->pelaksana_id !== $actor->id) {
                throw ValidationException::withMessages(['pelaksana' => 'Anda bukan Pelaksana pemantauan ini.']);
            }

            $p->delete();
        });
    }

    private static function rekap(SmkiPemantauan $p): void
    {
        $items = SmkiKonfigurasiItem::whereIn('pemantauan_objek_id', $p->objeks()->select('id'))->get();
        $sesuai = $items->where('kesesuaian', 'sesuai')->count();
        $tidak = $items->where('kesesuaian', 'tidak_sesuai')->count();
        $hasil = $items->isEmpty() ? null : ($tidak === 0 ? 'sesuai_seluruhnya' : 'ada_ketidaksesuaian');

        $p->update([
            'jumlah_sesuai' => $sesuai,
            'jumlah_tidak_sesuai' => $tidak,
            'hasil' => $hasil,
            'version' => $p->version + 1,
        ]);
    }

    private static function saveObjekKonfigurasi(SmkiPemantauanObjek $po, array $rowsForObjek): void
    {
        $existing = $po->items->keyBy('id');
        $keptIds = [];

        foreach ($rowsForObjek as $row) {
            $rowId = isset($row['id']) ? (int) $row['id'] : null;
            $payload = [
                'nama_konfigurasi' => trim($row['namaKonfigurasi']),
                'nilai_standar_salinan' => $row['nilaiStandar'] ?? null,
                'nilai_standar_id' => isset($row['nilaiStandarId']) ? (int) $row['nilaiStandarId'] : null,
                'nilai_aktual' => trim($row['nilaiAktual']),
                'kesesuaian' => $row['kesesuaian'] ?? null,
                'is_standar' => (bool) ($row['isStandar'] ?? false),
                'keterangan' => $row['keterangan'] ?? null,
            ];

            $existingItem = $rowId ? $existing->get($rowId) : null;
            self::applyStandarPayload($payload, $existingItem);

            if ($existingItem) {
                $existingItem->update($payload);
                $keptIds[] = $existingItem->id;
                continue;
            }

            $created = $po->items()->create($payload);
            $keptIds[] = $created->id;
        }

        $po->items()->where('is_standar', false)->whereNotIn('id', $keptIds)->delete();
    }

    private static function validateAndScoreItem(SmkiKonfigurasiItem $item): void
    {
        if (trim((string) $item->nama_konfigurasi) === '' || trim((string) $item->nilai_aktual) === '') {
            throw ValidationException::withMessages(['items' => 'Semua baris wajib memiliki Nama Konfigurasi dan Nilai aktual.']);
        }
        if (!$item->is_standar && !$item->kesesuaian) {
            throw ValidationException::withMessages(['items' => 'Tandai Kesesuaian (Sesuai / Tidak Sesuai) pada semua baris tanpa nilai standar.']);
        }
        if ($item->is_standar) {
            $item->kesesuaian = strcasecmp(trim((string) $item->nilai_aktual), trim((string) $item->nilai_standar_salinan)) === 0
                ? 'sesuai'
                : 'tidak_sesuai';
            $item->save();
        }
    }
}
