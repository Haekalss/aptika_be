<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\SmkiFr002Risiko;
use App\Services\Smki\SmkiFr002RiskRegisterService;
use App\Services\SmkiFr002ExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SmkiFr002RiskRegisterController extends Controller
{
    public function __construct(
        private SmkiFr002RiskRegisterService $service
    ) {
    }

    public function lookup()
    {
        return response()->json([
            'success' => true,
            'data' => $this->service->getLookupData(),
        ]);
    }

    public function index(Request $request)
    {
        $result = $this->service->getListWithMetrics($request);

        return response()->json([
            'success' => true,
            'metrics' => $result['metrics'],
            'data' => $result['data'],
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate($this->service->rules(false));

        try {
            $risiko = $this->service->createRisiko($validated);
            return response()->json([
                'success' => true,
                'message' => 'Data risiko berhasil disimpan',
                'data' => $risiko,
            ], 201);
        } catch (\Exception $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan data risiko.',
            ], 500);
        }
    }

    public function show($id)
    {
        $risiko = SmkiFr002Risiko::with(['kategoriAset', 'treatmentPlan', 'header'])
            ->where('is_deleted', false)->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $risiko,
        ]);
    }

    public function update(Request $request, $id)
    {
        $validated = $request->validate($this->service->rules(true));
        $risiko = $this->service->updateRisiko($id, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Data risiko berhasil diperbarui',
            'data' => $risiko,
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $validated = $request->validate(['lock_version' => 'required|integer|min:1']);
        DB::transaction(function () use ($id, $validated) {
            $risiko = SmkiFr002Risiko::lockForUpdate()->findOrFail($id);
            abort_if($risiko->lock_version !== (int) $validated['lock_version'], 409, 'Risiko sudah berubah. Muat data terbaru sebelum menghapus.');
            abort_if($risiko->is_deleted, 404);
            $risiko->lock_version++;
            $risiko->update(['is_deleted' => true]);
        }, 3);

        return response()->json([
            'success' => true,
            'message' => 'Data risiko berhasil dipindahkan ke tempat sampah (soft delete)',
        ]);
    }

    public function updateHeader(Request $request)
    {
        $validated = $request->validate([
            'lock_version' => 'required|integer|min:0',
            'tahun_periode' => 'required|integer|between:1901,2155',
            'ruang_lingkup' => 'required|string|max:150',
            'no_revisi' => 'required|string|max:50',
            'tanggal_dokumen' => 'nullable|date',
            'klasifikasi' => 'required|string|max:50',
            'jabatan_pengesah' => 'required|string|max:100',
            'nama_pengesah' => 'required|string|max:150',
            'nip_pengesah' => 'nullable|string|max:50',
        ]);

        $header = $this->service->saveHeader($validated);

        return response()->json([
            'success' => true,
            'message' => 'Header dokumen FR-002 berhasil diperbarui',
            'data' => $header,
        ]);
    }

    public function exportExcel(SmkiFr002ExportService $exportService)
    {
        return $exportService->exportExcel();
    }

    public function exportPdf(SmkiFr002ExportService $exportService)
    {
        return $exportService->exportPdf();
    }
}
