<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\SmkiLaporanAudit;
use App\Services\Smki\SmkiLaporanAuditService;
use App\Services\SmkiLaporanAuditDocxService;
use Illuminate\Http\Request;

class SmkiLaporanAuditController extends Controller
{
    public function __construct(
        protected SmkiLaporanAuditDocxService $docxService,
        protected SmkiLaporanAuditService $service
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
            'data'    => $this->service->getLookupData(),
        ]);
    }

    public function show($id)
    {
        $report = SmkiLaporanAudit::with(['unitKerja', 'kategoriTemuan', 'detailTemuans', 'user'])->find($id);
        if (!$report) {
            return response()->json([
                'success' => false,
                'message' => 'Data Laporan Audit tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $report,
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'unit_kerja'    => 'required|string',
            'auditor'       => 'required|string',
            'auditee'       => 'required|string',
            'tanggal_audit' => 'nullable|date',
            'details'       => 'nullable|array',
        ]);

        $report = $this->service->createReport($request);

        return response()->json([
            'success' => true,
            'message' => 'Laporan Audit berhasil disimpan.',
            'data'    => $report,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $report = SmkiLaporanAudit::find($id);
        if (!$report) {
            return response()->json([
                'success' => false,
                'message' => 'Data Laporan Audit tidak ditemukan.',
            ], 404);
        }

        $request->validate([
            'unit_kerja'    => 'required|string',
            'auditor'       => 'required|string',
            'auditee'       => 'required|string',
            'tanggal_audit' => 'nullable|date',
            'details'       => 'nullable|array',
        ]);

        $updated = $this->service->updateReport($request, $report);

        return response()->json([
            'success' => true,
            'message' => 'Data Laporan Audit berhasil diperbarui.',
            'data'    => $updated,
        ]);
    }

    public function destroy($id)
    {
        $report = SmkiLaporanAudit::find($id);
        if (!$report) {
            return response()->json([
                'success' => false,
                'message' => 'Data Laporan Audit tidak ditemukan.',
            ], 404);
        }

        $nomor = $report->nomor_laporan;
        $report->detailTemuans()->delete();
        $report->delete();

        return response()->json([
            'success' => true,
            'message' => "Laporan audit {$nomor} berhasil dihapus.",
        ]);
    }

    public function exportDocx($id)
    {
        $report = SmkiLaporanAudit::with(['unitKerja', 'detailTemuans'])->find($id);
        if (!$report) {
            return response()->json([
                'success' => false,
                'message' => 'Data Laporan Audit tidak ditemukan.',
            ], 404);
        }

        $docxPath = $this->docxService->generateDocx($report);
        $fileName = 'FR-006_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $report->nomor_laporan) . '.docx';

        return response()->download($docxPath, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ])->deleteFileAfterSend(true);
    }
}
