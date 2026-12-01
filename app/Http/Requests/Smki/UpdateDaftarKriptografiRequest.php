<?php

namespace App\Http\Requests\Smki;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDaftarKriptografiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $id = $this->route('daftar_kriptografi') ?? $this->route('id');

        return [
            'no_dokumen'              => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('smki_daftar_kriptografis', 'no_dokumen')->ignore($id),
            ],
            'kategori_dokumen'        => 'nullable|string|max:100',
            'versi'                   => 'nullable|string|max:30',
            'tanggal_berlaku_efektif' => 'nullable|date',
            'terakhir_update'         => 'nullable|date',
            'disusun_oleh'            => 'nullable|string|max:150',
            'diperiksa_oleh'          => 'nullable|string|max:150',
            'status'                  => ['nullable', 'string', Rule::in(['Aktif', 'Draft', 'Arsip'])],
            'items'                   => 'nullable|array|min:1',
            'items.*.urutan'          => 'nullable|integer|min:1',
            'items.*.enkripsi'        => 'required_with:items|string|max:150',
            'items.*.tempat_diterapkan' => 'required_with:items|string|max:255',
            'items.*.algoritma_enkripsi' => 'nullable|string|max:150',
            'items.*.key_management'  => 'nullable|string|max:150',
            'items.*.pemegang_kunci'  => 'nullable|string|max:150',
            'items.*.penerbit'        => 'nullable|string|max:150',
        ];
    }
}
