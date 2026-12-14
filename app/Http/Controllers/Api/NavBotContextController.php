<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\NavBotContextService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint konteks data NavBot (FE). Logika modul & scoping ada di
 * NavBotContextService + config/nav-bot.php; controller ini tipis.
 */
class NavBotContextController extends Controller
{
    public function __construct(private NavBotContextService $service) {}

    /**
     * Identitas minimal untuk verifikasi token oleh route handler FE
     * (Fase 1): role diturunkan dari akun ter login, bukan dari body.
     */
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'id' => $user->id,
            'name' => $user->name,
            'role' => $user->role,
            'bidang_id' => $user->bidang_id,
        ]);
    }

    public function summary(Request $request): JsonResponse
    {
        return response()->json($this->service->summaryData($request->user()));
    }

    public function search(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if ($q === '') {
            return response()->json(['results' => []]);
        }
        $q = mb_substr($q, 0, 100);

        return response()->json([
            'query' => $q,
            'results' => $this->service->searchModules($request->user(), $q),
        ]);
    }
}
