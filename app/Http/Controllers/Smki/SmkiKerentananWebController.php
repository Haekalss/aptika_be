<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Http\Requests\Smki\StoreKerentananWebRequest;
use App\Http\Requests\Smki\UpdateKerentananWebRequest;
use App\Models\SmkiKerentananWeb;
use App\Services\Smki\SmkiKerentananWebDocxService;
use App\Services\Smki\SmkiKerentananWebService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmkiKerentananWebController extends Controller
{
    public function __construct(
        protected SmkiKerentananWebService $service,
        protected SmkiKerentananWebDocxService $docxService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = SmkiKerentananWeb::with(['aplikasi:id,nama_sistem,kode_sistem_info', 'user:id,name,email'])
            ->orderBy('id', 'desc');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('no_dokumen', 'like', "%{$search}%")
                    ->orWhere('nama_instansi', 'like', "%{$search}%")
                    ->orWhere('nama_aplikasi', 'like', "%{$search}%")
                    ->orWhere('pic', 'like', "%{$search}%")
                    ->orWhere('nama_penilai', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('date_from')) {
            $query->where('tanggal_penilaian', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('tanggal_penilaian', '<=', $request->input('date_to'));
        }

        $perPage = (int) $request->input('per_page', 10);
        $paginated = $perPage === -1 ? null : $query->paginate($perPage);
        $items = $paginated ? $paginated->items() : $query->get();

        $baseQuery = SmkiKerentananWeb::query();

        return response()->json([
            'success' => true,
            'data'    => $items,
            'stats'   => [
                'total_formulir' => (clone $baseQuery)->count(),
                'total_selesai'  => (clone $baseQuery)->where('status', 'Selesai')->count(),
                'total_proses'   => (clone $baseQuery)->where('status', 'Dalam Proses')->count(),
                'total_menunggu' => (clone $baseQuery)->where('status', 'Menunggu')->count(),
                'total_draft'    => (clone $baseQuery)->where('status', 'Draft')->count(),
                'avg_compliance' => round((clone $baseQuery)->avg('compliance_rate') ?: 0, 1),
            ],
            'meta'    => $paginated ? [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ] : [
                'current_page' => 1,
                'last_page'    => 1,
                'per_page'     => count($items),
                'total'        => count($items),
            ],
        ]);
    }

    public function lookup(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => $this->service->getLookupData(),
        ]);
    }

    public function store(StoreKerentananWebRequest $request): JsonResponse
    {
        $record = $this->service->createAssessment($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Checklist Kerentanan Aplikasi Web berhasil disimpan.',
            'data'    => $record,
        ], 201);
    }

    public function show($id): JsonResponse
    {
        $record = SmkiKerentananWeb::with(['items', 'aplikasi', 'user:id,name,email'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $record,
        ]);
    }

    public function update(UpdateKerentananWebRequest $request, $id): JsonResponse
    {
        $record = SmkiKerentananWeb::findOrFail($id);
        $updated = $this->service->updateAssessment($record, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Checklist Kerentanan Aplikasi Web berhasil diperbarui.',
            'data'    => $updated,
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $record = SmkiKerentananWeb::findOrFail($id);
        $record->delete();

        return response()->json([
            'success' => true,
            'message' => 'Data Checklist Kerentanan Aplikasi Web berhasil dihapus.',
        ]);
    }

    public function exportDocx($id)
    {
        $record = SmkiKerentananWeb::with(['items', 'aplikasi'])->findOrFail($id);

        try {
            $filePath = $this->docxService->generateDocx($record);
            $safeNo = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $record->no_dokumen);
            $filename = "Checklist_Kerentanan_Web_{$safeNo}.docx";

            return response()->download($filePath, $filename)->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat dokumen Word Checklist Kerentanan Web: ' . $e->getMessage(),
            ], 500);
        }
    }
}
