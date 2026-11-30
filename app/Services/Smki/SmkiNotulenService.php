<?php

namespace App\Services\Smki;

use App\Models\Auditor;
use App\Models\Pegawai;
use App\Models\SmkiNotulen;
use App\Models\SmkiNotulenAgenda;
use App\Models\SmkiNotulenPeserta;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SmkiNotulenService
{
    public static function getDefaultAgendas(): array
    {
        return [
            ['nomor_agenda' => 1, 'agenda_item' => 'Status tindakan review manajemen sebelumnya', 'clause_iso' => '9.3 a'],
            ['nomor_agenda' => 2, 'agenda_item' => 'Perubahan isu internal dan eksternal', 'clause_iso' => '9.3 b'],
            ['nomor_agenda' => 3, 'agenda_item' => 'Umpan Balik dari kinerja SMKI', 'clause_iso' => '9.3 c'],
            ['nomor_agenda' => 4, 'agenda_item' => 'Umpan balik dari pihak yang berkepentingan', 'clause_iso' => '9.3 d'],
            ['nomor_agenda' => 5, 'agenda_item' => 'Hasil Penilaian risiko', 'clause_iso' => '9.3 e'],
            ['nomor_agenda' => 6, 'agenda_item' => 'Peluang untuk perbaikan berkelanjutan', 'clause_iso' => '9.3 f'],
            ['nomor_agenda' => 7, 'agenda_item' => 'Internal Audit', 'clause_iso' => '9.3 c (3)'],
            ['nomor_agenda' => 8, 'agenda_item' => 'Kecukupan Sumber Daya', 'clause_iso' => '9.3'],
            ['nomor_agenda' => 9, 'agenda_item' => 'Perbaikan Kinerja', 'clause_iso' => '9.3'],
            ['nomor_agenda' => 10, 'agenda_item' => 'Rencana Tanggap Darurat', 'clause_iso' => '9.3'],
        ];
    }

    public function getLookupData(): array
    {
        $year = date('Y');
        $lastRecord = SmkiNotulen::whereYear('tanggal', $year)->orderBy('id', 'desc')->first();
        $nextNumber = 1;
        if ($lastRecord && preg_match('/NM-\d{4}-(\d+)/', $lastRecord->nomor_notulen, $matches)) {
            $nextNumber = intval($matches[1]) + 1;
        }

        return [
            'pegawai' => Pegawai::orderBy('nama', 'asc')->get(['id', 'nama', 'nip', 'jabatan']),
            'auditor' => Auditor::orderBy('nama_auditor', 'asc')->get(['id_auditor', 'nama_auditor', 'nip_auditor']),
            'default_agendas' => self::getDefaultAgendas(),
            'suggested_nomor_notulen' => sprintf('NM-%s-%03d', $year, $nextNumber),
        ];
    }

    public function getFilteredList(Request $request)
    {
        $query = SmkiNotulen::with(['pesertas', 'agendas'])
            ->orderBy('tanggal', 'desc')
            ->orderBy('id', 'desc');

        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('nomor_notulen', 'like', "%{$search}%")
                    ->orWhere('judul_rapat', 'like', "%{$search}%")
                    ->orWhere('tempat', 'like', "%{$search}%")
                    ->orWhere('notulis', 'like', "%{$search}%")
                    ->orWhere('koordinator_smki', 'like', "%{$search}%");
            });
        }

        if ($request->filled('tahun') && $request->input('tahun') !== 'ALL') {
            $query->whereYear('tanggal', $request->input('tahun'));
        }

        return $query->paginate($request->input('per_page', 10));
    }

    public function createNotulen(Request $request): SmkiNotulen
    {
        return DB::transaction(function () use ($request) {
            $user = $request->user();
            $notulen = SmkiNotulen::create([
                'nomor_notulen' => $request->input('nomor_notulen'),
                'no_dokumen' => $request->input('no_dokumen', 'F10-SMKI'),
                'no_revisi' => $request->input('no_revisi', '1.1'),
                'tanggal_berlaku' => $request->input('tanggal_berlaku', '2022-01-20'),
                'judul_formulir' => $request->input('judul_formulir', 'Formulir Notulen Management Review SMKI'),
                'judul_rapat' => $request->input('judul_rapat'),
                'tanggal' => $request->input('tanggal'),
                'waktu_mulai' => $request->input('waktu_mulai'),
                'waktu_selesai' => $request->input('waktu_selesai'),
                'zona_waktu' => $request->input('zona_waktu', 'WIB'),
                'tempat' => $request->input('tempat'),
                'notulis' => $request->input('notulis'),
                'notulis_nip' => $request->input('notulis_nip'),
                'koordinator_smki' => $request->input('koordinator_smki'),
                'koordinator_nip' => $request->input('koordinator_nip'),
                'created_by' => $user?->id,
                'bidang_id' => $user?->bidang_id,
                'tujuan' => $request->input('tujuan', 'Management Review dari hasil implementasi ISO 27001 berdasarkan hasil dari kegiatan Internal Audit yang telah dilakukan dan temuan dari kegiatan Internal Audit, Memastikan sasaran SMKI terpenuhi, Meninjau Kinerja dari pihak Vendor dan pihak ketiga, Meninjau daftar Risk Register, dll'),
                'tindak_lanjut' => $request->input('tindak_lanjut', 'Hasil rapat management review ini akan diperiksa statusnya pada rapat berikutnya yang pelaksanaannya akan ditentukan kemudian.'),
            ]);

            $this->syncPesertas($notulen->id, $request->input('pesertas', []));
            $agendasInput = $request->input('agendas') ?: self::getDefaultAgendas();
            $this->syncAgendas($notulen->id, $agendasInput);

            return $notulen->load(['pesertas', 'agendas']);
        });
    }

    public function updateNotulen(Request $request, SmkiNotulen $notulen): SmkiNotulen
    {
        return DB::transaction(function () use ($request, $notulen) {
            $notulen->update([
                'nomor_notulen' => $request->input('nomor_notulen'),
                'no_dokumen' => $request->input('no_dokumen', $notulen->no_dokumen),
                'no_revisi' => $request->input('no_revisi', $notulen->no_revisi),
                'tanggal_berlaku' => $request->input('tanggal_berlaku', $notulen->tanggal_berlaku),
                'judul_formulir' => $request->input('judul_formulir', $notulen->judul_formulir),
                'judul_rapat' => $request->input('judul_rapat'),
                'tanggal' => $request->input('tanggal'),
                'waktu_mulai' => $request->input('waktu_mulai'),
                'waktu_selesai' => $request->input('waktu_selesai'),
                'zona_waktu' => $request->input('zona_waktu', $notulen->zona_waktu),
                'tempat' => $request->input('tempat'),
                'notulis' => $request->input('notulis'),
                'notulis_nip' => $request->input('notulis_nip'),
                'koordinator_smki' => $request->input('koordinator_smki'),
                'koordinator_nip' => $request->input('koordinator_nip'),
                'tujuan' => $request->input('tujuan', $notulen->tujuan),
                'tindak_lanjut' => $request->input('tindak_lanjut', $notulen->tindak_lanjut),
            ]);

            SmkiNotulenPeserta::where('smki_notulen_id', $notulen->id)->delete();
            $this->syncPesertas($notulen->id, $request->input('pesertas', []));

            if ($request->has('agendas')) {
                SmkiNotulenAgenda::where('smki_notulen_id', $notulen->id)->delete();
                $this->syncAgendas($notulen->id, $request->input('agendas', []));
            }

            return $notulen->fresh(['pesertas', 'agendas']);
        });
    }

    private function syncPesertas(int $notulenId, array $pesertas): void
    {
        foreach ($pesertas as $idx => $pesertaData) {
            SmkiNotulenPeserta::create([
                'smki_notulen_id' => $notulenId,
                'pegawai_id' => $pesertaData['pegawai_id'] ?? null,
                'nama' => $pesertaData['nama'],
                'jabatan' => $pesertaData['jabatan'],
                'urutan' => $idx + 1,
            ]);
        }
    }

    private function syncAgendas(int $notulenId, array $agendas): void
    {
        foreach ($agendas as $agenda) {
            SmkiNotulenAgenda::create([
                'smki_notulen_id' => $notulenId,
                'nomor_agenda' => $agenda['nomor_agenda'],
                'agenda_item' => $agenda['agenda_item'],
                'clause_iso' => $agenda['clause_iso'] ?? null,
                'outcomes' => $agenda['outcomes'] ?? null,
                'actions_output' => $agenda['actions_output'] ?? null,
                'pic' => $agenda['pic'] ?? null,
                'tgl_penyelesaian' => !empty($agenda['tgl_penyelesaian']) ? $agenda['tgl_penyelesaian'] : null,
            ]);
        }
    }
}
