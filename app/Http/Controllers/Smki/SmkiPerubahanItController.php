<?php

namespace App\Http\Controllers\Smki;

use App\Http\Controllers\Controller;
use App\Models\SmkiPerubahanIt;
use App\Services\Smki\SmkiPerubahanItService;
use App\Services\Smki\SmkiPerubahanItValidationService;
use App\Support\SmkiPerubahanItAkses as Akses;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class SmkiPerubahanItController extends Controller
{
    public function __construct(
        private SmkiPerubahanItService $service,
        private SmkiPerubahanItValidationService $validation
    ) {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $query = $this->service->queryTerlihat($user)
            ->with(['lampirans', 'riwayats', 'unitKerja'])
            ->orderByDesc('id');

        $this->service->applyIndexFilters($query, $request);

        $perPage = (int) $request->input('per_page', 10);
        if ($perPage === -1) {
            $items = $query->get();
            $meta = ['current_page' => 1, 'last_page' => 1, 'per_page' => $items->count(), 'total' => $items->count()];
        } else {
            $paginated = $query->paginate(max(1, $perPage));
            $items = collect($paginated->items());
            $meta = [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ];
        }

        return response()->json([
            'success' => true,
            'data'    => $items->map(fn ($i) => $this->service->transform($i, $user))->values(),
            'stats'   => $this->service->hitungStatistik($user),
            'meta'    => $meta,
        ]);
    }

    public function show(Request $request, $id)
    {
        $user = $request->user();
        $item = SmkiPerubahanIt::with(['lampirans', 'riwayats', 'unitKerja'])->findOrFail($id);
        $this->service->pastikanTerlihat($item, $user);

        return response()->json([
            'success' => true,
            'data'    => $this->service->transform($item, $user),
        ]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $submit = $request->input('aksi_simpan') === 'ajukan';
        $validated = $this->validation->validatePayload($request, $submit);
        $files = Arr::wrap($request->file('lampiran', []));
        $stored = [];

        try {
            $item = $this->createInTransaction($validated, $files, $user, $submit, $stored);
        } catch (Throwable $e) {
            $this->service->hapusBerkas($stored);
            throw $e;
        }

        return response()->json([
            'success' => true,
            'message' => $submit ? 'Perubahan TI berhasil diajukan!' : 'Draft perubahan TI berhasil disimpan!',
            'data'    => $this->service->transform($item->fresh(['lampirans', 'riwayats', 'unitKerja']), $user),
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $user = $request->user();
        $item = SmkiPerubahanIt::with('lampirans')->findOrFail($id);

        $this->service->pastikan(
            Akses::izin($item, $user)['can_edit'],
            'Formulir ini tidak dapat diubah. Hanya formulir berstatus Draft atau Dikembalikan milik Anda yang bisa diubah.'
        );

        $submit = $request->input('aksi_simpan') === 'ajukan';
        $validated = $this->validation->validatePayload($request, $submit);
        $files = Arr::wrap($request->file('lampiran', []));

        $hapusIds = array_map('intval', $validated['hapus_lampiran'] ?? []);
        $lampiranHapus = $item->lampirans->whereIn('id', $hapusIds);

        $maks = (int) config('smki_perubahan_it.lampiran_maks_berkas', 5);
        $sisa = $item->lampirans->count() - $lampiranHapus->count() + count($files);
        if ($sisa > $maks) {
            throw ValidationException::withMessages(['lampiran' => ["Lampiran maksimal {$maks} berkas."]]);
        }

        $stored = [];
        $hapusPath = [];

        try {
            $this->updateInTransaction($item, $validated, $files, $lampiranHapus, $user, $submit, $stored, $hapusPath);
        } catch (Throwable $e) {
            $this->service->hapusBerkas($stored);
            throw $e;
        }

        $this->service->hapusBerkas($hapusPath);

        return response()->json([
            'success' => true,
            'message' => $submit ? 'Perubahan TI berhasil diajukan!' : 'Perubahan TI berhasil diperbarui!',
            'data'    => $this->service->transform($item->fresh(['lampirans', 'riwayats', 'unitKerja']), $user),
        ]);
    }

    public function destroy(Request $request, $id)
    {
        $user = $request->user();
        $item = SmkiPerubahanIt::findOrFail($id);

        $this->service->pastikan(
            Akses::izin($item, $user)['can_delete'],
            'Hanya formulir berstatus Draft milik Anda yang dapat dihapus.'
        );

        $folder = "smki/perubahan-it/{$item->id}";
        DB::transaction(fn () => $item->delete());
        Storage::disk(SmkiPerubahanItService::DISK)->deleteDirectory($folder);

        return response()->json([
            'success' => true,
            'message' => 'Data perubahan TI berhasil dihapus!',
        ]);
    }

    public function aksi(Request $request, $id)
    {
        $user = $request->user();
        $data = $request->validate([
            'aksi'                => ['required', Rule::in(['ajukan', 'terima', 'kembalikan', 'setujui', 'tolak', 'laksanakan', 'simpan_catatan'])],
            'catatan'             => ['nullable', 'string', 'max:5000'],
            'tanggal_pelaksanaan' => ['nullable', 'date', 'before_or_equal:today'],
        ], $this->validation->pesanValidasi(), $this->validation->namaAtribut());

        $aksi = $data['aksi'];
        $catatan = isset($data['catatan']) ? trim($data['catatan']) : '';
        $catatan = $catatan === '' ? null : $catatan;

        $izinMap = [
            'ajukan'         => 'can_ajukan',
            'terima'         => 'can_terima',
            'kembalikan'     => 'can_kembalikan',
            'setujui'        => 'can_setujui',
            'tolak'          => 'can_tolak',
            'laksanakan'     => 'can_laksanakan',
            'simpan_catatan' => 'can_laksanakan',
        ];
        $izinDibutuhkan = $izinMap[$aksi];
        $pesan = '';

        $item = DB::transaction(function () use ($id, $user, $aksi, $catatan, $data, $izinDibutuhkan, &$pesan) {
            $item = SmkiPerubahanIt::lockForUpdate()->findOrFail($id);
            $this->service->pastikan(
                Akses::izin($item, $user)[$izinDibutuhkan],
                'Aksi ini tidak dapat dilakukan pada status saat ini, atau Anda tidak memiliki akses untuk melakukannya.'
            );

            $pesan = $this->service->executeWorkflowAksi($item, $aksi, $catatan, $data, $user);
            return $item;
        });

        return response()->json([
            'success' => true,
            'message' => $pesan,
            'data'    => $this->service->transform($item->fresh(['lampirans', 'riwayats', 'unitKerja']), $user),
        ]);
    }

    public function lookup(Request $request)
    {
        return response()->json([
            'success' => true,
            'data'    => $this->service->getLookupData($request),
        ]);
    }

    public function unduhLampiran(Request $request, $id, $lampiranId)
    {
        $item = SmkiPerubahanIt::findOrFail($id);
        $this->service->pastikanTerlihat($item, $request->user());

        $lampiran = $item->lampirans()->findOrFail($lampiranId);
        if (!Storage::disk(SmkiPerubahanItService::DISK)->exists($lampiran->path)) {
            abort(404, 'Berkas lampiran tidak ditemukan di penyimpanan.');
        }

        return Storage::disk(SmkiPerubahanItService::DISK)->download($lampiran->path, $lampiran->nama_asli);
    }

    private function createInTransaction(array $validated, array $files, $user, bool $submit, array &$stored): SmkiPerubahanIt
    {
        return DB::transaction(function () use ($validated, $files, $user, $submit, &$stored) {
            $item = $this->service->buatDenganRfc(array_merge(
                Arr::only($validated, SmkiPerubahanIt::FORM_FIELDS),
                $this->service->dataPengesah($validated),
                [
                    'status'     => SmkiPerubahanIt::STATUS_DRAFT,
                    'pemohon'    => $user?->name,
                    'created_by' => $user?->id,
                ]
            ));

            $this->service->simpanLampiran($item, $files, $stored);
            if ($submit) {
                $this->service->terapkanPengajuan($item, $user);
            } else {
                $this->service->catat($item, 'draft_dibuat', null, SmkiPerubahanIt::STATUS_DRAFT, null, $user);
            }
            return $item;
        });
    }

    private function updateInTransaction(SmkiPerubahanIt $item, array $validated, array $files, $lampiranHapus, $user, bool $submit, array &$stored, array &$hapusPath): void
    {
        DB::transaction(function () use ($item, $validated, $files, $lampiranHapus, $user, $submit, &$stored, &$hapusPath) {
            $item->update(array_merge(
                Arr::only($validated, SmkiPerubahanIt::FORM_FIELDS),
                $this->service->dataPengesah($validated)
            ));

            foreach ($lampiranHapus as $lampiran) {
                $hapusPath[] = $lampiran->path;
                $lampiran->delete();
            }

            $this->service->simpanLampiran($item, $files, $stored);
            if ($submit) {
                $this->service->terapkanPengajuan($item, $user);
            }
        });
    }
}
