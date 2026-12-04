<?php

namespace App\Http\Requests\Smki;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDaftarKriptografiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'no_dokumen'              => 'nullable|string|max:100|unique:smki_daftar_kriptografis,no_dokumen',
            'kategori_dokumen'        => 'nullable|string|max:100',
            'versi'                   => 'nullable|string|max:30',
            'tanggal_berlaku_efektif' => 'nullable|date',
            'terakhir_update'         => 'nullable|date',
            'disusun_oleh'            => 'nullable|string|max:150',
            'diperiksa_oleh'          => 'nullable|string|max:150',
            'status'                  => ['nullable', 'string', Rule::in(['Aktif', 'Draft', 'Arsip'])],
            'items'                   => 'required|array|min:1',
            'items.*.urutan'          => 'nullable|integer|min:1',
            'items.*.enkripsi'        => 'required|string|max:150',
            'items.*.tempat_diterapkan' => 'required|string|max:255',
            'items.*.algoritma_enkripsi' => 'nullable|string|max:150',
            'items.*.key_management'  => 'nullable|string|max:150',
            'items.*.pemegang_kunci'  => 'nullable|string|max:150',
            'items.*.penerbit'        => 'nullable|string|max:150',
        ];
    }

    public function messages(): array
    {
        return [
            'items.required'                   => 'Minimal 1 baris data kriptografi wajib diisi.',
            'items.*.enkripsi.required'        => 'Kolom Enkripsi wajib diisi.',
            'items.*.tempat_diterapkan.required' => 'Kolom Tempat Diterapkan wajib diisi.',
        ];
    }
}
