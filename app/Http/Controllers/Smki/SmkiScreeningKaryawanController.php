<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\ScreeningKaryawan;
use App\Services\Smki\SmkiScreeningKaryawanService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SmkiScreeningKaryawanController extends Controller
{
    public function __construct(
        private SmkiScreeningKaryawanService $service
    ) {
    }

    public function index(Request $request)
    {
        $result = $this->service->getFilteredList($request);

        return response()->json([
            'success'  => true,
            'data'     => $result['data'],
            'stats'    => $result['stats'],
            'metadata' => $result['metadata'],
            'meta'     => $result['meta'],
        ]);
    }

    public function lookup()
    {
        return response()->json([
            'success' => true,
            'data'    => $this->service->getLookupData(),
        ]);
    }

    public function show($id)
    {
        $screening = ScreeningKaryawan::with(['jabatan', 'bidang', 'details.item'])->find($id);
        if (!$screening) {
            return response()->json([
                'success' => false,
                'message' => 'Data screening tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success'  => true,
            'data'     => $screening,
            'metadata' => [
                'no_dokumen'      => 'FR-012/KOM.03.05/SANDIKAMI/',
                'no_revisi'       => '1.1',
                'tanggal_berlaku' => '20 Januari 2022',
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_karyawan'        => 'required|string|max:255',
            'id_jabatan'           => 'required|exists:jabatan,id_jabatan',
            'id_bidang'            => 'required|exists:bidang,id_bidang',
            'tahun'                => 'required|integer',
            'tanggal_screening'    => 'required|date',
            'kesimpulan'           => 'required|in:Perlu melengkapi administrasi,Administrasi Lengkap',
            'catatan'              => 'nullable|string',
            'nama_verifikator'     => 'nullable|string|max:255',
            'nip_verifikator'      => 'nullable|string|max:50',
            'ditandatangani_di'    => 'nullable|string|max:255',
            'tanggal_ttd'          => 'nullable|date',
            'details'              => 'required|array|min:5',
            'details.*.id_item'    => 'required|exists:item_screening,id_item',
            'details.*.status'     => 'required|in:Ada,Tidak',
            'details.*.keterangan' => 'nullable|string',
        ], [
            'nama_karyawan.required'     => 'Nama Karyawan wajib diisi.',
            'id_jabatan.required'        => 'Jabatan wajib dipilih.',
            'id_bidang.required'         => 'Bidang penempatan wajib dipilih.',
            'tahun.required'             => 'Periode tahun wajib diisi.',
            'tanggal_screening.required' => 'Tanggal screening wajib diisi.',
            'kesimpulan.required'        => 'Kesimpulan akhir wajib dipilih.',
            'details.min'                => 'Seluruh 5 item pemeriksaan dokumen harus diisi statusnya (Ada/Tidak).',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $loaded = $this->service->createScreening($request);
            return response()->json([
                'success' => true,
                'message' => 'Data screening karyawan berhasil disimpan.',
                'data'    => $loaded,
            ], 201);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan server saat menyimpan data: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $screening = ScreeningKaryawan::find($id);
        if (!$screening) {
            return response()->json([
                'success' => false,
                'message' => 'Data screening tidak ditemukan.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'nama_karyawan'        => 'required|string|max:255',
            'id_jabatan'           => 'required|exists:jabatan,id_jabatan',
            'id_bidang'            => 'required|exists:bidang,id_bidang',
            'tahun'                => 'required|integer',
            'tanggal_screening'    => 'required|date',
            'kesimpulan'           => 'required|in:Perlu melengkapi administrasi,Administrasi Lengkap',
            'catatan'              => 'nullable|string',
            'nama_verifikator'     => 'nullable|string|max:255',
            'nip_verifikator'      => 'nullable|string|max:50',
            'ditandatangani_di'    => 'nullable|string|max:255',
            'tanggal_ttd'          => 'nullable|date',
            'details'              => 'nullable|array',
            'details.*.id_item'    => 'required_with:details|exists:item_screening,id_item',
            'details.*.status'     => 'required_with:details|in:Ada,Tidak',
            'details.*.keterangan' => 'nullable|string',
        ], [
            'nama_karyawan.required'     => 'Nama Karyawan wajib diisi.',
            'id_jabatan.required'        => 'Jabatan wajib dipilih.',
            'id_bidang.required'         => 'Bidang penempatan wajib dipilih.',
            'tahun.required'             => 'Periode tahun wajib diisi.',
            'tanggal_screening.required' => 'Tanggal screening wajib diisi.',
            'kesimpulan.required'        => 'Kesimpulan akhir wajib dipilih.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $loaded = $this->service->updateScreening($request, $screening);
            return response()->json([
                'success' => true,
                'message' => 'Data screening karyawan berhasil diperbarui.',
                'data'    => $loaded,
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Terjadi kesalahan saat memperbarui data: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        $screening = ScreeningKaryawan::find($id);
        if (!$screening) {
            return response()->json([
                'success' => false,
                'message' => 'Data screening tidak ditemukan.',
            ], 404);
        }

        try {
            $nama = $screening->nama_karyawan;
            $screening->details()->delete();
            $screening->delete();

            return response()->json([
                'success' => true,
                'message' => "Data screening atas nama {$nama} berhasil dihapus dari sistem.",
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function printHtml($id)
    {
        $screening = ScreeningKaryawan::with(['jabatan', 'bidang', 'details.item'])->findOrFail($id);
        $tteDataUri = $this->service->resolveTteDataUri($screening);

        return view('print.berita_acara_screening', compact('screening', 'tteDataUri'));
    }
}
