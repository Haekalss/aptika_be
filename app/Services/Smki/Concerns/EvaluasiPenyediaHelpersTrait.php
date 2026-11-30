<?php

namespace App\Services\Smki\Concerns;

use App\Models\SmkiEvaluasiKriteria;
use App\Models\SmkiEvaluasiPenyedia;
use App\Models\SmkiEvaluasiPenyediaLog;
use App\Models\SmkiEvaluasiPenyediaPenilaian;
use App\Models\SmkiPenyediaJasa;
use App\Models\SmkiRekomendasiEvaluasi;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

trait EvaluasiPenyediaHelpersTrait
{
    public function ajukan(
        SmkiEvaluasiPenyedia $record,
        int $adminId,
        ?int $version,
        User $user
    ): SmkiEvaluasiPenyedia {
        return DB::transaction(function () use ($record, $adminId, $version, $user): SmkiEvaluasiPenyedia {
            $locked = $this->lock($record, $user, 'ajukan', $version);
            $this->assertEditable($locked, 'Evaluasi tidak dapat diajukan pada status ini.');

            $admin = User::query()->whereKey($adminId)->where('role', 'admin')->where('is_active', 1)->first();
            if (!$admin) {
                throw ValidationException::withMessages(['admin_id' => ['Atasan harus merupakan akun Admin yang aktif.']]);
            }
            if ($locked->total_nilai === null) {
                abort(409, 'Hitung nilai terlebih dahulu sebelum mengajukan.');
            }

            $scores = $locked->penilaian()->with(['kriteria', 'skala'])->get();
            $criteriaCount = SmkiEvaluasiKriteria::query()->count();
            if ($criteriaCount === 0 || $scores->count() !== $criteriaCount) {
                throw ValidationException::withMessages(['penilaian' => ['Seluruh 4 kriteria wajib dinilai sebelum pengajuan.']]);
            }

            $total = (int) $scores->sum('skor');
            $recommendation = SmkiRekomendasiEvaluasi::forTotal($total);
            if (!$recommendation) {
                throw ValidationException::withMessages(['penilaian' => ['Rentang rekomendasi tidak ditemukan.']]);
            }

            $evaluatorSigner = $this->vendorSignerSnapshot($locked);
            $previouslyReturned = SmkiEvaluasiPenyediaLog::query()->where('evaluasi_id', $locked->id)->where('aksi', 'dikembalikan')->exists();
            $action = $previouslyReturned ? 'diajukan_ulang' : 'diajukan';
            $cycle = (int) $locked->siklus + ($previouslyReturned ? 1 : 0);

            $locked->update([
                'admin_id' => $admin->id, 'status' => 'diajukan', 'catatan_revisi' => null,
                'total_nilai' => $total, 'rekomendasi_id' => $recommendation->id, 'siklus' => $cycle,
                'ttd_evaluator_nama' => $evaluatorSigner['nama'], 'ttd_evaluator_nip' => $evaluatorSigner['nip'],
                'ttd_evaluator_jabatan' => $evaluatorSigner['jabatan'], 'tanggal_ttd_evaluator' => now(),
                'version' => $locked->version + 1,
            ]);

            $scoreSnapshot = $scores->map(fn (SmkiEvaluasiPenyediaPenilaian $item) => [
                'kriteria_id' => (int) $item->kriteria_id, 'skala_id' => (int) $item->skala_id, 'skor' => (int) $item->skor,
                'kriteria_nama' => $item->kriteria?->nama_kriteria, 'urutan' => $item->kriteria ? (int) $item->kriteria->urutan : null,
                'skala_label' => $item->skala?->label,
            ])->values()->all();

            $this->appendLog($locked, $action, $user, [
                'siklus' => $cycle, 'catatan' => null, 'total_nilai' => $total, 'rekomendasi_id' => $recommendation->id,
                'penilaian_snapshot' => $scoreSnapshot,
                'tte_snapshot' => [
                    'evaluator' => $evaluatorSigner + ['tanggal' => $locked->tanggal_ttd_evaluator?->toISOString()],
                    'admin_assignment' => $this->userSnapshot($admin),
                ],
            ]);

            return $this->loadDetails($locked);
        });
    }
    private function lock(
        SmkiEvaluasiPenyedia $record,
        User $user,
        string $ability,
        ?int $version
    ): SmkiEvaluasiPenyedia {
        $locked = SmkiEvaluasiPenyedia::query()
            ->lockForUpdate()
            ->findOrFail($record->getKey());

        Gate::forUser($user)->authorize($ability, $locked);
        if ($version !== null && (int) $locked->version !== $version) {
            abort(409, 'Data telah berubah. Muat ulang sebelum melanjutkan.');
        }

        return $locked;
    }

