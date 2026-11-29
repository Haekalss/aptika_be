<?php

namespace App\Services\Smki;

use App\Models\SmkiPerubahanIt;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SmkiPerubahanItValidationService
{
    public function validatePayload(Request $request, bool $submit): array
    {
        $maks = (int) config('smki_perubahan_it.lampiran_maks_berkas', 5);
        $maksKb = (int) config('smki_perubahan_it.lampiran_maks_kb', 5120);

        $rules = array_merge($this->aturanFormulir($submit), [
            'aksi_simpan'          => ['nullable', Rule::in(['draft', 'ajukan'])],
            'lampiran'             => ['nullable', 'array', "max:{$maks}"],
            'lampiran.*'           => ['file', "max:{$maksKb}", 'mimes:pdf,docx,xlsx,png,jpg,jpeg'],
            'hapus_lampiran'       => ['nullable', 'array'],
            'hapus_lampiran.*'     => ['integer'],
            'diterima_oleh_id'     => ['nullable', 'integer', Rule::exists('users', 'id')],
            'disetujui_oleh_id'    => ['nullable', 'integer', Rule::exists('users', 'id')],
            'dilaksanakan_oleh_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ]);

        return $request->validate($rules, $this->pesanValidasi(), $this->namaAtribut());
    }

    public function aturanFormulir(bool $submit): array
    {
        $wajib = $submit ? 'required' : 'nullable';

        return [
            'nomor_dokumen'        => ['nullable', 'string', 'max:100'],
            'judul'                => [$wajib, 'string', 'max:255'],
            'unit_kerja_id'        => [$wajib, 'integer', Rule::exists('master_unit_kerja', 'id_unit_kerja')],
            'perangkat_daerah'     => [$wajib, 'string', 'max:255'],
            'nomor_surat_kontak'   => ['nullable', 'string', 'max:255'],
            'jenis_perubahan'      => [$wajib, Rule::in(array_keys(SmkiPerubahanIt::JENIS_PERUBAHAN))],
            'perubahan_diharapkan' => [$wajib, 'string', 'max:5000'],
            'latar_belakang'       => [$wajib, 'string', 'max:5000'],
            'rincian_perubahan'    => [$wajib, 'string', 'max:5000'],
            'tingkat_risiko'       => [$wajib, Rule::in(array_keys(SmkiPerubahanIt::TINGKAT_RISIKO))],
            'keterangan_risiko'    => ['nullable', 'string', 'max:5000'],
            'solusi_diharapkan'    => ['nullable', 'string', 'max:5000'],
            'risiko_perubahan'     => ['nullable', 'string', 'max:5000'],
            'alternatif_perubahan' => ['nullable', 'string', 'max:5000'],
            'estimasi_biaya'       => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'tanggal_perubahan'    => ['nullable', 'date'],
            'jam_mulai'            => ['nullable', 'date_format:H:i,H:i:s'],
            'jam_selesai'          => ['nullable', 'date_format:H:i,H:i:s'],
        ];
    }

    public function pesanValidasi(): array
    {
        return [
            'required'        => ':attribute wajib diisi.',
            'string'          => ':attribute harus berupa teks.',
            'in'              => ':attribute tidak valid.',
            'date'            => ':attribute bukan tanggal yang valid.',
            'before_or_equal' => ':attribute tidak boleh melebihi hari ini.',
            'max.string'      => ':attribute maksimal :max karakter.',
            'max.array'       => ':attribute maksimal :max berkas.',
            'max.file'        => ':attribute maksimal :max KB per berkas.',
            'file'            => ':attribute harus berupa berkas.',
            'mimes'           => ':attribute harus berformat: :values.',
            'numeric'         => ':attribute harus berupa angka.',
            'integer'         => ':attribute tidak valid.',
            'min.numeric'     => ':attribute tidak boleh kurang dari :min.',
            'date_format'     => ':attribute harus berformat jam yang valid (JJ:MM).',
            'exists'          => ':attribute tidak ditemukan.',
            'uploaded'        => ':attribute gagal diunggah.',
        ];
    }

    public function namaAtribut(): array
    {
        return [
            'nomor_dokumen'        => 'Nomor Dokumen',
            'judul'                => 'Judul Perubahan',
            'unit_kerja_id'        => 'Unit Kerja',
            'perangkat_daerah'     => 'Perangkat Daerah',
            'nomor_surat_kontak'   => 'Nomor Surat / Contact Person',
            'jenis_perubahan'      => 'Jenis Perubahan',
            'perubahan_diharapkan' => 'Perubahan yang Diharapkan',
            'latar_belakang'       => 'Latar Belakang Perubahan',
            'rincian_perubahan'    => 'Rincian Perubahan',
            'tingkat_risiko'       => 'Kriteria Risiko',
            'keterangan_risiko'    => 'Keterangan Risiko',
            'solusi_diharapkan'    => 'Solusi yang Diharapkan',
            'risiko_perubahan'     => 'Risiko Perubahan',
            'alternatif_perubahan' => 'Alternatif Perubahan',
            'estimasi_biaya'       => 'Biaya Perubahan',
            'tanggal_perubahan'    => 'Tanggal Perubahan',
            'jam_mulai'            => 'Jam mulai',
            'jam_selesai'          => 'Jam selesai',
            'lampiran'             => 'Lampiran',
            'lampiran.*'           => 'Lampiran',
            'catatan'              => 'Catatan',
            'tanggal_pelaksanaan'  => 'Tanggal pelaksanaan',
            'diterima_oleh_id'     => 'Koordinator Agen',
            'disetujui_oleh_id'    => 'Penanggung Jawab Perangkat',
            'dilaksanakan_oleh_id' => 'Agen',
        ];
    }
}
