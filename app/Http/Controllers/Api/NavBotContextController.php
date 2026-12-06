<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NavBotContextController extends Controller
{
    private function safeCount(string $table): ?int
    {
        if (!Schema::hasTable($table)) {
            return null;
        }
        return (int) DB::table($table)->count();
    }

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user();
        $cacheKey = 'navbot_summary_' . ($user?->id ?? 'guest');

        $data = Cache::remember($cacheKey, 30, function () use ($user) {
            $tables = [
                'aset_ti' => 'assets',
                'perubahan_it_rfc' => 'change_requests',
                'smki_daftar_rekaman' => 'smki_daftar_rekaman',
                'smki_daftar_penyedia' => 'smki_daftar_penyedia',
                'smki_perangkat_pribadi' => 'smki_perangkat_pribadi',
                'smki_pelaporan_insiden' => 'smki_pelaporan_insiden',
                'smki_aset_informasi' => 'smki_aset_informasi',
                'smki_risk_register' => 'smki_risk_register',
                'spd' => 'spds',
                'magang' => 'magang_participants',
                'nota_dinas' => 'nota_dinas',
                'hasil_pentest' => 'hasil_pentests',
                'kerentanan' => 'kerentanans',
                'tugas_digital' => 'tasks',
            ];

            $counts = [];
            foreach ($tables as $label => $tableName) {
                $c = $this->safeCount($tableName);
                if ($c !== null) {
                    $counts[$label] = $c;
                }
            }

            $recentRekaman = Schema::hasTable('smki_daftar_rekaman')
                ? DB::table('smki_daftar_rekaman')
                    ->select('id', 'judul', 'created_at')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                : [];

            $recentRfc = Schema::hasTable('change_requests')
                ? DB::table('change_requests')
                    ->select('id', 'rfc_number', 'title', 'status', 'created_at')
                    ->orderByDesc('id')
                    ->limit(5)
                    ->get()
                : [];

            return [
                'user' => [
                    'name' => $user?->name,
                    'role' => $user?->role,
                ],
                'total_per_modul' => $counts,
                'rekaman_terbaru' => $recentRekaman,
                'rfc_terbaru' => $recentRfc,
            ];
        });

        return response()->json($data);
    }

    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['results' => []]);
        }

        $like = '%' . $q . '%';
        $results = [];

        if (Schema::hasTable('smki_daftar_rekaman')) {
            $results['smki_daftar_rekaman'] = DB::table('smki_daftar_rekaman')
                ->select('id', 'judul', 'created_at')
                ->where('judul', 'like', $like)
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        }

        if (Schema::hasTable('smki_daftar_penyedia')) {
            $results['smki_daftar_penyedia'] = DB::table('smki_daftar_penyedia')
                ->select('id', 'nama_perusahaan', 'no_kontrak', 'status_ba')
                ->where('nama_perusahaan', 'like', $like)
                ->orWhere('no_kontrak', 'like', $like)
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        }

        if (Schema::hasTable('change_requests')) {
            $results['perubahan_it_rfc'] = DB::table('change_requests')
                ->select('id', 'rfc_number', 'title', 'status')
                ->where('rfc_number', 'like', $like)
                ->orWhere('title', 'like', $like)
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        }

        if (Schema::hasTable('assets')) {
            $results['aset_ti'] = DB::table('assets')
                ->select('id', 'name', 'code', 'status')
                ->where('name', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orderByDesc('id')
                ->limit(5)
                ->get();
        }

        return response()->json([
            'query' => $q,
            'results' => $results,
        ]);
    }
}
