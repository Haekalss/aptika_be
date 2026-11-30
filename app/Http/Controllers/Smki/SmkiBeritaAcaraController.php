<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\BeritaAcara;
use App\Models\DetailMedia;
use App\Models\User;
use App\Services\SmkiBaMediaDocxService;
use App\Services\Smki\SmkiBeritaAcaraService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SmkiBeritaAcaraController extends Controller
{
    public function __construct(
        protected SmkiBaMediaDocxService $docxService,
        protected SmkiBeritaAcaraService $baService
    ) {
    }

    /**
     * Menampilkan daftar Berita Acara Penghancuran Media dengan live search.
     */
    public function index(Request $request): JsonResponse
    {
        $query = BeritaAcara::with([
            'detailMedia',
            'pelaksana:id,name,email,position',
            'diketahui:id,name,email,position',
            'bidang:id,name,code',
        ])
        ->orderBy('created_at', 'desc')
        ->orderBy('id_ba', 'desc');

        if ($request->filled('search')) {
            $this->applySearchFilters($query, trim((string) $request->input('search')));
        }

        if ($request->filled('date_from')) {
            $query->where('tanggal_pelaksanaan', '>=', Carbon::parse($request->input('date_from'))->startOfDay());
        }
        if ($request->filled('date_to')) {
            $query->where('tanggal_pelaksanaan', '<=', Carbon::parse($request->input('date_to'))->endOfDay());
        }

        $perPage = (int) $request->input('per_page', 10);
        $paginated = $perPage === -1 ? null : $query->paginate($perPage);
        $items = $paginated ? $paginated->items() : $query->get();

        $stats = BeritaAcara::query()->selectRaw(
            'COUNT(*) AS total_data,
             COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN 1 ELSE 0 END), 0) AS data_hari_ini',
            [Carbon::today(), Carbon::tomorrow()]
        )->first();
        $dataDihapus = BeritaAcara::onlyTrashed()->count();

        $meta = ['total' => count($items)];
        if ($paginated) {
            $meta = [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ];
        }

        $statsData = [
            'total_data'    => (int) ($stats->total_data ?? 0),
            'data_hari_ini' => (int) ($stats->data_hari_ini ?? 0),
            'data_dihapus'  => $dataDihapus,
        ];

        return response()->json([
            'success' => true,
            'data'    => $items,
            'stats'   => $statsData,
            'meta'    => $meta,
        ]);
    }

    /**
     * Mengambil data master dropdown lookup.
     */
    public function lookup(): JsonResponse
    {
        $users = User::select('id', 'name', 'email', 'position')
            ->orderBy('name', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data'    => [
                'users'              => $users,
                'recommended_doc_no' => $this->baService->generateRecommendedDocNo(),
                'default_revisi'     => '1.0',
                'default_berlaku'    => date('d F Y'),
            ],
        ]);
    }

    /**
     * Menyimpan data Berita Acara dan detail media baru.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $this->validatePayload($request, false);

        try {
            $bidangId = auth()->user()?->bidang_id ?? 3;
            $ba = $this->baService->createBeritaAcara($validated, $bidangId);

            return response()->json([
                'success' => true,
                'message' => 'Berita Acara Penghancuran Media berhasil disimpan.',
                'data'    => $ba,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan Berita Acara: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Menampilkan rincian tunggal Berita Acara beserta media items.
     */
    public function show($id): JsonResponse
    {
        $ba = BeritaAcara::with([
            'detailMedia',
            'pelaksana:id,name,email,position',
            'diketahui:id,name,email,position',
            'bidang:id,name,code',
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $ba,
        ]);
    }

    /**
     * Memperbarui data Berita Acara dan daftar rincian media.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $ba = BeritaAcara::findOrFail($id);
        $validated = $this->validatePayload($request, true);

        try {
            $updated = $this->baService->updateBeritaAcara($ba, $validated);

            return response()->json([
                'success' => true,
                'message' => 'Berita Acara berhasil diperbarui.',
                'data'    => $updated,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui Berita Acara: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Menghapus Berita Acara (Soft delete).
     */
    public function destroy($id): JsonResponse
    {
        $ba = BeritaAcara::findOrFail($id);
        $nomor = $ba->nomor_dokumen;

        try {
            $ba->delete();
            return response()->json([
                'success' => true,
                'message' => "Berita acara {$nomor} berhasil dihapus.",
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus berita acara: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Ekspor dokumen Berita Acara ke format DOCX resmi FR014-SMKI.
     */
    public function exportDocx(Request $request, $id = null)
    {
        $targetId = $id ?: $request->input('id');
        $query = BeritaAcara::with(['detailMedia', 'pelaksana', 'diketahui']);
        $targetBa = $targetId ? $query->findOrFail($targetId) : $query->orderBy('created_at', 'desc')->first();

        if (!$targetBa) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data berita acara untuk diekspor.',
            ], 404);
        }

        $options = [];
        if ($request->filled('no_dokumen')) {
            $options['no_dokumen'] = $request->input('no_dokumen');
        }
        if ($request->filled('no_revisi')) {
            $options['no_revisi'] = $request->input('no_revisi');
        }
        if ($request->filled('tanggal_berlaku')) {
            $options['tanggal_berlaku'] = $request->input('tanggal_berlaku');
        }

        try {
            $filePath = $this->docxService->generateDocx($targetBa, $options);
            $cleanDocNo = preg_replace('/[^A-Za-z0-9_\-]/', '_', $targetBa->nomor_dokumen ?: 'FR014');
            $filename = "FR014_Berita_Acara_Penghancuran_Media_{$cleanDocNo}_" . date('Ymd_His') . ".docx";

            return response()->download($filePath, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghasilkan dokumen FR-014: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Validasi payload form Berita Acara.
     */
    private function validatePayload(Request $request, bool $isUpdate): array
    {
        $ruleMode = $isUpdate ? 'sometimes|' : '';
        return $request->validate([
            'nomor_dokumen'        => 'nullable|string|max:100',
            'tanggal_pelaksanaan'  => "{$ruleMode}required|date",
            'alasan_penghancuran'  => "{$ruleMode}required|string",
            'id_pelaksana'         => 'nullable|exists:users,id',
            'id_diketahui'         => 'nullable|exists:users,id',
            'nama_pelaksana'       => 'nullable|string|max:255',
            'nip_pelaksana'        => 'nullable|string|max:50',
            'nama_diketahui'       => 'nullable|string|max:255',
            'nip_diketahui'        => 'nullable|string|max:50',
            'detail_media'         => "{$ruleMode}required|array|min:1",
            'detail_media.*.nama_perangkat' => 'required|string|max:255',
            'detail_media.*.spesifikasi'    => 'nullable|string|max:255',
            'detail_media.*.jenis_media'    => 'nullable|string|max:100',
            'detail_media.*.serial_number'  => 'nullable|string|max:255',
            'detail_media.*.jumlah'         => 'required|integer|min:1',
            'detail_media.*.satuan'         => 'nullable|string|max:50',
            'detail_media.*.keterangan'     => 'nullable|string',
        ], [
            'tanggal_pelaksanaan.required' => 'Tanggal pelaksanaan wajib diisi.',
            'alasan_penghancuran.required' => 'Alasan penghancuran wajib diisi.',
            'detail_media.required'        => 'Rincian media yang dihancurkan wajib diisi minimal 1 perangkat.',
            'detail_media.min'             => 'Rincian media yang dihancurkan wajib diisi minimal 1 perangkat.',
            'detail_media.*.nama_perangkat.required' => 'Nama perangkat pada setiap baris media wajib diisi.',
            'detail_media.*.jumlah.required'         => 'Jumlah perangkat wajib diisi dan minimal 1.',
        ]);
    }

    /**
     * Pencarian lintas kolom + relasi memakai subquery FK (`whereIn`).
     */
    private function applySearchFilters(Builder $query, string $search): void
    {
        $like = "%{$search}%";

        $query->where(function (Builder $q) use ($like) {
            $q->where('nomor_dokumen', 'like', $like)
                ->orWhere('alasan_penghancuran', 'like', $like)
                ->orWhere('nama_pelaksana', 'like', $like)
                ->orWhere('nama_diketahui', 'like', $like)
                ->orWhereIn('id_pelaksana', User::query()->select('id')->where('name', 'like', $like))
                ->orWhereIn('id_diketahui', User::query()->select('id')->where('name', 'like', $like))
                ->orWhereIn('id_ba', DetailMedia::query()
                    ->select('id_pelaksanaan')
                    ->where(function (Builder $m) use ($like) {
                        $m->where('nama_perangkat', 'like', $like)
                            ->orWhere('spesifikasi', 'like', $like)
                            ->orWhere('serial_number', 'like', $like)
                            ->orWhere('keterangan', 'like', $like);
                    }));
        });
    }
}
