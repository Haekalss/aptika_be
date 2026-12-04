<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\SmkiNotulen;
use App\Models\SmkiNotulenAgenda;
use App\Models\SmkiNotulenPeserta;
use App\Services\Smki\SmkiNotulenService;
use App\Services\SmkiNotulenDocxService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class SmkiNotulenController extends Controller
{
    public function __construct(
        protected SmkiNotulenDocxService $docxService,
        protected SmkiNotulenService $service
    ) {
    }

    public static function getDefaultAgendas(): array
    {
        return SmkiNotulenService::getDefaultAgendas();
    }

    public function lookup()
    {
        return response()->json([
            'success' => true,
            'data'    => $this->service->getLookupData(),
        ]);
    }

    public function index(Request $request)
    {
        return response()->json([
            'success' => true,
            'data'    => $this->service->getFilteredList($request),
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nomor_notulen'    => 'required|string|unique:smki_notulens,nomor_notulen',
            'judul_rapat'      => 'required|string',
            'tanggal'          => 'required|date',
            'waktu_mulai'      => 'required|string',
            'waktu_selesai'    => 'required|string',
            'tempat'           => 'required|string',
            'notulis'          => 'required|string',
            'notulis_nip'      => 'nullable|string|max:50',
            'koordinator_smki' => 'required|string',
            'koordinator_nip'  => 'nullable|string|max:50',
            'pesertas'         => 'required|array|min:1',
            'pesertas.*.nama'    => 'required|string',
            'pesertas.*.jabatan' => 'required|string',
            'agendas'          => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal, silakan periksa input Anda.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $notulen = $this->service->createNotulen($request);
            return response()->json([
                'success' => true,
                'message' => 'Notulen Management Review berhasil disimpan!',
                'data'    => $notulen,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan notulen: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        $notulen = SmkiNotulen::with(['pesertas', 'agendas'])->find($id);
        if (!$notulen) {
            return response()->json([
                'success' => false,
                'message' => 'Data Notulen tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $notulen,
        ]);
    }

    public function update(Request $request, $id)
    {
        $notulen = SmkiNotulen::find($id);
        if (!$notulen) {
            return response()->json([
                'success' => false,
                'message' => 'Data Notulen tidak ditemukan.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'nomor_notulen'    => 'required|string|unique:smki_notulens,nomor_notulen,' . $id,
            'judul_rapat'      => 'required|string',
            'tanggal'          => 'required|date',
            'waktu_mulai'      => 'required|string',
            'waktu_selesai'    => 'required|string',
            'tempat'           => 'required|string',
            'notulis'          => 'required|string',
            'notulis_nip'      => 'nullable|string|max:50',
            'koordinator_smki' => 'required|string',
            'koordinator_nip'  => 'nullable|string|max:50',
            'pesertas'         => 'required|array|min:1',
            'agendas'          => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validasi gagal, silakan periksa input Anda.',
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $updated = $this->service->updateNotulen($request, $notulen);
            return response()->json([
                'success' => true,
                'message' => 'Notulen berhasil diperbarui!',
                'data'    => $updated,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui notulen: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        $notulen = SmkiNotulen::withTrashed()->find($id);
        if (!$notulen) {
            return response()->json([
                'success' => false,
                'message' => 'Data Notulen tidak ditemukan.',
            ], 404);
        }

        try {
            DB::transaction(function () use ($notulen) {
                SmkiNotulenPeserta::where('smki_notulen_id', $notulen->id)->delete();
                SmkiNotulenAgenda::where('smki_notulen_id', $notulen->id)->delete();
                $notulen->forceDelete();
            });

            return response()->json([
                'success' => true,
                'message' => 'Notulen berhasil dihapus permanen dari database.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus notulen: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function exportDocx($id)
    {
        $notulen = SmkiNotulen::with(['pesertas', 'agendas'])->find($id);
        if (!$notulen) {
            return response()->json([
                'success' => false,
                'message' => 'Data Notulen tidak ditemukan.',
            ], 404);
        }

        try {
            $docxPath = $this->docxService->generateDocx($notulen);
            $cleanNomor = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $notulen->nomor_notulen ?: 'FR-011');
            $fileName = 'FR-011_' . $cleanNomor . '.docx';

            return response()->download($docxPath, $fileName, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            ])->deleteFileAfterSend(true);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal mengekspor dokumen Word: ' . $e->getMessage(),
            ], 500);
        }
    }
}
