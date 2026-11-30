<?php

namespace App\Services\Smki\Concerns;

use App\Models\SmkiBackupRestoreReport;
use App\Services\Smki\BackupRestoreAttachmentService;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

trait BackupRestoreHelpersTrait
{
    use BackupRestoreSignatoryTrait;

    protected function resolveAssetValues(
        $asset,
        array $input,
        $physicalId,
        $virtualId,
        $physical,
        $virtual,
        int $index
    ): array {
        $values = Arr::only($input, ['client_key', 'kode_aset', 'nama_aset']);
        if ($this->isSameExistingSource($asset, $physicalId, $virtualId)) {
            $values['kode_aset'] = $asset->kode_aset;
            $values['nama_aset'] = $asset->nama_aset;

            return $values;
        }

        if ($physicalId) {
            return $this->applyMasterSource($values, $physical->get($physicalId), 'kode', 'nama_aset', "assets.$index.aset_ti_id");
        }
        if ($virtualId) {
            return $this->applyMasterSource($values, $virtual->get($virtualId), 'kode_aset', 'nama_instance', "assets.$index.virtual_instance_id");
        }

        return $values;
    }

    private function isSameExistingSource($asset, $physicalId, $virtualId): bool
    {
        $hasSource = (bool) $physicalId || (bool) $virtualId;

        return $asset->exists
            && $hasSource
            && (int) $asset->aset_ti_id === (int) $physicalId
            && (int) $asset->virtual_instance_id === (int) $virtualId;
    }

    private function applyMasterSource(
        array $values,
        $source,
        string $codeProp,
        string $nameProp,
        string $errorKey
    ): array {
        if (!$source) {
            $this->invalid($errorKey);
        }
        $values['kode_aset'] = $source->{$codeProp};
        $values['nama_aset'] = $source->{$nameProp};

        return $values;
    }

    protected function syncAssetEntries(
        SmkiBackupRestoreReport $current,
        $asset,
        array $entriesInput,
        int $assetIndex
    ): void {
        $entries = $asset->relationLoaded('entries') ? $asset->entries->keyBy('id') : collect();
        $keptEntries = [];
        foreach ($entriesInput as $entryIndex => $entryInput) {
            $keptId = $this->upsertSingleEntry($current, $asset, $entries, $entryInput, $assetIndex, $entryIndex);
            if ($keptId !== null) {
                $keptEntries[] = $keptId;
            }
        }
        foreach ($entries->except($keptEntries) as $removed) {
            BackupRestoreAttachmentService::cleanupAfterCommit($removed->attachments->pluck('path')->all());
            $removed->delete();
        }
    }

    private function upsertSingleEntry(
        SmkiBackupRestoreReport $current,
        $asset,
        $entries,
        array $entryInput,
        int $assetIndex,
        int $entryIndex
    ): ?int {
        $entry = $this->locateExistingEntry($entries, $entryInput, $assetIndex, $entryIndex);
        $hasContent = $this->entryHasContent($entryInput, $entry);
        if (!$hasContent) {
            return null;
        }
        $this->validateFinalEntryFields($current, $entryInput, $assetIndex, $entryIndex);

        $target = $entry ?: $asset->entries()->make();
        $target->fill(Arr::only($entryInput, ['month', 'operation', 'result', 'performed_on', 'notes']));
        $target->save();

        return $target->id;
    }

    private function locateExistingEntry($entries, array $entryInput, int $assetIndex, int $entryIndex)
    {
        if (!isset($entryInput['id'])) {
            return $entries->first(
                fn ($item) => $item->month === (int) $entryInput['month'] && $item->operation === $entryInput['operation']
            );
        }
        $entry = $entries->get($entryInput['id']);
        $matchesSlot = $entry
            && $entry->month === (int) $entryInput['month']
            && $entry->operation === $entryInput['operation'];
        if (!$matchesSlot) {
            $this->invalid("assets.$assetIndex.entries.$entryIndex.id");
        }

        return $entry;
    }

    private function entryHasContent(array $entryInput, $entry): bool
    {
        $text = trim((string) ($entryInput['result'] ?? ''))
            . trim((string) ($entryInput['performed_on'] ?? ''))
            . trim((string) ($entryInput['notes'] ?? ''));
        $hasEvidence = $entry ? $entry->attachments->isNotEmpty() : false;

        return $text !== '' || $hasEvidence;
    }

    private function validateFinalEntryFields(
        SmkiBackupRestoreReport $current,
        array $entryInput,
        int $assetIndex,
        int $entryIndex
    ): void {
        if ($current->status !== 'final') {
            return;
        }
        $complete = filled($entryInput['result'] ?? null) && filled($entryInput['performed_on'] ?? null);
        if (!$complete) {
            throw ValidationException::withMessages([
                "assets.$assetIndex.entries.$entryIndex.performed_on" => 'Lengkapi hasil dan tanggal kegiatan sebelum Final.',
            ]);
        }
    }
}
