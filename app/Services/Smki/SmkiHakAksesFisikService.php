<?php

namespace App\Services\Smki;

use App\Models\Pegawai;
use App\Models\SmkiHakAksesFisik;
use App\Models\SmkiRuanganArea;
use Carbon\Carbon;
use Illuminate\Http\Request;

class SmkiHakAksesFisikService
{
    public function rules(bool $isUpdate = false): array
    {
        return [
            'nomor_dokumen'          => ($isUpdate ? 'required' : 'nullable') . '|string|max:100',
            'tanggal_pengajuan'      => 'required|date',
            'pegawai_id'             => 'nullable|exists:pegawai,id',
            'nama_pemohon'           => 'required|string|max:150',
            'nip'                    => 'nullable|string|max:50',
            'jabatan'                => 'nullable|string|max:100',
            'unit_kerja'             => 'nullable|string|max:150',
            'no_handphone'           => 'nullable|string|max:50',
            'email'                  => 'nullable|email|max:100',
            'jenis_permintaan'       => 'nullable|string|in:Pendaftaran,Penutupan',
            'sifat_akses'            => 'nullable|string|in:Permanen,Sementara',
            'waktu_akses'            => 'nullable|string|max:100',
            'waktu_akses_lainnya'    => 'nullable|string|max:255',
            'berlaku_sampai'         => 'nullable|date',
            'ruangan_akses'          => 'nullable|array',
            'keperluan_alasan'       => 'nullable|array',
            'keperluan_lainnya'      => 'nullable|string',
            'status_pengajuan'       => 'nullable|string|in:Pending,Approved,Rejected',
            'catatan'                => 'nullable|string',
            'pemohon_nama'           => 'nullable|string|max:150',
            'pemohon_nip'            => 'nullable|string|max:50',
            'atasan_nama'            => 'nullable|string|max:150',
            'atasan_nip'             => 'nullable|string|max:50',
            'penanggung_jawab_nama'  => 'nullable|string|max:150',
            'penanggung_jawab_nip'   => 'nullable|string|max:50',
            'agen_nama'              => 'nullable|string|max:150',
            'agen_nip'               => 'nullable|string|max:50',
            'header_no_dokumen'      => 'nullable|string|max:100',
            'header_no_revisi'       => 'nullable|string|max:20',
            'header_tanggal_berlaku' => 'nullable|date',
        ];
    }

    public function getFilteredList(Request $request): array
    {
        $query = SmkiHakAksesFisik::query()->where('is_deleted', false);

        if ($request->filled('search')) {
            $search = trim($request->query('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nama_pemohon', 'like', "%{$search}%")
                    ->orWhere('nomor_dokumen', 'like', "%{$search}%")
                    ->orWhere('unit_kerja', 'like', "%{$search}%")
                    ->orWhere('jabatan', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($request->filled('jenis_permintaan')) {
            $query->where('jenis_permintaan', $request->query('jenis_permintaan'));
        }
        if ($request->filled('sifat_akses')) {
            $query->where('sifat_akses', $request->query('sifat_akses'));
        }
        if ($request->filled('status')) {
            $query->where('status_pengajuan', $request->query('status'));
        }

        $perPage = max(1, min(100, (int) $request->query('per_page', 10)));
        $paginated = $query->orderByDesc('id')->paginate($perPage);

        return [
            'stats' => [
                'total'    => SmkiHakAksesFisik::where('is_deleted', false)->count(),
                'hari_ini' => SmkiHakAksesFisik::where('is_deleted', false)->whereDate('created_at', Carbon::today())->count(),
                'dihapus'  => SmkiHakAksesFisik::where('is_deleted', true)->count(),
            ],
            'data' => $paginated->items(),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ],
        ];
    }

    public function getLookupData(): array
    {
        $pegawais = Pegawai::orderBy('nama', 'asc')->get(['id', 'nama', 'nip', 'jabatan', 'pangkat', 'role']);
        $ruanganList = SmkiRuanganArea::orderBy('id', 'asc')->get(['id', 'kode_ruangan', 'nama_ruangan', 'deskripsi_area']);

        if ($ruanganList->isEmpty()) {
            $ruanganList = collect([
                ['nama_ruangan' => 'Data Center'],
                ['nama_ruangan' => 'Ruang NOC'],
                ['nama_ruangan' => 'UPS'],
                ['nama_ruangan' => 'Akses Genset Gedung'],
                ['nama_ruangan' => 'Pintu Utama'],
                ['nama_ruangan' => 'Ruang SOC'],
                ['nama_ruangan' => 'Akses Genset DC'],
            ]);
        }

        $currentYear = date('Y');
        $count = SmkiHakAksesFisik::whereYear('created_at', $currentYear)->count() + 1;

        return [
            'pegawai' => $pegawais,
            'ruangan' => $ruanganList,
            'keperluan_options' => ['Instansi', 'Monitoring', 'Perawatan', 'Lainnya'],
            'default_header' => [
                'no_dokumen'      => 'FR-019//KOM.03.05/SANDIKAMI',
                'no_revisi'       => '1.1',
                'tanggal_berlaku' => '2022-07-07',
            ],
            'next_nomor_dokumen' => sprintf('FR-019/KOM/%s/%04d', $currentYear, $count),
        ];
    }

    public function createSubmission(array $validated, $user): SmkiHakAksesFisik
    {
        if (empty($validated['nomor_dokumen'])) {
            $year = date('Y');
            $count = SmkiHakAksesFisik::whereYear('created_at', $year)->count() + 1;
            $validated['nomor_dokumen'] = sprintf('FR-019/KOM/%s/%04d', $year, $count);
        }

        $validated['header_no_dokumen'] = $validated['header_no_dokumen'] ?: 'FR-019//KOM.03.05/SANDIKAMI';
        $validated['header_no_revisi'] = $validated['header_no_revisi'] ?: '1.1';
        $validated['header_tanggal_berlaku'] = $validated['header_tanggal_berlaku'] ?: '2022-07-07';
        $validated['pemohon_nama'] = $validated['pemohon_nama'] ?: $validated['nama_pemohon'];
        $validated['pemohon_nip'] = $validated['pemohon_nip'] ?: ($validated['nip'] ?? null);
        $validated['user_id'] = $user?->id;
        $validated['bidang_id'] = $user?->bidang_id ?: 3;

        return SmkiHakAksesFisik::create($validated);
    }

    public function resolveFormForExport(Request $request): ?SmkiHakAksesFisik
    {
        $id = $request->query('id');
        $form = $id
            ? SmkiHakAksesFisik::findOrFail($id)
            : SmkiHakAksesFisik::where('is_deleted', false)->latest('id')->first();

        if (!$form) {
            return null;
        }

        if ($request->filled('no_dokumen')) {
            $form->header_no_dokumen = $request->query('no_dokumen');
        }
        if ($request->filled('no_revisi')) {
            $form->header_no_revisi = $request->query('no_revisi');
        }
        if ($request->filled('tanggal_berlaku')) {
            $form->header_tanggal_berlaku = $request->query('tanggal_berlaku');
        }

        return $form;
    }
}
