<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\SmkiHakAksesFisik;
use App\Services\Smki\SmkiHakAksesFisikService;
use App\Services\SmkiHakAksesFisikDocxService;
use Exception;
use Illuminate\Http\Request;

class SmkiHakAksesFisikController extends Controller
{
    public function __construct(
        private SmkiHakAksesFisikDocxService $docxService,
        private SmkiHakAksesFisikService $service
    ) {
    }

    public function index(Request $request)
    {
        try {
            $result = $this->service->getFilteredList($request);

            return response()->json([
                'success' => true,
                'message' => 'Data Formulir Hak Akses Fisik berhasil dimuat.',
                'stats'   => $result['stats'],
                'data'    => $result['data'],
                'meta'    => $result['meta'],
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat data Formulir Hak Akses Fisik: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function lookup()
    {
        try {
            return response()->json([
                'success' => true,
                'data'    => $this->service->getLookupData(),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat master lookup: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->service->rules(false));

        try {
            $form = $this->service->createSubmission($validated, $request->user());

            return response()->json([
                'success' => true,
                'message' => 'Pengajuan Hak Akses Fisik (FR-019) berhasil disimpan.',
                'data'    => $form->load('pegawai'),
            ], 201);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan pengajuan: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $item = SmkiHakAksesFisik::with(['pegawai', 'bidang', 'user'])->findOrFail($id);

            return response()->json([
                'success' => true,
                'data'    => $item,
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Data tidak ditemukan: ' . $e->getMessage(),
            ], 404);
        }
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate($this->service->rules(true));

        try {
            $item = SmkiHakAksesFisik::findOrFail($id);
            $item->update($validated);

            return response()->json([
                'success' => true,
                'message' => 'Perubahan data pengajuan berhasil disimpan.',
                'data'    => $item->load('pegawai'),
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui pengajuan: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        try {
            $item = SmkiHakAksesFisik::findOrFail($id);
            $item->is_deleted = true;
            $item->save();
            $item->delete();

            return response()->json([
                'success' => true,
                'message' => 'Data pengajuan berhasil dihapus.',
            ]);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function exportDocx(Request $request)
    {
        try {
            $form = $this->service->resolveFormForExport($request);
            if (!$form) {
                return response()->json([
                    'success' => false,
                    'message' => 'Belum ada data pengajuan yang tersimpan untuk diekspor.',
                ], 404);
            }

            $filePath = $this->docxService->generateDocx($form);
            $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $form->nama_pemohon ?: 'Pemohon');
            $filename = "FR-019_{$safeName}.docx";

            return response()->download($filePath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])->deleteFileAfterSend(true);
        } catch (Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghasilkan dokumen Word (.docx): ' . $e->getMessage(),
            ], 500);
        }
    }
}
