<?php

namespace App\Services\Smki;

use App\Models\Auditor;
use App\Models\BidangAuditee;
use App\Models\Pegawai;
use Illuminate\Support\Facades\Schema;

class SmkiLaporanAuditTahunanService
{
    public function resolveLookupAuditors()
    {
        $hasTable = Schema::hasTable('auditor');
        $auditors = $hasTable ? Auditor::select('id_auditor', 'nama_auditor', 'nip_auditor')->orderBy('nama_auditor')->get() : collect();
        if ($auditors->isNotEmpty()) {
            return $auditors;
        }
        $defaultAuditors = [
            ['nama_auditor' => 'Dr. Budi Santoso', 'nip_auditor' => '197501011998021001'],
            ['nama_auditor' => 'Siti Nurhaliza', 'nip_auditor' => '198503152010012002'],
            ['nama_auditor' => 'Ahmad Wijaya', 'nip_auditor' => '198811202015011003'],
            ['nama_auditor' => 'Eka Putri', 'nip_auditor' => '199205122018022001'],
            ['nama_auditor' => 'Rudi Hartono', 'nip_auditor' => '198701201992031001'],
        ];
        if (!$hasTable) {
            return collect($defaultAuditors)->map(fn ($d, $i) => array_merge(['id_auditor' => $i + 1], $d));
        }
        foreach ($defaultAuditors as $da) {
            Auditor::firstOrCreate(['nama_auditor' => $da['nama_auditor']], $da);
        }
        return Auditor::select('id_auditor', 'nama_auditor', 'nip_auditor')->orderBy('nama_auditor')->get();
    }

    public function resolveLookupBidang()
    {
        $hasTable = Schema::hasTable('bidang_auditee');
        $bidang = $hasTable ? BidangAuditee::select('id_bidang_auditee', 'bidang_auditee')->orderBy('bidang_auditee')->get() : collect();
        if ($bidang->isNotEmpty()) {
            return $bidang;
        }
        $defaultBidang = [
            ['bidang_auditee' => 'Sekretariat'],
            ['bidang_auditee' => 'Bidang E-Government'],
            ['bidang_auditee' => 'Bidang Aplikasi Informatika'],
            ['bidang_auditee' => 'Bidang Informasi dan Komunikasi Publik'],
            ['bidang_auditee' => 'Bidang Persandian dan Keamanan Informasi'],
            ['bidang_auditee' => 'Bidang Statistik'],
            ['bidang_auditee' => 'UPTD Pusat Layanan Digital'],
        ];
        if (!$hasTable) {
            return collect($defaultBidang)->map(fn ($d, $i) => array_merge(['id_bidang_auditee' => $i + 1], $d));
        }
        foreach ($defaultBidang as $db) {
            BidangAuditee::firstOrCreate(['bidang_auditee' => $db['bidang_auditee']], $db);
        }
        return BidangAuditee::select('id_bidang_auditee', 'bidang_auditee')->orderBy('bidang_auditee')->get();
    }

    public function resolveLookupPegawai()
    {
        $pegawai = Schema::hasTable('pegawai')
            ? Pegawai::select('id', 'nama', 'nip', 'jabatan', 'role')->orderBy('nama')->get()
            : collect();
        if ($pegawai->isNotEmpty()) {
            return $pegawai;
        }
        return collect([
            ['id' => 1, 'nama' => 'Ahmad Fauzi, S.T., M.Kom.', 'nip' => '198001012005011001', 'jabatan' => 'Kepala Bidang Aplikasi Informatika', 'role' => 'Kepala Bidang'],
            ['id' => 2, 'nama' => 'Budi Santoso, S.Kom.', 'nip' => '198502022010011002', 'jabatan' => 'Pengelola SMKI / Sandiman', 'role' => 'Pegawai'],
            ['id' => 3, 'nama' => 'Irna Lestari, S.Si.', 'nip' => '198703032011012003', 'jabatan' => 'Pranata Komputer Ahli Muda', 'role' => 'Pegawai'],
            ['id' => 4, 'nama' => 'Rian Hidayat, M.T.', 'nip' => '199004042015011004', 'jabatan' => 'Auditor TI Internal', 'role' => 'Pegawai'],
        ]);
    }

    public function createObjekAuditWithRelations($laporan, array $o): void
    {
        $objek = $laporan->objekAudit()->create([
            'kode_objek' => $o['kode_objek'] ?? null,
            'objek_audit' => $o['objek_audit'],
            'ruang_lingkup' => $o['ruang_lingkup'] ?? null,
            'unit_kerja' => $o['unit_kerja'] ?? null,
        ]);
        foreach ($o['klausul'] ?? [] as $k) {
            $name = is_array($k) ? ($k['klausul_annex'] ?? null) : $k;
            if ($name) {
                $objek->klausul()->create([
                    'klausul_annex' => $name,
                    'uraian_klausul' => is_array($k) ? ($k['uraian_klausul'] ?? null) : null,
                ]);
            }
        }
        foreach ($o['jadwal'] ?? [] as $j) {
            $bulan = (int) (is_array($j) ? ($j['bulan'] ?? 0) : $j);
            if ($bulan >= 1 && $bulan <= 12) {
                $objek->jadwal()->create(['bulan' => $bulan]);
            }
        }
    }
}
