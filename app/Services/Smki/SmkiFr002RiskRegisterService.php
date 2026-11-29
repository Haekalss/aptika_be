<?php

namespace App\Services\Smki;

use App\Models\SmkiFr002Header;
use App\Models\SmkiFr002KategoriAset;
use App\Models\SmkiFr002KontrolAnnexIso;
use App\Models\SmkiFr002Risiko;
use App\Models\SmkiFr002RiskTreatmentPlan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SmkiFr002RiskRegisterService
{
    public function getLookupData(): array
    {
        $kategoris = SmkiFr002KategoriAset::orderBy('urutan')->get();
        $annexes = SmkiFr002KontrolAnnexIso::orderBy('kode_annex')->get();
        $header = SmkiFr002Header::latest('id')->first();

        $pegawais = Schema::hasTable('pegawai')
            ? DB::table('pegawai')->select('id', 'nama', 'nip', 'jabatan')->orderBy('nama')->get()
            : [];

        return [
            'kategoris' => $kategoris,
            'annexes' => $annexes,
            'header' => $header,
            'pegawais' => $pegawais,
        ];
    }

    public function getListWithMetrics(Request $request): array
    {
        $query = SmkiFr002Risiko::with(['kategoriAset', 'treatmentPlan'])->where('is_deleted', false);

        if ($request->filled('kategori') && $request->kategori !== 'ALL') {
            $query->where('kode_kategori', $request->kategori);
        }

        if ($request->filled('search')) {
            $s = '%' . $request->search . '%';
            $query->where(function ($q) use ($s) {
                $q->where('nama_aset_proses', 'like', $s)
                    ->orWhere('ancaman_threat', 'like', $s)
                    ->orWhere('kerawanan_vulnerability', 'like', $s)
                    ->orWhere('kontrol_annex_iso', 'like', $s)
                    ->orWhere('existing_control', 'like', $s);
            });
        }

        $items = $query->orderBy('kode_kategori')->orderBy('id')->get();
        $allActive = SmkiFr002Risiko::where('is_deleted', false)->get();

        $countPerKategori = [];
        foreach (['A', 'B', 'C', 'D', 'E'] as $kat) {
            $countPerKategori[$kat] = $allActive->where('kode_kategori', $kat)->count();
        }

        return [
            'metrics' => [
                'total_risiko' => $allActive->count(),
                'risiko_tinggi_ekstrim' => $allActive->whereIn('inherent_kategori', ['Tinggi', 'Sangat Tinggi', 'Ekstrim'])->count(),
                'risiko_dapat_diterima' => $allActive->where('status_risiko_current', 'Dapat Diterima')->count(),
                'data_dihapus' => SmkiFr002Risiko::where('is_deleted', true)->count(),
                'count_per_kategori' => $countPerKategori,
            ],
            'data' => $items,
        ];
    }

    public function rules(bool $isUpdate = false): array
    {
        $rules = [
            'kode_kategori' => 'required|string|in:A,B,C,D,E|exists:smki_fr002_kategori_asets,kode_kategori',
            'nama_aset_proses' => 'required|string|max:255',
            'kerawanan_vulnerability' => 'nullable|string|max:16000',
            'ancaman_threat' => 'nullable|string|max:16000',
            'kategori_cia' => 'nullable|string|max:20',
            'uraian_dampak' => 'nullable|string|max:16000',
            'inherent_likelihood' => 'required|integer|min:1|max:5',
            'inherent_impact' => 'required|integer|min:1|max:5',
            'existing_control' => 'nullable|string|max:16000',
            'referensi_dokumen' => 'nullable|string|max:255',
            'kode_annex' => 'nullable|string|max:50',
            'kontrol_annex_iso' => 'nullable|string|max:255',
            'current_likelihood' => 'required|integer|min:1|max:5',
            'current_impact' => 'required|integer|min:1|max:5',
            'residual_likelihood' => 'nullable|integer|min:1|max:5',
            'residual_impact' => 'nullable|integer|min:1|max:5',
            'opsi_penanggulangan' => 'nullable|string|max:255',
            'uraian_rencana' => 'nullable|string|max:16000',
            'target_selesai' => 'nullable|date',
            'pic_penanggung_jawab' => 'nullable|string|max:150',
            'prioritas' => 'nullable|string|max:50',
            'ownership' => 'nullable|string|max:150',
            'status_monitoring' => 'nullable|string|in:Open,On Progress,Closed',
            'keterangan' => 'nullable|string|max:16000',
        ];
        if ($isUpdate) {
            $rules['lock_version'] = 'required|integer|min:1';
        }
        return $rules;
    }

    public function createRisiko(array $validated): SmkiFr002Risiko
    {
        $header = SmkiFr002Header::latest('id')->first();
        $inh = SmkiFr002Risiko::kalkulasiMatriks($validated['inherent_likelihood'], $validated['inherent_impact']);
        $cur = SmkiFr002Risiko::kalkulasiMatriks($validated['current_likelihood'], $validated['current_impact']);
        $res = SmkiFr002Risiko::kalkulasiMatriks($validated['residual_likelihood'] ?? 1, $validated['residual_impact'] ?? 1);

        return DB::transaction(function () use ($validated, $header, $inh, $cur, $res) {
            $risiko = SmkiFr002Risiko::create(array_merge(
                $this->mapRisikoPayload($validated, $inh, $cur, $res),
                [
                    'header_id' => $header?->id,
                    'kategori_cia' => array_key_exists('kategori_cia', $validated) ? (string) $validated['kategori_cia'] : 'C,I,A',
                    'is_deleted' => false,
                    'created_by' => auth()->id(),
                ]
            ));

            SmkiFr002RiskTreatmentPlan::create(array_merge(
                ['risiko_id' => $risiko->id],
                $this->mapRtpPayload($validated)
            ));

            return $risiko->refresh()->load(['kategoriAset', 'treatmentPlan']);
        });
    }

    public function updateRisiko($id, array $validated): SmkiFr002Risiko
    {
        $inh = SmkiFr002Risiko::kalkulasiMatriks($validated['inherent_likelihood'], $validated['inherent_impact']);
        $cur = SmkiFr002Risiko::kalkulasiMatriks($validated['current_likelihood'], $validated['current_impact']);

        return DB::transaction(function () use ($id, $validated, $inh, $cur) {
            $risiko = SmkiFr002Risiko::lockForUpdate()->findOrFail($id);
            abort_if($risiko->lock_version !== (int) $validated['lock_version'], 409, 'Risiko sudah berubah. Muat data terbaru sebelum menyimpan.');
            abort_if($risiko->is_deleted, 404);

            $res = SmkiFr002Risiko::kalkulasiMatriks(
                $validated['residual_likelihood'] ?? $risiko->residual_likelihood,
                $validated['residual_impact'] ?? $risiko->residual_impact
            );

            $risiko->lock_version++;
            $payload = $this->mapRisikoPayload($validated, $inh, $cur, $res);
            $payload['kode_annex'] = array_key_exists('kode_annex', $validated) ? $validated['kode_annex'] : $risiko->kode_annex;
            $payload['kategori_cia'] = array_key_exists('kategori_cia', $validated) ? (string) $validated['kategori_cia'] : $risiko->kategori_cia;
            $risiko->update($payload);

            SmkiFr002RiskTreatmentPlan::updateOrCreate(['risiko_id' => $risiko->id], $this->mapRtpPayload($validated));

            return $risiko->load(['kategoriAset', 'treatmentPlan']);
        }, 3);
    }

    public function saveHeader(array $validated): SmkiFr002Header
    {
        $version = (int) $validated['lock_version'];
        unset($validated['lock_version']);
        $conflict = 'Header sudah berubah. Muat data terbaru sebelum menyimpan.';

        try {
            return DB::transaction(function () use ($validated, $version, $conflict) {
                return $this->upsertHeaderRecord($validated, $version, $conflict);
            }, 3);
        } catch (UniqueConstraintViolationException) {
            abort(409, $conflict);
        }
    }

    private function upsertHeaderRecord(array $validated, int $version, string $conflict): SmkiFr002Header
    {
        $header = SmkiFr002Header::latest('id')->lockForUpdate()->first();
        abort_if(($header?->lock_version ?? 0) !== $version, 409, $conflict);

        if ($header !== null) {
            $header->lock_version++;
            $header->update($validated);
            return $header;
        }

        $header = new SmkiFr002Header($validated);
        $header->id = 1;
        $header->lock_version = 1;
        $header->save();
        return $header;
    }

    private function mapRisikoPayload(array $validated, array $inh, array $cur, array $res): array
    {
        return [
            'kode_kategori' => $validated['kode_kategori'],
            'kode_annex' => $validated['kode_annex'] ?? null,
            'nama_aset_proses' => $validated['nama_aset_proses'],
            'kerawanan_vulnerability' => $validated['kerawanan_vulnerability'] ?? null,
            'ancaman_threat' => $validated['ancaman_threat'] ?? null,
            'uraian_dampak' => $validated['uraian_dampak'] ?? null,
            'inherent_likelihood' => $inh['likelihood'],
            'inherent_impact' => $inh['impact'],
            'inherent_score' => $inh['score'],
            'inherent_kategori' => $inh['kategori'],
            'existing_control' => $validated['existing_control'] ?? null,
            'referensi_dokumen' => $validated['referensi_dokumen'] ?? null,
            'kontrol_annex_iso' => $validated['kontrol_annex_iso'] ?? null,
            'current_likelihood' => $cur['likelihood'],
            'current_impact' => $cur['impact'],
            'current_score' => $cur['score'],
            'current_kategori' => $cur['kategori'],
            'status_risiko_current' => $cur['status'],
            'residual_likelihood' => $res['likelihood'],
            'residual_impact' => $res['impact'],
            'residual_score' => $res['score'],
            'residual_kategori' => $res['kategori'],
            'status_risiko_residual' => $res['status'],
        ];
    }

    private function mapRtpPayload(array $validated): array
    {
        return [
            'opsi_penanggulangan' => $validated['opsi_penanggulangan'] ?? null,
            'uraian_rencana' => $validated['uraian_rencana'] ?? null,
            'target_selesai' => $validated['target_selesai'] ?? null,
            'pic_penanggung_jawab' => $validated['pic_penanggung_jawab'] ?? null,
            'prioritas' => $validated['prioritas'] ?? 'Menengah',
            'ownership' => $validated['ownership'] ?? 'Bidang Aplikasi Informatika',
            'status_monitoring' => $validated['status_monitoring'] ?? 'Open',
            'keterangan' => $validated['keterangan'] ?? null,
        ];
    }
}
