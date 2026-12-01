<?php

namespace App\Http\Requests\Smki;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFr042RekomendasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'no_dokumen'                  => 'nullable|string|max:100|unique:smki_fr042_rekomendasis,no_dokumen',
            'no_revisi'                   => 'nullable|string|max:50',
            'tanggal_terbit'              => 'nullable|date',
            'aplikasi_id'                 => 'nullable|integer|exists:aset_sistem_informasi,id',
            'nama_instansi'               => 'nullable|string|max:255',
            'nama_aplikasi'               => 'required|string|max:255',
            'pic'                         => 'nullable|string|max:150',
            'jabatan'                     => 'nullable|string|max:150',
            'tanggal_penilaian'           => 'nullable|date',
            'status'                      => ['nullable', 'string', Rule::in(['Selesai', 'Dalam Proses', 'Menunggu', 'Draft'])],
            'items'                       => 'required|array|min:1',
            'items.*.kode_kategori'       => 'required|string|max:5',
            'items.*.nama_kategori'       => 'required|string|max:255',
            'items.*.no_item'             => 'required|integer|min:1',
            'items.*.urutan'              => 'nullable|integer|min:1',
            'items.*.rekomendasi'         => 'required|string',
            'items.*.checklist_penerapan' => ['required', 'string', Rule::in(['Done', 'Not Done', 'N/A'])],
            'items.*.evidence'            => 'nullable|string',
        ];
    }

    public function messages(): array
    {
        return [
            'nama_aplikasi.required' => 'Nama Aplikasi wajib diisi.',
            'items.required'         => 'Checklist rekomendasi minimal 1 item.',
        ];
    }
}
