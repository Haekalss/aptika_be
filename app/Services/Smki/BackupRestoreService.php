<?php

namespace App\Services\Smki;

use App\Models\DaftarAsetTi;
use App\Models\SmkiBackupRestoreReport;
use App\Models\SmkiDaftarAsetVirtual;
use App\Models\SmkiDaftarAsetVirtualInstance;
use App\Models\User;
use App\Services\Smki\Concerns\BackupRestoreHelpersTrait;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class BackupRestoreService
{
    use BackupRestoreHelpersTrait;

    public function save(?SmkiBackupRestoreReport $report, array $data, User $user): SmkiBackupRestoreReport
    {
        Gate::forUser($user)->authorize($report ? 'update' : 'create', $report ?? SmkiBackupRestoreReport::class);

        return DB::transaction(function () use ($report, $data, $user) {
            $current = $report
                ? SmkiBackupRestoreReport::visibleTo($user)->lockForUpdate()->findOrFail($report->id)
                : new SmkiBackupRestoreReport;
            if ($report) {
                $this->assertVersion($current, $data['version']);
                $this->assertVersion($current, $report->version);
            } else {
                $current->fill([
                    'bidang_id' => $user->bidang_id,
                    'created_by' => $user->id,
                    'unit_kerja_nama' => $user->bidang->name,
                ]);
            }

            $this->applySignatories($current, $data);
            $this->applyReportHeaderAndFinalize($current, $data, $user);

            $physical = DaftarAsetTi::where('bidang_id', $user->bidang_id)
                ->whereIn('id', array_filter(array_column($data['assets'], 'aset_ti_id')))
                ->get()
                ->keyBy('id');
            $virtualParents = SmkiDaftarAsetVirtual::visibleTo($user)
                ->where('bidang_id', $user->bidang_id)
                ->select('id');
            $virtual = SmkiDaftarAsetVirtualInstance::whereIn('daftar_aset_virtual_id', $virtualParents)
                ->whereIn('id', array_filter(array_column($data['assets'], 'virtual_instance_id')))
                ->get()
                ->keyBy('id');
            $oldAssets = $current->assets()->with('entries.attachments')->get()->keyBy('id');

            $kept = $this->syncAssets($current, $data['assets'], $oldAssets, $physical, $virtual);

            foreach ($oldAssets->except($kept) as $removed) {
                BackupRestoreAttachmentService::cleanupAfterCommit(
                    $removed->entries->flatMap(fn ($entry) => $entry->attachments->pluck('path'))->all()
                );
                $removed->delete();
            }

            return $current->load('assets.entries.attachments');
        });
    }

    private function syncAssets(
        SmkiBackupRestoreReport $current,
        array $assetsInput,
        $oldAssets,
        $physical,
        $virtual
    ): array {
        $kept = [];
        foreach ($assetsInput as $index => $input) {
            $asset = isset($input['id'])
                ? $oldAssets->get($input['id'])
                : $oldAssets->firstWhere('client_key', $input['client_key']);
            if (isset($input['id']) && !$asset) {
                $this->invalid("assets.$index.id");
            }
            $asset ??= $current->assets()->make();
            if ($asset->exists && $asset->client_key !== $input['client_key']) {
                $this->invalid("assets.$index.client_key");
            }
            $physicalId = $input['aset_ti_id'] ?? null;
            $virtualId = $input['virtual_instance_id'] ?? null;
            if ($physicalId && $virtualId) {
                $this->invalid("assets.$index.aset_ti_id");
            }

            $values = $this->resolveAssetValues($asset, $input, $physicalId, $virtualId, $physical, $virtual, $index);
            $asset->fill($values + [
                'aset_ti_id' => $physicalId,
                'virtual_instance_id' => $virtualId,
                'urutan' => $index + 1,
            ]);
            if ($current->status === 'final' && trim((string) $asset->nama_aset) === '') {
                throw ValidationException::withMessages([
                    "assets.$index.nama_aset" => 'Nama aset pada sumber data wajib lengkap sebelum Final.',
                ]);
            }
            $asset->save();
            $kept[] = $asset->id;

            $this->syncAssetEntries($current, $asset, $input['entries'] ?? [], $index);
        }

        return $kept;
    }
}
