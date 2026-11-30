<?php

namespace App\Services\Smki;

use App\Models\MasterUnitKerja;
use App\Models\SmkiPerubahanIt;
use App\Models\User;
use App\Support\SmkiPerubahanItAkses as Akses;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class SmkiPerubahanItService
{
    public const DISK = 'local';

    public function __construct(
        private SmkiPerubahanItValidationService $validation
    ) {
    }

    public function queryTerlihat($user)
    {
        $query = SmkiPerubahanIt::query();
        if (!Akses::terapkan() || Akses::isAdmin($user)) {
            return $query;
        }
        return $query->where(function ($q) use ($user) {
            $q->where('status', '!=', SmkiPerubahanIt::STATUS_DRAFT)
                ->orWhere('created_by', $user?->id);
        });
    }

    public function pastikanTerlihat(SmkiPerubahanIt $item, $user): void
    {
        if (Akses::terapkan() && $item->status === SmkiPerubahanIt::STATUS_DRAFT && !Akses::pemilik($item, $user)) {
            abort(404, 'Data perubahan TI tidak ditemukan.');
        }
    }

    public function pastikan(bool $kondisi, string $pesan, int $kode = 403): void
    {
        if (!$kondisi) {
            abort($kode, $pesan);
        }
    }

    public function hitungStatistik($user): array
    {
        $hitung = $this->queryTerlihat($user)
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status');

        $stats = ['total' => (int) $hitung->sum()];
        foreach (array_keys(SmkiPerubahanIt::STATUS_LABEL) as $status) {
            $stats[$status] = (int) ($hitung[$status] ?? 0);
        }
        return $stats;
    }

    public function applyIndexFilters($query, Request $request): void
    {
        if ($request->filled('search')) {
            $this->applySearch($query, trim($request->input('search')));
        }
        if ($request->filled('unit_kerja_id')) {
            $query->where('unit_kerja_id', $request->input('unit_kerja_id'));
        }
        if ($request->filled('status') && array_key_exists($request->input('status'), SmkiPerubahanIt::STATUS_LABEL)) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('jenis_perubahan') && array_key_exists($request->input('jenis_perubahan'), SmkiPerubahanIt::JENIS_PERUBAHAN)) {
            $query->where('jenis_perubahan', $request->input('jenis_perubahan'));
        }
        if ($request->filled('tingkat_risiko') && array_key_exists($request->input('tingkat_risiko'), SmkiPerubahanIt::TINGKAT_RISIKO)) {
            $query->where('tingkat_risiko', $request->input('tingkat_risiko'));
        }
    }

    private function applySearch($query, string $search): void
    {
        $nameCol = SmkiPerubahanIt::UNIT_NAME_COLUMN;
        $rfcPad = preg_match('/^(?:fr-?015\/?)?0*(\d+)$/i', $search, $m)
            ? '%/' . str_pad($m[1], 3, '0', STR_PAD_LEFT)
            : null;

        $query->where(function ($q) use ($search, $nameCol, $rfcPad) {
            $q->where('no_rfc', 'like', "%{$search}%")
                ->orWhere('nomor_dokumen', 'like', "%{$search}%")
                ->orWhere('judul', 'like', "%{$search}%")
                ->orWhere('pemohon', 'like', "%{$search}%")
                ->orWhere('perangkat_daerah', 'like', "%{$search}%")
                ->orWhere('nomor_surat_kontak', 'like', "%{$search}%")
                ->orWhereHas('unitKerja', fn ($u) => $u->where($nameCol, 'like', "%{$search}%"));

            if ($rfcPad !== null) {
                $q->orWhere('no_rfc', 'like', $rfcPad);
            }
        });
    }

    public function dataPengesah(array $validated): array
    {
        $out = [];
        foreach (['diterima_oleh', 'disetujui_oleh', 'dilaksanakan_oleh'] as $p) {
            if (!array_key_exists("{$p}_id", $validated)) {
                continue;
            }
            $id = $validated["{$p}_id"];
            $out["{$p}_id"] = $id ?: null;
            $out["{$p}_nama"] = $id ? User::whereKey($id)->value('name') : null;
        }
        return $out;
    }

    public function buatDenganRfc(array $data): SmkiPerubahanIt
    {
        for ($percobaan = 1; $percobaan <= 5; $percobaan++) {
            $created = $this->tryCreateRfc($data, $percobaan === 5);
            if ($created !== null) {
                return $created;
            }
        }
        throw new RuntimeException('Gagal membuat No. RFC.');
    }

    private function tryCreateRfc(array $data, bool $rethrow): ?SmkiPerubahanIt
    {
        $prefix = 'FR-015/';
        $terakhir = SmkiPerubahanIt::where('no_rfc', 'like', $prefix . '%')
            ->orderByRaw('CAST(SUBSTRING(no_rfc, ?) AS UNSIGNED) DESC', [strlen($prefix) + 1])
            ->lockForUpdate()
            ->value('no_rfc');

        $urut = $terakhir ? ((int) substr($terakhir, strlen($prefix))) + 1 : 1;

        try {
            return SmkiPerubahanIt::create(array_merge($data, [
                'no_rfc'  => $prefix . str_pad((string) $urut, 3, '0', STR_PAD_LEFT),
                'tanggal' => now()->toDateString(),
            ]));
        } catch (UniqueConstraintViolationException $e) {
            if ($rethrow) {
                throw $e;
            }
            return null;
        }
    }

    public function simpanLampiran(SmkiPerubahanIt $item, array $files, array &$stored): void
    {
        foreach ($files as $file) {
            if (!$file || !$file->isValid()) {
                continue;
            }
            $path = $file->store("smki/perubahan-it/{$item->id}", self::DISK);
            $stored[] = $path;
            $item->lampirans()->create([
                'nama_asli' => $file->getClientOriginalName(),
                'path'      => $path,
                'mime'      => $file->getClientMimeType(),
                'ukuran'    => $file->getSize(),
            ]);
        }
    }

    public function hapusBerkas(array $paths): void
    {
        if (!empty($paths)) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }

    public function terapkanPengajuan(SmkiPerubahanIt $item, $user): void
    {
        $dari = $item->status;
        $item->update([
            'status'               => SmkiPerubahanIt::STATUS_DIAJUKAN,
            'tanggal_diajukan'     => now(),
            'catatan_pengembalian' => null,
        ]);

        $this->catat(
            $item,
            $dari === SmkiPerubahanIt::STATUS_DIKEMBALIKAN ? 'ajukan_ulang' : 'ajukan',
            $dari,
            SmkiPerubahanIt::STATUS_DIAJUKAN,
            null,
            $user
        );
    }

    public function catat(SmkiPerubahanIt $item, string $aksi, ?string $dari, string $ke, ?string $catatan, $user): void
    {
        $item->riwayats()->create([
            'aksi'        => $aksi,
            'status_dari' => $dari,
            'status_ke'   => $ke,
            'catatan'     => $catatan,
            'user_id'     => $user?->id,
            'nama_user'   => $user?->name ?? 'Sistem',
        ]);
    }

    public function executeWorkflowAksi(SmkiPerubahanIt $item, string $aksi, ?string $catatan, array $data, $user): string
    {
        $dari = $item->status;
        $sekarang = now();

        if ($aksi === 'ajukan') {
            Validator::make($item->only(SmkiPerubahanIt::FORM_FIELDS), $this->validation->aturanFormulir(true), $this->validation->pesanValidasi(), $this->validation->namaAtribut())->validate();
            $this->terapkanPengajuan($item, $user);
            return 'Perubahan TI berhasil diajukan!';
        }
        if ($aksi === 'terima') {
            $item->update(['status' => SmkiPerubahanIt::STATUS_DITERIMA, 'diterima_oleh_id' => $user->id, 'diterima_oleh_nama' => $user->name, 'diterima_pada' => $sekarang]);
            $this->catat($item, 'terima', $dari, SmkiPerubahanIt::STATUS_DITERIMA, $catatan, $user);
            return 'Perubahan TI diterima dan menunggu persetujuan.';
        }
        if ($aksi === 'kembalikan') {
            $this->wajibIsi($catatan, 'catatan', 'Catatan pengembalian wajib diisi.');
            $item->update(['status' => SmkiPerubahanIt::STATUS_DIKEMBALIKAN, 'catatan_pengembalian' => $catatan]);
            $this->catat($item, 'kembalikan', $dari, SmkiPerubahanIt::STATUS_DIKEMBALIKAN, $catatan, $user);
            return 'Perubahan TI dikembalikan kepada Pemohon.';
        }
        if ($aksi === 'setujui') {
            $item->update(['status' => SmkiPerubahanIt::STATUS_DISETUJUI, 'disetujui_oleh_id' => $user->id, 'disetujui_oleh_nama' => $user->name, 'disetujui_pada' => $sekarang, 'alasan_penolakan' => null]);
            $this->catat($item, 'setujui', $dari, SmkiPerubahanIt::STATUS_DISETUJUI, $catatan, $user);
            return 'Perubahan TI disetujui dan menunggu pelaksanaan.';
        }
        if ($aksi === 'tolak') {
            $this->wajibIsi($catatan, 'catatan', 'Alasan penolakan wajib diisi.');
            $item->update(['status' => SmkiPerubahanIt::STATUS_DITOLAK, 'alasan_penolakan' => $catatan]);
            $this->catat($item, 'tolak', $dari, SmkiPerubahanIt::STATUS_DITOLAK, $catatan, $user);
            return 'Perubahan TI ditolak.';
        }
        if ($aksi === 'laksanakan') {
            $this->wajibIsi($data['tanggal_pelaksanaan'] ?? null, 'tanggal_pelaksanaan', 'Tanggal pelaksanaan wajib diisi.');
            $this->wajibIsi($catatan, 'catatan', 'Catatan pelaksanaan wajib diisi.');
            $item->update(['status' => SmkiPerubahanIt::STATUS_DILAKSANAKAN, 'dilaksanakan_oleh_id' => $user->id, 'dilaksanakan_oleh_nama' => $user->name, 'dilaksanakan_pada' => $sekarang, 'tanggal_pelaksanaan' => $data['tanggal_pelaksanaan'], 'catatan_pelaksanaan' => $catatan]);
            $this->catat($item, 'laksanakan', $dari, SmkiPerubahanIt::STATUS_DILAKSANAKAN, $catatan, $user);
            return 'Perubahan TI ditandai telah dilaksanakan.';
        }

        $this->wajibIsi($catatan, 'catatan', 'Catatan pelaksanaan wajib diisi.');
        $item->update(['catatan_pelaksanaan' => $catatan]);
        $this->catat($item, 'catatan_pelaksanaan', $dari, $dari, $catatan, $user);
        return 'Catatan pelaksanaan disimpan. Status tetap Disetujui.';
    }

    private function wajibIsi($nilai, string $field, string $pesan): void
    {
        if ($nilai === null || $nilai === '') {
            throw ValidationException::withMessages([$field => [$pesan]]);
        }
    }

    public function getLookupData(Request $request): array
    {
        $nameCol = SmkiPerubahanIt::UNIT_NAME_COLUMN;
        $unitQuery = MasterUnitKerja::query();
        if ($request->input('scope') !== 'all') {
            $unitQuery->whereIn('id_unit_kerja', SmkiPerubahanIt::query()->whereNotNull('unit_kerja_id')->select('unit_kerja_id'));
        }

        $data = [
            'unit_kerja'       => $unitQuery->orderBy($nameCol)->get(['id_unit_kerja as id', "{$nameCol} as nama"]),
            'perangkat_daerah' => array_values((array) config('smki_perubahan_it.perangkat_daerah', [])),
        ];

        if ($request->input('scope') === 'all') {
            $data['pengguna'] = User::query()
                ->select('users.id', 'users.name as nama')
                ->withExists(['spesimenTte as punya_spesimen'])
                ->orderBy('users.name')
                ->get()
                ->map(fn ($u) => ['id' => $u->id, 'nama' => $u->nama, 'punya_spesimen' => (bool) $u->punya_spesimen])
                ->values();
        }
        return $data;
    }

    public function transform(SmkiPerubahanIt $i, $user): array
    {
        $iso = fn ($v) => $v?->toIso8601String();
        $nameCol = SmkiPerubahanIt::UNIT_NAME_COLUMN;

        return array_merge(
            ['id' => $i->id, 'no_rfc' => $i->no_rfc, 'tanggal' => $i->tanggal?->toDateString()],
            Arr::except($i->only(SmkiPerubahanIt::FORM_FIELDS), ['estimasi_biaya', 'tanggal_perubahan', 'jam_mulai', 'jam_selesai']),
            [
                'pemohon'                => $i->pemohon,
                'unit_kerja'             => $i->unitKerja?->{$nameCol},
                'estimasi_biaya'         => $i->estimasi_biaya !== null ? (float) $i->estimasi_biaya : null,
                'tanggal_perubahan'      => $i->tanggal_perubahan?->toDateString(),
                'jam_mulai'              => $i->jam_mulai ? substr($i->jam_mulai, 0, 5) : null,
                'jam_selesai'            => $i->jam_selesai ? substr($i->jam_selesai, 0, 5) : null,
                'status'                 => $i->status,
                'status_label'           => SmkiPerubahanIt::STATUS_LABEL[$i->status] ?? $i->status,
                'jenis_perubahan_label'  => SmkiPerubahanIt::JENIS_PERUBAHAN[$i->jenis_perubahan] ?? null,
                'tingkat_risiko_label'   => SmkiPerubahanIt::TINGKAT_RISIKO[$i->tingkat_risiko] ?? null,
                'tanggal_diajukan'       => $iso($i->tanggal_diajukan),
                'catatan_pengembalian'   => $i->catatan_pengembalian,
                'diterima_oleh_id'       => $i->diterima_oleh_id,
                'diterima_oleh_nama'     => $i->diterima_oleh_nama,
                'diterima_pada'          => $iso($i->diterima_pada),
                'disetujui_oleh_id'      => $i->disetujui_oleh_id,
                'disetujui_oleh_nama'    => $i->disetujui_oleh_nama,
                'disetujui_pada'         => $iso($i->disetujui_pada),
                'alasan_penolakan'       => $i->alasan_penolakan,
                'dilaksanakan_oleh_id'   => $i->dilaksanakan_oleh_id,
                'dilaksanakan_oleh_nama' => $i->dilaksanakan_oleh_nama,
                'dilaksanakan_pada'      => $iso($i->dilaksanakan_pada),
                'tanggal_pelaksanaan'    => $i->tanggal_pelaksanaan?->toDateString(),
                'catatan_pelaksanaan'    => $i->catatan_pelaksanaan,
                'created_by'             => $i->created_by,
                'created_at'             => $iso($i->created_at),
                'updated_at'             => $iso($i->updated_at),
                'izin'                   => Akses::izin($i, $user),
                'lampiran'               => $i->lampirans->map(fn ($l) => ['id' => $l->id, 'nama_asli' => $l->nama_asli, 'mime' => $l->mime, 'ukuran' => (int) $l->ukuran])->values(),
                'riwayat'                => $i->riwayats->map(fn ($r) => ['id' => $r->id, 'aksi' => $r->aksi, 'status_dari' => $r->status_dari, 'status_ke' => $r->status_ke, 'catatan' => $r->catatan, 'nama_user' => $r->nama_user, 'waktu' => $iso($r->created_at)])->values(),
            ]
        );
    }
}
