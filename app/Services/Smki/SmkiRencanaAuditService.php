<?php

namespace App\Services\Smki;

use App\Models\Auditee;
use App\Models\Auditor;
use App\Models\BidangAuditee;
use App\Models\DetailAudit;
use App\Models\LokasiAuditee;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SmkiRencanaAuditService
{
    public function getFilteredList(Request $request): array
    {
        $query = DetailAudit::with(['auditor', 'auditee.bidang', 'auditee.lokasi'])
            ->orderBy('tanggal_audit', 'asc')
            ->orderBy('id_detail_audit', 'desc');

        if ($request->filled('search')) {
            $this->applySearchFilters($query, trim((string) $request->input('search')));
        }
        if ($request->filled('status') && $request->input('status') !== 'ALL') {
            $query->where('status', $request->input('status'));
        }
        if ($request->filled('id_auditor')) {
            $query->where('id_auditor', $request->input('id_auditor'));
        }
        if ($request->filled('id_bidang_auditee')) {
            $query->whereIn('id_auditee', Auditee::query()
                ->select('id_auditee')
                ->where('id_bidang_auditee', $request->input('id_bidang_auditee')));
        }
        if ($request->filled('date_from')) {
            $query->where('tanggal_audit', '>=', Carbon::parse($request->input('date_from'))->startOfDay());
        }
        if ($request->filled('date_to')) {
            $query->where('tanggal_audit', '<=', Carbon::parse($request->input('date_to'))->endOfDay());
        }

        $perPage = (int) $request->input('per_page', 10);
        $paginated = $perPage === -1 ? null : $query->paginate($perPage);
        $items = $paginated ? $paginated->items() : $query->get();

        $stats = DetailAudit::query()->selectRaw(
            "COUNT(*) AS total_aktif,
             COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS total_terjadwal,
             COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS dalam_proses,
             COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS butuh_perhatian,
             COALESCE(SUM(CASE WHEN status = ? THEN 1 ELSE 0 END), 0) AS selesai",
            ['SCHEDULED', 'IN PROGRESS', 'PENDING', 'COMPLETED']
        )->first();

        return [
            'data'  => $items,
            'stats' => [
                'total_terjadwal' => (int) ($stats->total_terjadwal ?? 0),
                'dalam_proses'    => (int) ($stats->dalam_proses ?? 0),
                'butuh_perhatian' => (int) ($stats->butuh_perhatian ?? 0),
                'selesai'         => (int) ($stats->selesai ?? 0),
                'total_aktif'     => (int) ($stats->total_aktif ?? 0),
            ],
            'metadata' => [
                'no_dokumen'      => 'F05-SMKI-APTIKA',
                'no_revisi'       => '1.0',
                'tanggal_berlaku' => '20 Mei 2024',
                'judul_formulir'  => 'Formulir Rencana Audit Internal SMKI',
            ],
            'meta' => $paginated ? [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ] : ['total' => count($items)],
        ];
    }

    public function getLookupData(): array
    {
        return [
            'auditors'       => Auditor::select('id_auditor', 'nama_auditor', 'nip_auditor')->orderBy('nama_auditor', 'asc')->get(),
            'bidang_auditee' => BidangAuditee::select('id_bidang_auditee', 'bidang_auditee')->orderBy('bidang_auditee', 'asc')->get(),
            'lokasi_auditee' => LokasiAuditee::select('id_lokasi_auditee', 'lokasi_auditee')->orderBy('lokasi_auditee', 'asc')->get(),
            'standard_clauses' => [
                'Klausul 4.1 - Memahami Organisasi dan Konteksnya',
                'Klausul 5.1 - Kepemimpinan dan Komitmen',
                'Klausul 5.2 - Kebijakan Keamanan Informasi',
                'Klausul 6.1 - Tindakan untuk Mengatasi Risiko dan Peluang',
                'Klausul 7.2 - Kompetensi Sumber Daya Manusia',
                'Klausul 7.5 - Informasi Terdokumentasi',
                'Klausul 8.1 - Perencanaan dan Pengendalian Operasional',
                'Klausul 9.2 - Audit Internal & Tinjauan Manajemen',
                'Klausul 10.1 - Peningkatan Berkelanjutan & Tindakan Korektif',
                'A.5.1 - Kebijakan Keamanan Informasi & Prosedur Evaluasi Keamanan',
                'A.8.1 - Tanggung Jawab Aset & Klasifikasi Informasi',
                'A.9.2 - Pengelolaan Akses Pengguna & Otentikasi Terpusat',
                'A.12.1 - Prosedur Operasi Keamanan',
                'A.13.1 - Manajemen Keamanan Jaringan Komunikasi',
                'A.14.2 - Keamanan dalam Pengembangan dan Dukungan Sistem',
            ],
            'default_meta' => [
                'no_dokumen'      => 'F05-SMKI-APTIKA',
                'no_revisi'       => '1.0',
                'tanggal_berlaku' => '20 Mei 2024',
            ],
        ];
    }

    public function createRencana(Request $request): DetailAudit
    {
        return DB::transaction(function () use ($request) {
            $auditorId = $this->resolveAuditorId($request);
            $bidangId = $this->resolveBidangId($request);
            $lokasiId = $this->resolveLokasiId($request);

            $auditee = Auditee::firstOrCreate([
                'id_bidang_auditee' => $bidangId,
                'id_lokasi_auditee' => $lokasiId,
            ]);

            $kodeProsedur = $request->input('kode_prosedur') ?: ('SMKI-PROC-' . str_pad((string) (DetailAudit::count() + 1), 3, '0', STR_PAD_LEFT));

            $detailAudit = DetailAudit::create([
                'id_auditor'    => $auditorId,
                'id_auditee'    => $auditee->id_auditee,
                'kontrol_SMKI'  => trim($request->input('kontrol_SMKI')),
                'tanggal_audit' => $request->input('tanggal_audit'),
                'kode_prosedur' => $kodeProsedur,
                'status'        => $request->input('status', 'SCHEDULED'),
                'catatan'       => $request->input('catatan'),
            ]);

            return $detailAudit->load(['auditor', 'auditee.bidang', 'auditee.lokasi']);
        });
    }

    public function updateRencana(Request $request, DetailAudit $detailAudit): DetailAudit
    {
        return DB::transaction(function () use ($request, $detailAudit) {
            if ($request->filled('id_auditor')) {
                $detailAudit->id_auditor = $request->input('id_auditor');
            } elseif ($request->filled('nama_auditor')) {
                $detailAudit->id_auditor = Auditor::firstOrCreate(['nama_auditor' => trim($request->input('nama_auditor'))])->id_auditor;
            }

            $currentAuditee = $detailAudit->auditee;
            $bidangId = $this->resolveBidangId($request, $currentAuditee?->id_bidang_auditee);
            $lokasiId = $this->resolveLokasiId($request, $currentAuditee?->id_lokasi_auditee);

            if ($bidangId && $lokasiId) {
                $auditee = Auditee::firstOrCreate(['id_bidang_auditee' => $bidangId, 'id_lokasi_auditee' => $lokasiId]);
                $detailAudit->id_auditee = $auditee->id_auditee;
            }

            $detailAudit->kontrol_SMKI = trim($request->input('kontrol_SMKI'));
            $detailAudit->tanggal_audit = $request->input('tanggal_audit');
            if ($request->filled('kode_prosedur')) {
                $detailAudit->kode_prosedur = trim($request->input('kode_prosedur'));
            }
            if ($request->filled('status')) {
                $detailAudit->status = $request->input('status');
            }
            if ($request->has('catatan')) {
                $detailAudit->catatan = $request->input('catatan');
            }

            $detailAudit->save();
            return $detailAudit->load(['auditor', 'auditee.bidang', 'auditee.lokasi']);
        });
    }

    private function resolveAuditorId(Request $request): int
    {
        if ($request->filled('id_auditor')) {
            return (int) $request->input('id_auditor');
        }
        if ($request->filled('nama_auditor')) {
            return Auditor::firstOrCreate(
                ['nama_auditor' => trim($request->input('nama_auditor'))],
                ['nip_auditor' => trim($request->input('nip_auditor', ''))]
            )->id_auditor;
        }
        $first = Auditor::first();
        return $first ? $first->id_auditor : Auditor::create(['nama_auditor' => 'Auditor Internal SMKI', 'nip_auditor' => '-'])->id_auditor;
    }

    private function resolveBidangId(Request $request, ?int $default = null): int
    {
        if ($request->filled('id_bidang_auditee')) {
            return (int) $request->input('id_bidang_auditee');
        }
        if ($request->filled('bidang_auditee')) {
            return BidangAuditee::firstOrCreate(['bidang_auditee' => trim($request->input('bidang_auditee'))])->id_bidang_auditee;
        }
        if ($default !== null) {
            return $default;
        }
        $first = BidangAuditee::first();
        return $first ? $first->id_bidang_auditee : BidangAuditee::create(['bidang_auditee' => 'Bidang Aptika'])->id_bidang_auditee;
    }

    private function resolveLokasiId(Request $request, ?int $default = null): int
    {
        if ($request->filled('id_lokasi_auditee')) {
            return (int) $request->input('id_lokasi_auditee');
        }
        if ($request->filled('lokasi_auditee')) {
            return LokasiAuditee::firstOrCreate(['lokasi_auditee' => trim($request->input('lokasi_auditee'))])->id_lokasi_auditee;
        }
        if ($default !== null) {
            return $default;
        }
        $first = LokasiAuditee::first();
        return $first ? $first->id_lokasi_auditee : LokasiAuditee::create(['lokasi_auditee' => 'Gedung Diskominfo'])->id_lokasi_auditee;
    }

    private function applySearchFilters(Builder $query, string $search): void
    {
        $like = "%{$search}%";
        $auditorIds = Auditor::query()->select('id_auditor')
            ->where('nama_auditor', 'like', $like)
            ->orWhere('nip_auditor', 'like', $like);

        $bidangIds = BidangAuditee::query()->select('id_bidang_auditee')->where('bidang_auditee', 'like', $like);
        $lokasiIds = LokasiAuditee::query()->select('id_lokasi_auditee')->where('lokasi_auditee', 'like', $like);
        $auditeeIds = Auditee::query()->select('id_auditee')
            ->whereIn('id_bidang_auditee', $bidangIds)
            ->orWhereIn('id_lokasi_auditee', $lokasiIds);

        $query->where(function (Builder $q) use ($like, $auditorIds, $auditeeIds) {
            $q->where('kontrol_SMKI', 'like', $like)
                ->orWhere('kode_prosedur', 'like', $like)
                ->orWhere('catatan', 'like', $like)
                ->orWhereIn('id_auditor', $auditorIds)
                ->orWhereIn('id_auditee', $auditeeIds);
        });
    }
}
