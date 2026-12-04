<?php

namespace App\Services\Smki;

use App\Models\DaftarAsetTi;
use App\Models\DataCenterAsset;
use App\Models\LaporanKerusakanDataCenter;
use App\Models\Pegawai;
use App\Models\User;
use App\Services\Smki\Concerns\LaporanKerusakanServiceHelpersTrait;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SmkiLaporanKerusakanService
{
    use LaporanKerusakanServiceHelpersTrait;

    public function getLookupData(): array
    {
        DataCenterAsset::ensureDefaultAssets();
        $tiCount = DaftarAsetTi::count();
        if (DataCenterAsset::count() < $tiCount) {
            DataCenterAsset::syncFromDaftarAsetTi();
        }

        $users = User::select('id', 'name', 'email', 'role')->orderBy('name', 'asc')->get();

        return [
            'assets' => DataCenterAsset::orderBy('nama_aset', 'asc')->get(),
            'users' => $users,
            'supervisors' => $this->querySupervisors($users),
            'pegawais' => Pegawai::select('id', 'nama', 'nip', 'jabatan')->orderBy('nama', 'asc')->get(),
            'master_pjs' => DB::table('aset_ti_penanggung_jawabs')->select('id', 'nama_pj')->orderBy('nama_pj', 'asc')->get(),
            'ti_assets' => DaftarAsetTi::select('id', 'nama_aset', 'kode', 'lokasi', 'no_seri')->orderBy('nama_aset', 'asc')->get(),
            'statuses' => ['Baru', 'Diproses', 'Selesai', 'Closed'],
            'default_meta' => [
                'no_dokumen' => 'F24-SMKI',
                'no_revisi' => '1.0',
                'tanggal_berlaku' => '2022-01-20',
            ],
        ];
    }

    public function resolveAsset($asetId): ?DataCenterAsset
    {
        $asset = DataCenterAsset::find($asetId);
        if ($asset) {
            return $asset;
        }
        $ti = DaftarAsetTi::find($asetId);

        return $ti ? DataCenterAsset::syncFromDaftarAsetTi($ti) : null;
    }

    public function isAdminUser(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->role === 'admin' || str_contains(strtolower((string) $user->email), 'admin');
    }

    public function generateNomorLaporan(): string
    {
        $yearMonth = date('Ym');
        $latest = LaporanKerusakanDataCenter::where('nomor_laporan', 'like', "LKR-{$yearMonth}-%")
            ->orderBy('id', 'desc')
            ->first();
        $parts = explode('-', (string) $latest?->nomor_laporan);
        $sequence = isset($parts[2]) ? intval($parts[2]) + 1 : 1;

        return sprintf('LKR-%s-%04d', $yearMonth, $sequence);
    }

    public function ensureDocMetaColumns(): bool
    {
        if (Schema::hasColumn('laporan_kerusakan_data_centers', 'no_dokumen')) {
            return true;
        }
        try {
            Schema::table('laporan_kerusakan_data_centers', function (Blueprint $table) {
                $table->string('no_dokumen', 100)->default('F24-SMKI')->nullable();
                $table->string('no_revisi', 50)->default('1.0')->nullable();
                $table->date('tanggal_berlaku')->nullable();
            });

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function createReport(array $validated, ?User $user, DataCenterAsset $asset): LaporanKerusakanDataCenter
    {
        $rawStatus = $validated['status'] ?? 'Baru';
        $status = (!$this->isAdminUser($user) && $rawStatus === 'Closed') ? 'Selesai' : $rawStatus;

        $reportData = $this->buildCreateReportPayload(
            $validated,
            $user,
            $asset,
            $this->generateNomorLaporan(),
            $status
        );

        $report = LaporanKerusakanDataCenter::create($reportData);

        if (!in_array($status, ['Closed', 'Selesai'], true)) {
            $asset->update(['status_operasional' => 'Maintenance']);
        }

        $this->recordReportHistory(
            $report->id,
            $user?->id,
            'Pembuatan Laporan Kerusakan',
            null,
            $status,
            'Laporan berhasil dibuat via Sistem SMKI Aptika.'
        );

        return $report;
    }

    public function updateReport(LaporanKerusakanDataCenter $report, array $validated, ?User $user): void
    {
        $oldStatus = $report->status;
        if (!$this->isAdminUser($user) && ($validated['status'] ?? null) === 'Closed') {
            unset($validated['status']);
        }

        $this->applyReportUpdates($report, $validated);

        $newStatus = $validated['status'] ?? $report->status;
        if ($newStatus === 'Selesai' && $oldStatus !== 'Selesai') {
            $report->tanggal_selesai_aktual = now();
        }

        $report->update($validated);

        if ($oldStatus !== $newStatus) {
            $this->recordReportHistory(
                $report->id,
                $user?->id,
                'Pembaruan Status Laporan',
                $oldStatus,
                $newStatus,
                'Status laporan diperbarui menjadi ' . $newStatus
            );
        }
    }
}
