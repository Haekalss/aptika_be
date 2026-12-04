<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Http\Requests\Smki\StoreDaftarKriptografiRequest;
use App\Http\Requests\Smki\UpdateDaftarKriptografiRequest;
use App\Models\SmkiDaftarKriptografi;
use App\Services\Smki\SmkiDaftarKriptografiExcelService;
use App\Services\Smki\SmkiDaftarKriptografiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmkiDaftarKriptografiController extends Controller
{
    public function __construct(
        protected SmkiDaftarKriptografiService $service,
        protected SmkiDaftarKriptografiExcelService $excelService
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = SmkiDaftarKriptografi::withCount('items')
            ->with(['user:id,name,email'])
            ->orderBy('id', 'desc');

        if ($request->filled('search')) {
            $search = trim((string) $request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('no_dokumen', 'like', "%{$search}%")
                    ->orWhere('disusun_oleh', 'like', "%{$search}%")
                    ->orWhere('diperiksa_oleh', 'like', "%{$search}%")
                    ->orWhereHas('items', function ($sub) use ($search) {
                        $sub->where('enkripsi', 'like', "%{$search}%")
                            ->orWhere('tempat_diterapkan', 'like', "%{$search}%");
                    });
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

    public function store(StoreDaftarKriptografiRequest $request): JsonResponse
    {
        $record = $this->service->createRecord($request->validated(), $request->user());

        return response()->json([
            'success' => true,
            'message' => 'Daftar Kriptografi berhasil disimpan.',
            'data'    => $record,
        ], 201);
    }

    public function show($id): JsonResponse
    {
        $record = SmkiDaftarKriptografi::with(['items', 'user:id,name,email'])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $record,
        ]);
    }

    public function update(UpdateDaftarKriptografiRequest $request, $id): JsonResponse
    {
        $record = SmkiDaftarKriptografi::findOrFail($id);
        $updated = $this->service->updateRecord($record, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Daftar Kriptografi berhasil diperbarui.',
            'data'    => $updated,
        ]);
    }

    public function destroy($id): JsonResponse
    {
        $record = SmkiDaftarKriptografi::findOrFail($id);
        $record->delete();

        return response()->json([
            'success' => true,
            'message' => 'Daftar Kriptografi berhasil dihapus.',
        ]);
    }

    public function exportExcel($id)
    {
        $record = SmkiDaftarKriptografi::with('items')->findOrFail($id);

        try {
            $filePath = $this->excelService->generateExcel($record);
            $safeNo = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $record->no_dokumen);
            $filename = "Daftar_Kriptografi_{$safeNo}.xlsx";

            return response()->download($filePath, $filename)->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal membuat file Excel Daftar Kriptografi: ' . $e->getMessage(),
            ], 500);
        }
    }
}