    private function assertEditable(SmkiEvaluasiPenyedia $record, string $message): void
    {
        if (!in_array($record->status, ['draft', 'revisi'], true)) {
            abort(409, $message);
        }
    }

    private function syncPenyedia(array $data): SmkiPenyediaJasa
    {
        $providerId = $data['penyedia_id'] ?? null;
        if (filled($providerId)) {
            $provider = SmkiPenyediaJasa::query()->find($providerId);
            if (!$provider) {
                throw ValidationException::withMessages([
                    'penyedia_id' => ['Penyedia jasa tidak ditemukan.'],
                ]);
            }

            $provider->update([
                'contact_person' => trim($data['contact_person']),
                'email' => trim($data['email']),
            ]);

            return $provider;
        }

        $providerName = trim((string) ($data['penyedia_nama'] ?? ''));
        if ($providerName === '') {
            throw ValidationException::withMessages([
                'penyedia_id' => ['Penyedia jasa wajib dipilih atau diisi.'],
            ]);
        }

        return SmkiPenyediaJasa::query()->create([
            'nama_penyedia' => $providerName,
            'contact_person' => trim($data['contact_person']),
            'email' => trim($data['email']),
        ]);
    }

    private function otherWorkDescription(array $data): ?string
    {
        return $data['sifat_pekerjaan'] === 'lainnya'
            ? trim((string) ($data['sifat_pekerjaan_lainnya'] ?? ''))
            : null;
    }

    private function signerSnapshot(User $user): array
    {
        $pegawai = $this->tteResolver->find('', $user->name);

        return [
            'id' => (int) $user->id,
            'nama' => $user->name,
            'nip' => $pegawai?->nip,
            'jabatan' => $user->position ?: $pegawai?->jabatan,
        ];
    }

    private function vendorSignerSnapshot(SmkiEvaluasiPenyedia $record): array
    {
        $penyedia = $record->penyedia()->first();

        return [
            'id' => $penyedia ? (int) $penyedia->id : null,
            'nama' => $penyedia?->contact_person,
            'nip' => null,
            'jabatan' => 'Perwakilan Penyedia Jasa',
            'email' => $penyedia?->email,
        ];
    }

    private function userSnapshot(User $user): array
    {
        return [
            'id' => (int) $user->id,
            'nama' => $user->name,
            'jabatan' => $user->position,
        ];
    }

    private function appendLog(
        SmkiEvaluasiPenyedia $record,
        string $action,
        User $actor,
        array $attributes
    ): SmkiEvaluasiPenyediaLog {
        return SmkiEvaluasiPenyediaLog::query()->create(array_merge([
            'evaluasi_id' => $record->id,
            'aksi' => $action,
            'siklus' => $record->siklus,
            'catatan' => null,
            'total_nilai' => $record->total_nilai,
            'rekomendasi_id' => $record->rekomendasi_id,
            'user_id' => $actor->id,
            'penilaian_snapshot' => null,
            'tte_snapshot' => null,
        ], $attributes));
    }

    private function loadDetails(SmkiEvaluasiPenyedia $record): SmkiEvaluasiPenyedia
    {
        return $record->fresh([
            'penyedia',
            'creator',
            'admin',
            'rekomendasi',
            'penilaian.kriteria',
            'penilaian.skala',
        ]);
    }
}
