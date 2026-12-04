<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\SmkiFormulirHardening;
use App\Services\Smki\SmkiFormulirHardeningService;
use App\Services\SmkiHardeningDocxService;
use Illuminate\Http\Request;

class SmkiFormulirHardeningController extends Controller
{
    protected SmkiHardeningDocxService $docxService;
    protected SmkiFormulirHardeningService $hardeningService;

    public function __construct(
        SmkiHardeningDocxService $docxService,
        SmkiFormulirHardeningService $hardeningService
    ) {
        $this->docxService = $docxService;
        $this->hardeningService = $hardeningService;
    }

    public static function getDefaultChecklistTemplate(): array
    {
        return SmkiFormulirHardeningService::getDefaultChecklistTemplate();
    }

    public function index(Request $request)
    {
        $query = SmkiFormulirHardening::with(['aset', 'user:id,name,email'])->orderBy('id', 'desc');

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('no_dokumen', 'like', "%{$search}%")
                    ->orWhere('nomor_aset', 'like', "%{$search}%")
                    ->orWhere('jenis_aset', 'like', "%{$search}%")
                    ->orWhere('merek_tipe', 'like', "%{$search}%")
                    ->orWhere('lokasi', 'like', "%{$search}%")
                    ->orWhere('nama_auditor', 'like', "%{$search}%");
            });
        }

        if ($request->filled('jenis_aset')) {
            $query->where('jenis_aset', $request->input('jenis_aset'));
        }
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('date_from')) {
            $query->where('tanggal_check', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('tanggal_check', '<=', $request->input('date_to'));
        }

        $perPage = (int) $request->input('per_page', 10);
        if ($perPage === -1) {
            $items = $query->get();
            $paginated = null;
        } else {
            $paginated = $query->paginate($perPage);
            $items = $paginated->items();
        }

        $baseQuery = SmkiFormulirHardening::query();

        return response()->json([
            'success' => true,
            'data' => $items,
            'stats' => [
                'total_formulir' => (clone $baseQuery)->count(),
                'total_selesai' => (clone $baseQuery)->where('status', 'Selesai')->count(),
                'total_proses' => (clone $baseQuery)->where('status', 'Dalam Proses')->count(),
                'total_menunggu' => (clone $baseQuery)->where('status', 'Menunggu')->count(),
                'total_draft' => (clone $baseQuery)->where('status', 'Draft')->count(),
                'avg_compliance' => round((clone $baseQuery)->avg('compliance_rate') ?: 0, 1),
            ],
            'meta' => $paginated ? [
                'current_page' => $paginated->currentPage(),
                'last_page' => $paginated->lastPage(),
                'per_page' => $paginated->perPage(),
                'total' => $paginated->total(),
            ] : [
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => count($items),
                'total' => count($items),
            ],
        ]);
    }

    public function lookup()
    {
        return response()->json([
            'success' => true,
            'data' => $this->hardeningService->getLookupData(),
        ]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'no_dokumen' => 'nullable|string|max:100|unique:smki_formulir_hardenings,no_dokumen',
            'no_revisi' => 'nullable|string|max:50',
            'tanggal_terbit' => 'nullable|date',
            'aset_id' => 'nullable|integer|exists:daftar_aset_tis,id',
            'nomor_aset' => 'required|string|max:150',
            'jenis_aset' => 'nullable|string|max:100',
            'merek_tipe' => 'nullable|string|max:200',
            'lokasi' => 'nullable|string|max:250',
            'tanggal_check' => 'nullable|date',
            'status' => 'nullable|string|in:Selesai,Dalam Proses,Menunggu,Draft',
            'kota' => 'nullable|string|max:100',
            'tanggal_pengesahan' => 'nullable|date',
            'nama_auditor' => 'nullable|string|max:150',
            'nip_auditor' => 'nullable|string|max:50',
            'jabatan_auditor' => 'nullable|string|max:150',
            'checklists' => 'required|array|min:1',
            'checklists.*.kategori' => 'required|string',
            'checklists.*.item_pengecekan' => 'required|string',
            'checklists.*.urutan' => 'nullable|integer',
            'checklists.*.checklist' => 'required|string|in:Pass,Fail',
            'checklists.*.keterangan' => 'nullable|string',
        ]);

        $form = $this->hardeningService->createForm($validated, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Formulir Hardening berhasil disimpan.',
            'data' => $form,
        ], 201);
    }

    public function show($id)
    {
        $form = SmkiFormulirHardening::with(['checklists', 'aset', 'user:id,name,email'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data' => $form,
        ]);
    }

    public function update(Request $request, $id)
    {
        $form = SmkiFormulirHardening::findOrFail($id);

        $validated = $request->validate([
            'no_dokumen' => "nullable|string|max:100|unique:smki_formulir_hardenings,no_dokumen,{$id}",
            'no_revisi' => 'nullable|string|max:50',
            'tanggal_terbit' => 'nullable|date',
            'aset_id' => 'nullable|integer|exists:daftar_aset_tis,id',
            'nomor_aset' => 'required|string|max:150',
            'jenis_aset' => 'nullable|string|max:100',
            'merek_tipe' => 'nullable|string|max:200',
            'lokasi' => 'nullable|string|max:250',
            'tanggal_check' => 'nullable|date',
            'status' => 'nullable|string|in:Selesai,Dalam Proses,Menunggu,Draft',
            'kota' => 'nullable|string|max:100',
            'tanggal_pengesahan' => 'nullable|date',
            'nama_auditor' => 'nullable|string|max:150',
            'nip_auditor' => 'nullable|string|max:50',
            'jabatan_auditor' => 'nullable|string|max:150',
            'checklists' => 'nullable|array',
            'checklists.*.id' => 'nullable|integer',
            'checklists.*.kategori' => 'required|string',
            'checklists.*.item_pengecekan' => 'required|string',
            'checklists.*.urutan' => 'nullable|integer',
            'checklists.*.checklist' => 'required|string|in:Pass,Fail',
            'checklists.*.keterangan' => 'nullable|string',
        ]);

        $updated = $this->hardeningService->updateForm($form, $validated);

        return response()->json([
            'success' => true,
            'message' => 'Formulir Hardening berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    public function destroy($id)
    {
        $form = SmkiFormulirHardening::findOrFail($id);
        $form->delete();

        return response()->json([
            'success' => true,
            'message' => 'Data Formulir Hardening berhasil dihapus.',
        ]);
    }

    public function exportDocx($id)
    {
        $form = SmkiFormulirHardening::with(['checklists', 'aset'])->findOrFail($id);

        try {
            $filePath = $this->docxService->generateDocx($form);
            $filename = "FR-047_Hardening_{$form->no_dokumen}.docx";

            return response()->download($filePath, $filename)->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat dokumen FR-047: ' . $e->getMessage(),
            ], 500);
        }
    }
}
