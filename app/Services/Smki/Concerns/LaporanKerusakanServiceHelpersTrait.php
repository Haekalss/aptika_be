<?php

namespace App\Services\Smki\Concerns;

use App\Models\DataCenterAsset;
use App\Models\LaporanKerusakanDataCenter;
use App\Models\LaporanKerusakanHistory;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

trait LaporanKerusakanServiceHelpersTrait
{
    protected function querySupervisors($fallbackUsers)
    {
        $supervisors = User::where(function ($q) {
            $q->where('role', 'admin')
                ->orWhere('role', 'supervisor')
                ->orWhere('email', 'like', '%admin%');
        })->select('id', 'name', 'email', 'role')->orderBy('name', 'asc')->get();

        return $supervisors->isEmpty() ? $fallbackUsers : $supervisors;
    }

    protected function buildCreateReportPayload(
        array $validated,
        ?User $user,
        DataCenterAsset $asset,
        string $nomorLaporan,
        string $status
    ): array {
        $pjUser = $this->findOptionalUser($validated['penanggung_jawab_id'] ?? $asset->penanggung_jawab_id);
        $spUser = $this->findOptionalUser($validated['supervisor_id'] ?? null);

        $reportData = [
            'nomor_laporan' => $nomorLaporan,
            'tanggal' => $validated['tanggal'],
            'jam' => $validated['jam'] ?? date('H.i') . ' WIB',
            'aset_id' => $asset->id,
            'nama_aset' => $asset->nama_aset,
            'kode_aset' => $asset->kode_aset,
            'lokasi_rak' => $asset->lokasi_rak,
            'jenis_kerusakan' => $validated['jenis_kerusakan'],
            'penyebab' => $validated['penyebab'] ?? null,
            'uraian_tindakan' => $validated['uraian_tindakan'] ?? null,
            'target_selesai' => $validated['target_selesai'] ?? null,
            'pelapor_id' => $user?->id,
            'pelapor_nama' => $this->resolvePelaporNama($validated, $user),
            'penanggung_jawab_id' => $pjUser?->id,
            'penanggung_jawab_nama' => $pjUser?->name ?: $asset->penanggung_jawab_default,
            'supervisor_id' => $spUser?->id ?: ($validated['supervisor_id'] ?? null),
            'supervisor_nama' => $validated['supervisor_nama'] ?? $spUser?->name,
            'status' => $status,
        ];

        return $this->appendDocMetaToPayload($reportData, $validated);
    }

    private function resolvePelaporNama(array $validated, ?User $user): string
    {
        $custom = $this->isAdminUser($user) ? trim((string) ($validated['pelapor_nama'] ?? '')) : '';
        if ($custom !== '') {
            return $custom;
        }

        return $user?->name ?: 'Teknisi Data Center';
    }

    private function appendDocMetaToPayload(array $reportData, array $validated): array
    {
        if ($this->ensureDocMetaColumns()) {
            $reportData['no_dokumen'] = trim((string) ($validated['no_dokumen'] ?? '')) ?: 'F24-SMKI';
            $reportData['no_revisi'] = trim((string) ($validated['no_revisi'] ?? '')) ?: '1.0';
            $reportData['tanggal_berlaku'] = $validated['tanggal_berlaku'] ?? '2022-01-20';
        }

        return $reportData;
    }

    private function findOptionalUser($userId): ?User
    {
        return $userId ? User::find($userId) : null;
    }

    protected function applyReportUpdates(LaporanKerusakanDataCenter $report, array &$validated): void
    {
        $newAssetId = $validated['aset_id'] ?? null;
        if ($newAssetId && $newAssetId != $report->aset_id) {
            $this->syncReportAssetFields($report, $newAssetId);
        }

        if (array_key_exists('penanggung_jawab_id', $validated)) {
            $report->penanggung_jawab_nama = $this->findOptionalUser($validated['penanggung_jawab_id'])?->name;
        }

        $this->applySupervisorUpdate($report, $validated);

        if (!Schema::hasColumn('laporan_kerusakan_data_centers', 'no_dokumen')) {
            unset($validated['no_dokumen'], $validated['no_revisi'], $validated['tanggal_berlaku']);
        }
    }

    private function syncReportAssetFields(LaporanKerusakanDataCenter $report, $asetId): void
    {
        $asset = $this->resolveAsset($asetId);
        if ($asset) {
            $report->aset_id = $asset->id;
            $report->nama_aset = $asset->nama_aset;
            $report->kode_aset = $asset->kode_aset;
            $report->lokasi_rak = $asset->lokasi_rak;
        }
    }

    private function applySupervisorUpdate(LaporanKerusakanDataCenter $report, array $validated): void
    {
        if (array_key_exists('supervisor_id', $validated)) {
            $spUser = $this->findOptionalUser($validated['supervisor_id']);
            $report->supervisor_id = $spUser?->id;
            $report->supervisor_nama = $validated['supervisor_nama'] ?? $spUser?->name;
        } elseif (array_key_exists('supervisor_nama', $validated)) {
            $report->supervisor_nama = $validated['supervisor_nama'];
        }
    }

    protected function recordReportHistory(
        int $laporanId,
        ?int $userId,
        string $action,
        ?string $statusFrom,
        string $statusTo,
        string $catatan
    ): void {
        LaporanKerusakanHistory::create([
            'laporan_id' => $laporanId,
            'user_id' => $userId,
            'action' => $action,
            'status_from' => $statusFrom,
            'status_to' => $statusTo,
            'catatan' => $catatan,
        ]);
    }
}
