<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\SmkiInsidenReport;
use App\Services\Smki\SmkiInsidenReportService;
use App\Services\SmkiInsidenReportDocxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SmkiInsidenReportController extends Controller
{
    public function __construct(
        protected SmkiInsidenReportDocxService $docxService,
        protected SmkiInsidenReportService $service
    ) {
    }

    public function index(Request $request)
    {
        $result = $this->service->getFilteredList($request);

        return response()->json([
            'success' => true,
            'data'    => $result['data'],
            'stats'   => $result['stats'],
            'meta'    => $result['meta'],
        ]);
    }

    public function lookup()
    {
        return response()->json([
            'success' => true,
            'data' => [
                'kategori' => SmkiInsidenReport::KATEGORI,
                'jenis_sistem' => SmkiInsidenReport::JENIS_SISTEM,
                'jenis_layanan' => SmkiInsidenReport::JENIS_LAYANAN,
                'status' => SmkiInsidenReport::STATUS,
                'no_dokumen' => 'F16-SMKI',
                'no_revisi' => '1.0',
                'tanggal_berlaku' => '14 Februari 2022',
            ],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $this->service->validatePayload($request, false);
        $validated['user_id'] = auth()->id();
        $validated['bidang_id'] = auth()->user()?->bidang_id;
        $validated['status_laporan'] = 'Menunggu Pemilik Sistem';

        $this->service->handleFileUploadOnStore($request, $validated);
        $item = SmkiInsidenReport::create($validated);

        return response()->json([
            'success' => true,
            'message' => 'Laporan insiden berhasil disimpan.',
            'data' => $item->load('bidang:id,name,code'),
        ], 201);
    }

    public function show($id)
    {
        $item = $this->service->findForUser($id);
        return response()->json(['success' => true, 'data' => $item]);
    }

    public function update(Request $request, $id)
    {
        $item = $this->service->findForUser($id);
        $validated = $this->service->validatePayload($request, true);

        if (!$this->service->isAdmin()) {
            unset($validated['status_laporan']);
        }

        $this->service->handleFileUploadOnUpdate($request, $item, $validated);
        $item->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Laporan insiden berhasil diperbarui.',
            'data' => $item->load('bidang:id,name,code'),
        ]);
    }

    public function destroy($id)
    {
        if (!$this->service->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya admin yang dapat menghapus laporan insiden.',
            ], 403);
        }

        $item = SmkiInsidenReport::findOrFail($id);
        $this->service->deleteAllBuktiFiles($item);
        $item->delete();

        return response()->json([
            'success' => true,
            'message' => 'Laporan insiden berhasil dihapus.',
        ]);
    }

    public function downloadBukti(Request $request, $id)
    {
        $validated = $request->validate(['tipe' => 'nullable|in:pelapor,pemilik']);
        $tipe = $validated['tipe'] ?? 'pelapor';
        $item = $this->service->findForUser($id);

        $pathKey = $tipe === 'pemilik' ? 'bukti_pemilik' : 'bukti_pelapor';
        $namaKey = $pathKey . '_nama';
        $path = $item->{$pathKey};

        if (empty($path) || !Storage::disk('public')->exists($path)) {
            return response()->json([
                'success' => false,
                'message' => 'File bukti tidak ditemukan.',
            ], 404);
        }

        return Storage::disk('public')->download($path, $item->{$namaKey} ?: basename($path));
    }

    public function exportDocx(Request $request, $id = null)
    {
        $targetId = $id ?: $request->input('id');
        if (!$targetId) {
            return response()->json([
                'success' => false,
                'message' => 'Pilih laporan insiden yang akan diekspor.',
            ], 404);
        }

        $item = $this->service->findForUser($targetId);
        $options = [
            'no_dokumen' => $request->input('no_dokumen', 'F16-SMKI'),
            'no_revisi' => $request->input('no_revisi', '1.0'),
            'tanggal_berlaku' => $request->input('tanggal_berlaku', '14 Februari 2022'),
        ];

        try {
            $filePath = $this->docxService->generateDocx($item, $options);
            $filename = 'FR016_Laporan_Insiden_' . $item->id . '_' . date('Ymd') . '.docx';

            return response()->download($filePath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghasilkan dokumen FR-016: ' . $e->getMessage(),
            ], 500);
        }
    }
}
