<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Smki\Concerns\LaporanKerusakanWorkflowTrait;
use App\Models\LaporanKerusakanDataCenter;
use App\Services\Smki\SmkiLaporanKerusakanService;
use App\Services\SmkiLaporanKerusakanDocxService;
use App\Services\SmkiLaporanKerusakanExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SmkiLaporanKerusakanController extends Controller
{
    use LaporanKerusakanWorkflowTrait;

    protected SmkiLaporanKerusakanDocxService $docxService;
    protected SmkiLaporanKerusakanExportService $exportService;
    protected SmkiLaporanKerusakanService $kerusakanService;

    public function __construct(
        SmkiLaporanKerusakanDocxService $docxService,
        SmkiLaporanKerusakanExportService $exportService,
        SmkiLaporanKerusakanService $kerusakanService
    ) {
        $this->docxService = $docxService;
        $this->exportService = $exportService;
        $this->kerusakanService = $kerusakanService;
    }

    public function index(Request $request)
    {
        try {
            $query = LaporanKerusakanDataCenter::with(['asset', 'pelapor', 'penanggungJawab', 'supervisor'])
                ->orderBy('created_at', 'desc');

            if ($request->filled('status') && $request->status !== 'all') {
                $query->where('status', $request->status);
            }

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

            if ($request->filled('tanggal')) {
                $query->whereDate('tanggal', $request->tanggal);
            }

            $reports = $query->paginate($request->input('per_page', 10));

            return response()->json([
                'status' => 'success',
                'data' => $reports->items(),
                'pagination' => [
                    'current_page' => $reports->currentPage(),
                    'last_page' => $reports->lastPage(),
                    'per_page' => $reports->perPage(),
                    'total' => $reports->total(),
                ],
                'stats' => [
                    'total' => LaporanKerusakanDataCenter::count(),
                    'baru' => LaporanKerusakanDataCenter::where('status', 'Baru')->count(),
                    'diproses' => LaporanKerusakanDataCenter::where('status', 'Diproses')->count(),
                    'selesai' => LaporanKerusakanDataCenter::whereIn('status', ['Selesai', 'Closed'])->count(),
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error fetching SMKI damage reports: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil daftar laporan kerusakan: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function lookup()
    {
        try {
            return response()->json([
                'status' => 'success',
                'data' => $this->kerusakanService->getLookupData(),
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memuat lookup data SMKI: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'no_dokumen' => 'nullable|string|max:100',
            'no_revisi' => 'nullable|string|max:50',
            'tanggal_berlaku' => 'nullable|date',
            'tanggal' => 'required|date',
            'jam' => 'nullable|string',
            'aset_id' => 'required',
            'jenis_kerusakan' => 'required|string',
            'penyebab' => 'nullable|string',
            'uraian_tindakan' => 'nullable|string',
            'status' => 'nullable|string',
            'target_selesai' => 'nullable|date',
            'penanggung_jawab_id' => 'nullable|exists:users,id',
            'supervisor_id' => 'nullable|exists:users,id',
            'supervisor_nama' => 'nullable|string',
            'pelapor_nama' => 'nullable|string',
        ]);

        DB::beginTransaction();
        try {
            $asset = $this->kerusakanService->resolveAsset($validated['aset_id']);
            if (!$asset) {
                DB::rollBack();
                return response()->json([
                    'status' => 'error',
                    'message' => 'Aset yang dipilih tidak ditemukan di master aset.',
                ], 422);
            }

            $report = $this->kerusakanService->createReport($validated, $request->user(), $asset);
            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Laporan kerusakan berhasil disimpan.',
                'data' => $report->load(['asset', 'pelapor', 'penanggungJawab', 'supervisor', 'histories']),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Error saving SMKI damage report: ' . $e->getMessage());
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan laporan kerusakan: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        try {
            $report = LaporanKerusakanDataCenter::with(['asset', 'pelapor', 'penanggungJawab', 'supervisor', 'histories.user'])
                ->findOrFail($id);

            return response()->json([
                'status' => 'success',
                'data' => $report,
            ]);
        } catch (\Exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'Laporan tidak ditemukan.',
            ], 404);
        }
    }

    public function update(Request $request, $id)
    {
        $report = LaporanKerusakanDataCenter::findOrFail($id);

        $validated = $request->validate([
            'no_dokumen' => 'nullable|string|max:100',
            'no_revisi' => 'nullable|string|max:50',
            'tanggal_berlaku' => 'nullable|date',
            'tanggal' => 'sometimes|required|date',
            'jam' => 'nullable|string',
            'aset_id' => 'sometimes|required',
            'jenis_kerusakan' => 'sometimes|required|string',
            'penyebab' => 'nullable|string',
            'uraian_tindakan' => 'nullable|string',
            'status' => 'nullable|string',
            'target_selesai' => 'nullable|date',
            'penanggung_jawab_id' => 'nullable|exists:users,id',
            'supervisor_id' => 'nullable|exists:users,id',
            'supervisor_nama' => 'nullable|string',
        ]);

        $user = $request->user();
        if (!$this->kerusakanService->isAdminUser($user) && $report->status === 'Closed') {
            return response()->json([
                'status' => 'error',
                'message' => 'Laporan ini telah disahkan (Closed) oleh Supervisor. Hanya Administrator yang dapat mengubah data ini.',
            ], 403);
        }

        DB::beginTransaction();
        try {
            $this->kerusakanService->updateReport($report, $validated, $user);
            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Laporan kerusakan berhasil diperbarui.',
                'data' => $report->fresh(['asset', 'pelapor', 'penanggungJawab', 'supervisor', 'histories']),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memperbarui laporan: ' . $e->getMessage(),
            ], 500);
        }
    }
}
