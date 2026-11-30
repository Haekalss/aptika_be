<?php

namespace App\Http\Requests\Smki;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

abstract class AsetInformasiRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'no_formulir' => 'required|string|max:100',
            'revisi' => 'required|string|max:20',
            'tanggal' => 'required|date',
            'bidang_nama' => 'nullable|string|max:100',
            'klasifikasi_dokumen' => 'nullable|string|max:100',
            'catatan' => 'nullable|string',
            'unit_kerja_details' => 'sometimes|array',
            'unit_kerja_details.*' => 'array',
            'unit_kerja_details.*.nama_aset' => 'required|string|max:255',
            'unit_kerja_details.*.kode_aset' => 'nullable|string|max:100',
            'unit_kerja_details.*.klasifikasi' => 'nullable|string|max:50',
            'unit_kerja_details.*.tahun_pembuatan' => 'nullable|string|max:10',
            'unit_kerja_details.*.tahun_update' => 'nullable|string|max:10',
            'unit_kerja_details.*.deskripsi' => 'nullable|string',
            'unit_kerja_details.*.format_penyimpanan' => 'nullable|string|max:50',
            'unit_kerja_details.*.masa_simpan' => 'nullable|string|max:100',
            'unit_kerja_details.*.lokasi_penyimpanan' => 'nullable|string|max:255',
            'unit_kerja_details.*.pemilik_aset' => 'nullable|string|max:255',
            'unit_kerja_details.*.keterangan' => 'nullable|string',
            'intangible_details' => 'sometimes|array',
            'intangible_details.*' => 'array',
            'intangible_details.*.nama_aset' => 'required|string|max:255',
            'intangible_details.*.kode_aset' => 'nullable|string|max:100',
            'intangible_details.*.layanan' => 'nullable|string|max:255',
            'intangible_details.*.sub_klasifikasi' => 'nullable|string|max:255',
            'intangible_details.*.pemilik_aset' => 'nullable|string|max:255',
            'intangible_details.*.kerahasiaan' => 'sometimes|integer|between:1,3',
            'intangible_details.*.integritas' => 'sometimes|integer|between:1,3',
            'intangible_details.*.ketersediaan' => 'sometimes|integer|between:1,3',
            'intangible_details.*.keterangan' => 'nullable|string|max:50',
        ];
    }

    /**
     * Pertahankan kontrak respons validasi lama: {status, message, errors}.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new ValidationException($validator, response()->json([
            'status' => 'error',
            'message' => 'Validasi gagal',
            'errors' => $validator->errors(),
        ], 422));
    }
}
