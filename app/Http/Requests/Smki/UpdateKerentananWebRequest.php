<?php

namespace App\Http\Requests\Smki;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKerentananWebRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('kerentanan_web') ?? $this->route('id');

        return [
            'no_dokumen'           => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('smki_kerentanan_webs', 'no_dokumen')->ignore($id),
            ],
            'no_revisi'            => 'nullable|string|max:50',
            'tanggal_terbit'       => 'nullable|date',
            'aplikasi_id'          => 'nullable|integer|exists:aset_sistem_informasi,id',
            'nama_instansi'        => 'nullable|string|max:255',
            'nama_aplikasi'        => 'required|string|max:255',
            'pic'                  => 'nullable|string|max:150',
            'jabatan'              => 'nullable|string|max:150',
            'tanggal_penilaian'    => 'nullable|date',
            'status'               => ['nullable', 'string', Rule::in(['Selesai', 'Dalam Proses', 'Menunggu', 'Draft'])],
            'kota'                 => 'nullable|string|max:100',
            'tanggal_pengesahan'   => 'nullable|date',
            'nama_penilai'         => 'nullable|string|max:150',
            'nip_penilai'          => 'nullable|string|max:50',
            'jabatan_penilai'      => 'nullable|string|max:150',
            'items'                => 'nullable|array|min:1',
            'items.*.id'           => 'nullable|integer',
            'items.*.no_kategori'  => 'required_with:items|integer|min:1|max:20',
            'items.*.jenis_kerentanan' => 'required_with:items|string|max:255',
            'items.*.sub_kategori' => 'nullable|string|max:255',
            'items.*.urutan'       => 'nullable|integer|min:1',
            'items.*.status_checkbox' => ['required_with:items', 'string', Rule::in(['Done', 'Not Done', 'N/A'])],
            'items.*.aktivitas'    => 'required_with:items|string',
            'items.*.keterangan'   => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'nama_aplikasi.required' => 'Nama Aplikasi wajib diisi.',
        ];
    }
}
