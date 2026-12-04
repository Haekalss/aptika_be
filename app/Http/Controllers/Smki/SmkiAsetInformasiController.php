<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Http\Requests\Smki\IndexAsetInformasiRequest;
use App\Http\Requests\Smki\StoreAsetInformasiRequest;
use App\Http\Requests\Smki\UpdateAsetInformasiRequest;
use App\Services\Smki\AsetInformasi\AsetInformasiQueryService;
use App\Services\Smki\AsetInformasi\AsetInformasiWriterService;
use App\Services\Smki\AsetInformasi\Export\AsetInformasiExcelExport;
use Throwable;

class SmkiAsetInformasiController extends Controller
{
    public function __construct(
        private readonly AsetInformasiQueryService $query,
        private readonly AsetInformasiWriterService $writer,
        private readonly AsetInformasiExcelExport $excel,
    ) {}

    /**
     * Menampilkan daftar dokumen formulir Aset Informasi (FR-028)
     */
    public function index(IndexAsetInformasiRequest $request)
    {
        $result = $this->query->paginate($request->validated());
        $formulirs = $result['formulirs'];

        return response()->json([
            'status' => 'success',
            'data' => $formulirs->items(),
            'meta' => $this->query->meta($formulirs),
            'stats' => $result['stats'],
        ]);
    }

    /**
     * Menyimpan dokumen baru beserta detail Tab 1 & Tab 2
     */
    public function store(StoreAsetInformasiRequest $request)
    {
        try {
            $formulir = $this->writer->create($request->validated());
        } catch (Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menyimpan dokumen: '.$e->getMessage(),
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Dokumen Formulir Aset Informasi FR-028 berhasil disimpan',
            'data' => $formulir,
        ], 201);
    }

    /**
     * Menampilkan detail dokumen beserta seluruh rincian Tab 1 & Tab 2
     */
    public function show(int $id)
    {
        $formulir = $this->query->find($id);

        if (! $formulir) {
            return $this->notFound();
        }

        return response()->json([
            'status' => 'success',
            'data' => $formulir,
        ]);
    }

    /**
     * Memperbarui dokumen formulir aset
     */
    public function update(UpdateAsetInformasiRequest $request, int $id)
    {
        $formulir = $this->query->find($id);

        if (! $formulir) {
            return $this->notFound();
        }

        try {
            $formulir = $this->writer->update($formulir, $request->validated());
        } catch (Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memperbarui dokumen: '.$e->getMessage(),
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Dokumen berhasil diperbarui',
            'data' => $formulir,
        ]);
    }

    /**
     * Menghapus dokumen beserta detailnya
     */
    public function destroy(int $id)
    {
        $formulir = $this->query->find($id);

        if (! $formulir) {
            return $this->notFound();
        }

        try {
            $this->writer->delete($formulir);
        } catch (Throwable $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal menghapus dokumen: '.$e->getMessage(),
            ], 500);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Dokumen berhasil dihapus',
        ]);
    }

    /**
     * Ekspor Dokumen FR-028 ke Excel (.xlsx) dengan 2 Sheet
     */
    public function exportExcel(int $id)
    {
        $formulir = $this->query->find($id);

        if (! $formulir) {
            return $this->notFound();
        }

        return $this->excel->download($formulir);
    }

    private function notFound()
    {
        return response()->json([
            'status' => 'error',
            'message' => 'Dokumen tidak ditemukan',
        ], 404);
    }
}
