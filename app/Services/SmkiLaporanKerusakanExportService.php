<?php

namespace App\Services;

use App\Models\LaporanKerusakanDataCenter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Service untuk menangani export dokumen DOCX FR-024 Laporan Kerusakan Data Center.
 * Diekstraksi dari SmkiLaporanKerusakanController untuk menerapkan Single Responsibility Principle (SRP).
 */
class SmkiLaporanKerusakanExportService
{
    protected SmkiLaporanKerusakanDocxService $docxService;

    public function __construct(SmkiLaporanKerusakanDocxService $docxService)
    {
        $this->docxService = $docxService;
    }

    public function exportSingle(Request $request, $id)
    {
        try {
            $report = LaporanKerusakanDataCenter::with(['asset', 'pelapor', 'penanggungJawab', 'supervisor'])
                ->findOrFail($id);

            $isDisahkan = ($report->status === 'Closed' || !empty($report->validated_at));
            if (!$isDisahkan) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Dokumen belum dapat diekspor. Laporan kerusakan harus divalidasi dan disahkan (Closed) terlebih dahulu oleh Supervisor sebelum dapat diekspor.',
                ], 422);
            }

            $docxPath = $this->docxService->generateSingleDocx($report, [
                'no_dokumen' => $request->input('no_dokumen'),
                'no_revisi' => $request->input('no_revisi'),
                'tanggal_berlaku' => $request->input('tanggal_berlaku'),
                'disusun_nama' => $request->query('disusun_nama'),
                'disusun_nip' => $request->query('disusun_nip'),
                'mengetahui_nama' => $request->query('mengetahui_nama'),
                'mengetahui_nip' => $request->query('mengetahui_nip'),
            ]);
            $fileName = 'FR-024_' . preg_replace('/[^a-zA-Z0-9_\-]/', '_', $report->nomor_laporan ?: 'Laporan_Kerusakan') . '.docx';

            return response()->download($docxPath, $fileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            Log::error('Error exporting FR-024 DOCX: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengekspor dokumen: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function exportBatch(Request $request)
    {
        try {
            $user = $request->user();
            $isAdmin = $user && ($user->role === 'admin' || str_contains(strtolower($user->email ?? ''), 'admin'));

            if (!$isAdmin) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak. Rekapitulasi audit laporan kerusakan hanya dapat diunduh oleh Administrator / Supervisor SMKI.',
                ], 403);
            }

            $query = LaporanKerusakanDataCenter::with(['asset', 'pelapor', 'penanggungJawab', 'supervisor'])
                ->where('status', 'Closed')
                ->orderBy('tanggal', 'desc')
                ->orderBy('jam', 'desc');

            if ($request->filled('search')) {
                $search = $request->search;
                $query->where(function ($q) use ($search) {
                    $q->where('nama_aset', 'like', "%{$search}%")
                        ->orWhere('kode_aset', 'like', "%{$search}%")
                        ->orWhere('penanggung_jawab_nama', 'like', "%{$search}%")
                        ->orWhere('pelapor_nama', 'like', "%{$search}%")
                        ->orWhere('nomor_laporan', 'like', "%{$search}%")
                        ->orWhere('no_dokumen', 'like', "%{$search}%");
                });
            }

            $reports = $query->get();
            if ($reports->isEmpty()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Tidak ditemukan laporan yang telah disahkan (Closed) untuk diekspor.',
                ], 422);
            }

            $docxPath = $this->docxService->generateBatchDocx($reports, [
                'disusun' => 'Teknisi Data Center',
                'mengetahui' => $user ? $user->name : 'Kepala Bidang APTIKA',
                'tanggal' => now()->locale('id')->translatedFormat('d F Y'),
                'no_dokumen' => $request->input('no_dokumen'),
                'no_revisi' => $request->input('no_revisi'),
                'tanggal_berlaku' => $request->input('tanggal_berlaku'),
            ]);
            $fileName = 'FR-024_Rekapitulasi_Laporan_Kerusakan_' . date('Ymd_His') . '.docx';

            return response()->download($docxPath, $fileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            Log::error('Error batch exporting FR-024 DOCX: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengekspor rekapitulasi: ' . $e->getMessage(),
            ], 500);
        }
    }
}
