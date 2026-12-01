<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Http\Requests\Smki\StoreFr042RekomendasiRequest;
use App\Http\Requests\Smki\UpdateFr042RekomendasiRequest;
use App\Models\SmkiFr042Rekomendasi;
use App\Services\Smki\SmkiFr042RekomendasiDocxService;
use App\Services\Smki\SmkiFr042RekomendasiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmkiFr042RekomendasiController extends Controller
{
    public function __construct(
        protected SmkiFr042RekomendasiService $service,
        protected SmkiFr042RekomendasiDocxService $docxService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = SmkiFr042Rekomendasi::with(['aplikasi:id,nama_sistem,kode_sistem_info', 'user:id,name,email'])
            ->orderBy('id', 'desc');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('no_dokumen', 'like', "%{$search}%")
                    ->orWhere('nama_instansi', 'like', "%{$search}%")
                    ->orWhere('nama_aplikasi', 'like', "%{$search}%")
                    ->orWhere('pic', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $perPage = (int) $request->input('per_page', 10);
        $paginated = $perPage === -1 ? null : $query->paginate($perPage);
        $items = $paginated ? $paginated->items() : $query->get();

        return response()->json([
            'success' => true,
            'data'    => $items,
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

    public function store(StoreFr042RekomendasiRequest $request): JsonResponse
    {
        $record = $this->service->createRecord($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Formulir FR-042 Rekomendasi Minimum Keamanan berhasil disimpan.',
            'data'    => $record,
        ], 201);
    }

    public function show($id): JsonResponse
    {
        $record = SmkiFr042Rekomendasi::with(['items', 'aplikasi', 'user:id,name,email'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $record,
        ]);
    }

    public function update(UpdateFr042RekomendasiRequest $request, $id): JsonResponse
    {
        $record = SmkiFr042Rekomendasi::findOrFail($id);
        $updated = $this->service->updateRecord($record, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Formulir FR-042 berhasil diperbarui.',
            'data'    => $updated,
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $record = SmkiFr042Rekomendasi::findOrFail($id);
        $record->delete();

        return response()->json([
            'success' => true,
            'message' => 'Formulir FR-042 berhasil dihapus.',
        ]);
    }

    public function exportDocx($id)
    {
        $record = SmkiFr042Rekomendasi::with('items')->findOrFail($id);

        try {
            $filePath = $this->docxService->generateDocx($record);
            $safeNo = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $record->no_dokumen);
            $filename = "FR-042_Rekomendasi_Keamanan_{$safeNo}.docx";

            return response()->download($filePath, $filename)->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat dokumen Word FR-042: ' . $e->getMessage(),
            ], 500);
        }
    }
}
