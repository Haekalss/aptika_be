<?php

namespace App\Services\Smki\Concerns;

use App\Models\Pegawai;
use App\Models\SmkiBackupRestoreReport;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

trait BackupRestoreSignatoryTrait
{
    protected function applySignatories(SmkiBackupRestoreReport $current, array $data): void
    {
        $refresh = (array) ($data['refresh_signatories'] ?? []);
        if ($current->status === 'final' && $refresh !== []) {
            throw ValidationException::withMessages([
                'refresh_signatories' => 'Identitas dokumen Final tidak dapat disinkronkan ulang dari master.',
            ]);
        }
        foreach (['pelaksana', 'penanggung_jawab'] as $role) {
            $this->syncSingleSignatory($current, $data, $role, $refresh);
        }
    }

    private function syncSingleSignatory(
        SmkiBackupRestoreReport $current,
        array $data,
        string $role,
        array $refresh
    ): void {
        $id = $data[$role . '_pegawai_id'] ?? null;
        $unchanged = $current->exists
            && (int) $current->{$role . '_pegawai_id'} === (int) $id
            && !in_array($role, $refresh, true);
        if ($unchanged) {
            return;
        }
        $pegawai = $id ? Pegawai::findOrFail($id) : null;
        $current->{$role . '_pegawai_id'} = $id;
        foreach (['nama', 'nip', 'jabatan', 'pangkat'] as $field) {
            $current->{$role . '_' . $field} = $pegawai?->{$field};
        }
    }

    protected function applyReportHeaderAndFinalize(
        SmkiBackupRestoreReport $current,
        array $data,
        User $user
    ): void {
        $current->fill(Arr::only($data, ['tahun', 'nomor_dokumen', 'nomor_revisi', 'tanggal_terbit']));
        $isFinal = $current->status === 'final' || !empty($data['finalize']);
        $current->status = $isFinal ? 'final' : 'draft';
        if ($isFinal) {
            $this->assertFinalSignatoryFields($current);
            $current->finalized_at = $current->finalized_at ?: now();
        } else {
            $current->finalized_at = null;
        }
        $current->updated_by = $user->id;
        $current->version = ((int) $current->version) + 1;
        $current->save();
    }

    protected function assertFinalSignatoryFields(SmkiBackupRestoreReport $current): void
    {
        $labels = ['pelaksana' => 'Pelaksana', 'penanggung_jawab' => 'Penanggung Jawab'];
        $identityErrors = [];
        foreach ($labels as $role => $label) {
            $missing = $this->findMissingSignatoryFields($current, $role);
            if ($missing !== '') {
                $identityErrors[$role . '_pegawai_id'] = "$label belum lengkap: $missing. Lengkapi master pegawai, lalu perbarui identitas draf sebelum Final.";
            }
        }
        if ($identityErrors !== []) {
            throw ValidationException::withMessages($identityErrors);
        }
    }

    private function findMissingSignatoryFields(SmkiBackupRestoreReport $current, string $role): string
    {
        $fieldLabels = ['nama' => 'nama', 'nip' => 'NIP', 'jabatan' => 'jabatan', 'pangkat' => 'pangkat'];
        $missing = [];
        foreach ($fieldLabels as $field => $display) {
            if (trim((string) $current->{$role . '_' . $field}) === '') {
                $missing[] = $display;
            }
        }

        return implode(', ', $missing);
    }

    protected function assertVersion(SmkiBackupRestoreReport $current, $version): void
    {
        if ((int) $current->version !== (int) $version) {
            throw ValidationException::withMessages([
                'version' => 'Data telah diperbarui oleh pengguna lain. Muat ulang halaman untuk melihat data terbaru.',
            ]);
        }
    }

    protected function invalid(string $attribute, string $rule = 'exists'): void
    {
        throw ValidationException::withMessages([
            $attribute => trans("validation.$rule", ['attribute' => $attribute]),
        ]);
    }
}
