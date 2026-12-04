<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\DetailAudit;
use App\Services\Smki\SmkiRencanaAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class SmkiRencanaAuditController extends Controller
{
    public function __construct(
        private SmkiRencanaAuditService $service
    ) {
    }

    public function index(Request $request)
    {
        $result = $this->service->getFilteredList($request);

        return response()->json([
            'success'  => true,
            'data'     => $result['data'],
            'stats'    => $result['stats'],
            'metadata' => $result['metadata'],
            'meta'     => $result['meta'],
        ]);
    }

    public function lookup()
    {
        return response()->json([
            'success' => true,
            'data'    => $this->service->getLookupData(),
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'kontrol_SMKI'      => 'required|string',
            'tanggal_audit'     => 'required|date',
            'id_auditor'        => 'nullable|exists:auditor,id_auditor',
            'nama_auditor'      => 'nullable|string|max:255',
            'nip_auditor'       => 'nullable|string|max:100',
            'id_bidang_auditee' => 'nullable|exists:bidang_auditee,id_bidang_auditee',
            'bidang_auditee'    => 'nullable|string|max:255',
            'id_lokasi_auditee' => 'nullable|exists:lokasi_auditee,id_lokasi_auditee',
            'lokasi_auditee'    => 'nullable|string|max:255',
            'kode_prosedur'     => 'nullable|string|max:100',
            'status'            => 'nullable|string|in:SCHEDULED,IN PROGRESS,PENDING,COMPLETED',
            'catatan'           => 'nullable|string',
        ], [
            'kontrol_SMKI.required'  => 'Persyaratan / Kontrol / Prosedur SMKI wajib diisi.',
            'tanggal_audit.required' => 'Tanggal audit wajib diisi.',
            'tanggal_audit.date'     => 'Format tanggal audit tidak valid.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $detailAudit = $this->service->createRencana($request);
            return response()->json([
                'success' => true,
                'message' => 'Rencana Audit berhasil ditambahkan!',
                'data'    => $detailAudit,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menyimpan rencana audit: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function show($id)
    {
        $audit = DetailAudit::with(['auditor', 'auditee.bidang', 'auditee.lokasi'])->find($id);
        if (!$audit) {
            return response()->json([
                'success' => false,
                'message' => 'Data Rencana Audit tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'data'    => $audit,
        ]);
    }

    public function update(Request $request, $id)
    {
        $detailAudit = DetailAudit::find($id);
        if (!$detailAudit) {
            return response()->json([
                'success' => false,
                'message' => 'Data Rencana Audit tidak ditemukan.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'kontrol_SMKI'      => 'required|string',
            'tanggal_audit'     => 'required|date',
            'id_auditor'        => 'nullable|exists:auditor,id_auditor',
            'nama_auditor'      => 'nullable|string|max:255',
            'id_bidang_auditee' => 'nullable|exists:bidang_auditee,id_bidang_auditee',
            'bidang_auditee'    => 'nullable|string|max:255',
            'id_lokasi_auditee' => 'nullable|exists:lokasi_auditee,id_lokasi_auditee',
            'lokasi_auditee'    => 'nullable|string|max:255',
            'kode_prosedur'     => 'nullable|string|max:100',
            'status'            => 'nullable|string|in:SCHEDULED,IN PROGRESS,PENDING,COMPLETED',
            'catatan'           => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors'  => $validator->errors(),
            ], 422);
        }

        try {
            $updated = $this->service->updateRencana($request, $detailAudit);
            return response()->json([
                'success' => true,
                'message' => 'Rencana Audit berhasil diperbarui!',
                'data'    => $updated,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memperbarui rencana audit: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroy($id)
    {
        $detailAudit = DetailAudit::find($id);
        if (!$detailAudit) {
            return response()->json([
                'success' => false,
                'message' => 'Data Rencana Audit tidak ditemukan.',
            ], 404);
        }

        try {
            $detailAudit->delete();
            return response()->json([
                'success' => true,
                'message' => 'Data Rencana Audit berhasil dihapus.',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal menghapus data: ' . $e->getMessage(),
            ], 500);
        }
    }
}
