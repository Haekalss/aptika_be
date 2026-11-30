<?php

namespace App\Http\Controllers\Smki\Concerns;

use App\Models\LaporanKerusakanDataCenter;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

trait LaporanKerusakanWorkflowTrait
{
    public function assign(Request $request, $id)
    {
        $request->validate([
            'penanggung_jawab_id' => 'required|exists:users,id',
            'target_selesai' => 'required|date',
            'catatan' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $report = LaporanKerusakanDataCenter::findOrFail($id);
            $pj = User::findOrFail($request->penanggung_jawab_id);
            $user = $request->user();

            $oldStatus = $report->status;
            $report->penanggung_jawab_id = $pj->id;
            $report->penanggung_jawab_nama = $pj->name;
            $report->target_selesai = $request->target_selesai;
            $report->status = 'Diproses';
            $report->save();

            LaporanKerusakanHistory::create([
                'laporan_id' => $report->id,
                'user_id' => $user ? $user->id : null,
                'action' => 'Penugasan Teknisi & Target Selesai',
                'status_from' => $oldStatus,
                'status_to' => 'Diproses',
                'catatan' => "Ditugaskan kepada {$pj->name} dengan target {$request->target_selesai}. Catatan: {$request->catatan}",
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Teknisi perbaikan berhasil ditugaskan.',
                'data' => $report,
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menugaskan teknisi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Approve / Validate report by Supervisor (Valid / Mengetahui -> Closed, or Reject -> Diproses).
     */
    public function validateReport(Request $request, $id)
    {
        $request->validate([
            'valid' => 'required|boolean',
            'catatan_validasi' => 'nullable|string',
            'supervisor_id' => 'nullable|exists:users,id',
        ]);

        DB::beginTransaction();
        try {
            $report = LaporanKerusakanDataCenter::findOrFail($id);
            $user = $request->user();
            $isAdmin = $user && ($user->role === 'admin' || $user->role === 'supervisor' || str_contains(strtolower($user->email ?? ''), 'admin'));

            // Hanya Supervisor / Admin yang berwenang memvalidasi laporan
            if (!$isAdmin) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak. Hanya Supervisor atau Administrator SMKI yang berwenang menandatangani validasi laporan (Mengetahui).',
                ], 403);
            }

            $oldStatus = $report->status;

            $action = $this->applyValidationResult($request, $report, $user);

            $report->save();

            LaporanKerusakanHistory::create([
                'laporan_id' => $report->id,
                'user_id' => $user ? $user->id : null,
                'action' => $action,
                'status_from' => $oldStatus,
                'status_to' => $report->status,
                'catatan' => $report->catatan_validasi,
            ]);

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => $request->valid ? 'Laporan perbaikan berhasil disetujui dan disahkan (Closed).' : 'Laporan dikembalikan ke teknisi untuk perbaikan ulang.',
                'data' => $report->fresh(['asset', 'pelapor', 'penanggungJawab', 'supervisor', 'histories']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memproses validasi laporan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Remove the specified damage report.
     * Wewenang khusus Administrator.
     */
    public function destroy($id)
    {
        try {
            $user = request()->user();
            $isAdmin = $user && ($user->role === 'admin' || str_contains(strtolower($user->email ?? ''), 'admin'));

            if (!$isAdmin) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak. Hanya Administrator yang berwenang menghapus rekaman laporan kerusakan.',
                ], 403);
            }

            $report = LaporanKerusakanDataCenter::findOrFail($id);
            $report->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Laporan kerusakan berhasil dihapus.',
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus laporan: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Ekspor 1 laporan kerusakan ke format Word FR-024.
     * Hanya dapat diekspor jika laporan telah divalidasi dan disahkan (Closed).
     */
    public function exportDocx(Request $request, $id)
    {
        return $this->exportService->exportSingle($request, $id);
    }

    public function exportBatchDocx(Request $request)
    {
        return $this->exportService->exportBatch($request);
    }

    private function applyValidationResult(Request $request, LaporanKerusakanDataCenter $report, $user): string
    {
        if (!$request->valid) {
            $report->status = 'Diproses';
            $report->catatan_validasi = $request->catatan_validasi ?? 'Hasil perbaikan belum valid, perlu ditindaklanjuti kembali.';
            return 'Validasi Ditolak (Kembali ke Teknisi)';
        }

        $report->status = 'Closed';
        $spUser = $request->filled('supervisor_id') ? User::find($request->supervisor_id) : null;
        $report->supervisor_id = $spUser?->id ?? $user?->id;
        $report->supervisor_nama = $spUser?->name ?? ($user?->name ?? 'Supervisor SMKI');
        $report->catatan_validasi = $request->catatan_validasi ?? 'Hasil perbaikan telah diperiksa dan dinyatakan valid.';
        $report->validated_at = now();
        $report->asset?->update(['status_operasional' => 'Operasional']);

        return 'Validasi & Penutupan Laporan (Closed)';
    }
}
