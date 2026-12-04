<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\SmkiRekomendasiKeamananWeb;
use App\Models\SmkiRekomendasiKeamananWebChecklist;
use App\Services\SmkiRekomendasiKeamananWebDocxService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

class SmkiRekomendasiKeamananWebController extends Controller
{
    protected SmkiRekomendasiKeamananWebDocxService $docxService;

    public function __construct(SmkiRekomendasiKeamananWebDocxService $docxService)
    {
        $this->docxService = $docxService;
    }
    /**
     * Mengambil template 75 butir checklist standar A-M dari JSON.
     */
    public function templateChecklists(): JsonResponse
    {
        $jsonPath = database_path('fr041_template_items.json');
        if (!File::exists($jsonPath)) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Template 75 checklist FR-041 tidak ditemukan.',
            ], 404);
        }

        $items = json_decode(File::get($jsonPath), true);
        return response()->json([
            'status' => 'success',
            'data'   => $items,
        ]);
    }

    /**
     * Menampilkan daftar evaluasi keamanan web dengan pagination dan statistik KPI.
     */
    public function index(Request $request): JsonResponse
    {
        $search = $request->query('search');
        $perPage = (int) $request->query('per_page', 10);

        $query = SmkiRekomendasiKeamananWeb::with(['user:id,name,email', 'bidang:id,name'])
            ->withCount('checklists');

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('nama_aplikasi', 'like', "%{$search}%")
                  ->orWhere('nama_instansi', 'like', "%{$search}%")
                  ->orWhere('pic', 'like', "%{$search}%")
                  ->orWhere('no_dokumen', 'like', "%{$search}%");
            });
        }

        $formulirs = $query->latest('tanggal_penilaian')->paginate($perPage);

        // Statistik KPI Global
        $totalEvaluasi = SmkiRekomendasiKeamananWeb::count();
        $avgScore = SmkiRekomendasiKeamananWeb::avg('compliance_score') ?? 0;
        $totalDone = SmkiRekomendasiKeamananWeb::sum('total_done');
        $totalNotDone = SmkiRekomendasiKeamananWeb::sum('total_not_done');

        return response()->json([
            'status' => 'success',
            'data'   => $formulirs->items(),
            'meta'   => [
                'current_page' => $formulirs->currentPage(),
                'last_page'    => $formulirs->lastPage(),
                'per_page'     => $formulirs->perPage(),
                'total'        => $formulirs->total(),
            ],
            'stats'  => [
                'total_evaluasi' => $totalEvaluasi,
                'avg_compliance' => round($avgScore, 1),
                'total_done'     => (int) $totalDone,
                'total_not_done' => (int) $totalNotDone,
            ],
        ]);
    }

    /**
     * Menyimpan data evaluasi baru beserta 75 detail checklist.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'no_dokumen'        => 'nullable|string|max:100',
            'no_revisi'         => 'nullable|string|max:50',
            'tanggal_berlaku'   => 'nullable|date',
            'nama_instansi'     => 'required|string|max:255',
            'nama_aplikasi'     => 'required|string|max:255',
            'pic'               => 'required|string|max:150',
            'jabatan'           => 'nullable|string|max:150',
            'tanggal_penilaian' => 'required|date',
            'checklists'        => 'required|array|min:1',
            'checklists.*.kategori_kode' => 'required|string|max:2',
            'checklists.*.kategori_nama' => 'required|string|max:150',
            'checklists.*.nomor_butir'   => 'required|integer',
            'checklists.*.rekomendasi'   => 'required|string',
            'checklists.*.status'        => 'required|in:Done,Not Done,N/A',
            'checklists.*.evidence'      => 'nullable|string',
        ]);

        return DB::transaction(function () use ($validated, $request) {
            $user = $request->user();

            $header = SmkiRekomendasiKeamananWeb::create([
                'no_dokumen'        => $validated['no_dokumen'] ?? 'FR-041/KOM.03.05/SANDIKAMI',
                'no_revisi'         => $validated['no_revisi'] ?? '0.0',
                'tanggal_berlaku'   => $validated['tanggal_berlaku'] ?? null,
                'nama_instansi'     => $validated['nama_instansi'],
                'nama_aplikasi'     => $validated['nama_aplikasi'],
                'pic'               => $validated['pic'],
                'jabatan'           => $validated['jabatan'] ?? null,
                'tanggal_penilaian' => $validated['tanggal_penilaian'],
                'bidang_id'         => $user->bidang_id ?? null,
                'user_id'           => $user->id ?? null,
            ]);

            $done = 0;
            $notDone = 0;
            $na = 0;
            $checklistsData = [];

            foreach ($validated['checklists'] as $chk) {
                if ($chk['status'] === 'Done') $done++;
                elseif ($chk['status'] === 'Not Done') $notDone++;
                else $na++;

                $checklistsData[] = [
                    'rekomendasi_keamanan_web_id' => $header->id,
                    'kategori_kode'               => $chk['kategori_kode'],
                    'kategori_nama'               => $chk['kategori_nama'],
                    'nomor_butir'                 => $chk['nomor_butir'],
                    'rekomendasi'                 => $chk['rekomendasi'],
                    'status'                      => $chk['status'],
                    'evidence'                    => $chk['evidence'] ?? null,
                    'created_at'                  => now(),
                    'updated_at'                  => now(),
                ];
            }

            SmkiRekomendasiKeamananWebChecklist::insert($checklistsData);

            $denominator = $done + $notDone;
            $score = $denominator > 0 ? round(($done / $denominator) * 100, 2) : 0.00;

            $header->update([
                'total_done'       => $done,
                'total_not_done'   => $notDone,
                'total_na'         => $na,
                'compliance_score' => $score,
            ]);

            return response()->json([
                'status'  => 'success',
                'message' => 'Evaluasi keamanan web FR-041 berhasil disimpan.',
                'data'    => $header->load('checklists'),
            ], 201);
        });
    }

    /**
     * Menampilkan detail satu evaluasi beserta 75 detail checklist-nya.
     */
    public function show($id): JsonResponse
    {
        $formulir = SmkiRekomendasiKeamananWeb::with(['user:id,name,email', 'bidang:id,name', 'checklists'])
            ->findOrFail($id);

        return response()->json([
            'status' => 'success',
            'data'   => $formulir,
        ]);
    }

    /**
     * Mengupdate evaluasi FR-041.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $formulir = SmkiRekomendasiKeamananWeb::findOrFail($id);

        $validated = $request->validate([
            'no_dokumen'        => 'nullable|string|max:100',
            'no_revisi'         => 'nullable|string|max:50',
            'tanggal_berlaku'   => 'nullable|date',
            'nama_instansi'     => 'required|string|max:255',
            'nama_aplikasi'     => 'required|string|max:255',
            'pic'               => 'required|string|max:150',
            'jabatan'           => 'nullable|string|max:150',
            'tanggal_penilaian' => 'required|date',
            'checklists'        => 'required|array|min:1',
            'checklists.*.kategori_kode' => 'required|string|max:2',
            'checklists.*.kategori_nama' => 'required|string|max:150',
            'checklists.*.nomor_butir'   => 'required|integer',
            'checklists.*.rekomendasi'   => 'required|string',
            'checklists.*.status'        => 'required|in:Done,Not Done,N/A',
            'checklists.*.evidence'      => 'nullable|string',
        ]);

        return DB::transaction(function () use ($formulir, $validated) {
            $formulir->update([
                'no_dokumen'        => $validated['no_dokumen'] ?? $formulir->no_dokumen,
                'no_revisi'         => $validated['no_revisi'] ?? $formulir->no_revisi,
                'tanggal_berlaku'   => $validated['tanggal_berlaku'] ?? $formulir->tanggal_berlaku,
                'nama_instansi'     => $validated['nama_instansi'],
                'nama_aplikasi'     => $validated['nama_aplikasi'],
                'pic'               => $validated['pic'],
                'jabatan'           => $validated['jabatan'] ?? null,
                'tanggal_penilaian' => $validated['tanggal_penilaian'],
            ]);

            // Hapus checklist lama dan masukkan checklist yang diperbarui
            $formulir->checklists()->delete();

            $done = 0;
            $notDone = 0;
            $na = 0;
            $checklistsData = [];

            foreach ($validated['checklists'] as $chk) {
                if ($chk['status'] === 'Done') $done++;
                elseif ($chk['status'] === 'Not Done') $notDone++;
                else $na++;

                $checklistsData[] = [
                    'rekomendasi_keamanan_web_id' => $formulir->id,
                    'kategori_kode'               => $chk['kategori_kode'],
                    'kategori_nama'               => $chk['kategori_nama'],
                    'nomor_butir'                 => $chk['nomor_butir'],
                    'rekomendasi'                 => $chk['rekomendasi'],
                    'status'                      => $chk['status'],
                    'evidence'                    => $chk['evidence'] ?? null,
                    'created_at'                  => now(),
                    'updated_at'                  => now(),
                ];
            }

            SmkiRekomendasiKeamananWebChecklist::insert($checklistsData);

            $denominator = $done + $notDone;
            $score = $denominator > 0 ? round(($done / $denominator) * 100, 2) : 0.00;

            $formulir->update([
                'total_done'       => $done,
                'total_not_done'   => $notDone,
                'total_na'         => $na,
                'compliance_score' => $score,
            ]);

            return response()->json([
                'status'  => 'success',
                'message' => 'Evaluasi keamanan web FR-041 berhasil diperbarui.',
                'data'    => $formulir->load('checklists'),
            ]);
        });
    }

    /**
     * Menghapus evaluasi FR-041 (beserta checklist detailnya).
     */
    public function destroy($id): JsonResponse
    {
        $formulir = SmkiRekomendasiKeamananWeb::findOrFail($id);

        DB::transaction(function () use ($formulir) {
            $formulir->checklists()->delete();
            $formulir->delete(); // SoftDeletes
        });

        return response()->json([
            'status'  => 'success',
            'message' => 'Evaluasi keamanan web FR-041 berhasil dihapus.',
        ]);
    }

    /**
     * Ekspor dokumen Word (.docx) resmi FR-041.
     */
    public function exportDocx($id)
    {
        $formulir = SmkiRekomendasiKeamananWeb::with(['checklists'])->findOrFail($id);

        try {
            $filePath = $this->docxService->generateDocx($formulir);
            $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $formulir->nama_aplikasi);
            $filename = "FR-041_Rekomendasi_Keamanan_Web_{$safeName}.docx";

            return response()->download($filePath, $filename)->deleteFileAfterSend(true);
        } catch (\Exception $e) {
            return response()->json([
                'status'  => 'error',
                'message' => 'Gagal membuat dokumen FR-041: ' . $e->getMessage(),
            ], 500);
        }
    }
}

