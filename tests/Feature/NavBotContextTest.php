<?php

namespace Tests\Feature;

use App\Models\Bidang;
use App\Models\NotaDinas;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NavBotContextTest extends TestCase
{
    use RefreshDatabase;

    private function makeBidang(string $code): Bidang
    {
        // Bidang APTIKA sudah dibuat oleh migrasi/seeder bawaan.
        return Bidang::firstOrCreate(['code' => $code], ['name' => $code]);
    }

    private function makeUser(string $role, Bidang $bidang): User
    {
        return User::factory()->create([
            'role' => $role,
            'bidang_id' => $bidang->id,
            'is_active' => 1,
        ]);
    }

    private function makeNotaDinas(Bidang $bidang, string $nomor, string $perihal): NotaDinas
    {
        return NotaDinas::create([
            'nomor_surat' => $nomor,
            'perihal' => $perihal,
            'tujuan' => 'Kepala Dinas',
            'status' => 'final',
            'bidang_id' => $bidang->id,
        ]);
    }

    public function test_summary_is_scoped_to_users_bidang(): void
    {
        $bidangA = $this->makeBidang('APTIKA');
        $bidangB = $this->makeBidang('BIDB');
        $userA = $this->makeUser('user', $bidangA);

        $this->makeNotaDinas($bidangA, 'ND-2026-001', 'Rapat koordinasi A');
        $this->makeNotaDinas($bidangB, 'ND-2026-002', 'Rapat koordinasi B');
        $this->makeNotaDinas($bidangB, 'ND-2026-003', 'Rapat koordinasi B lagi');

        $response = $this->actingAs($userA, 'sanctum')->getJson('/api/nav-bot/summary');

        $response->assertOk();
        $response->assertJsonPath('total_per_modul.nota_dinas', 1);
    }

    public function test_admin_aptika_summary_sees_all_bidangs(): void
    {
        $bidangA = $this->makeBidang('APTIKA');
        $bidangB = $this->makeBidang('BIDB');
        $admin = $this->makeUser('admin', $bidangA);

        $this->makeNotaDinas($bidangA, 'ND-2026-001', 'Rapat koordinasi A');
        $this->makeNotaDinas($bidangB, 'ND-2026-002', 'Rapat koordinasi B');

        $response = $this->actingAs($admin, 'sanctum')->getJson('/api/nav-bot/summary');

        $response->assertOk();
        $response->assertJsonPath('total_per_modul.nota_dinas', 2);
    }

    public function test_search_is_scoped_and_covers_nota_dinas(): void
    {
        $bidangA = $this->makeBidang('APTIKA');
        $bidangB = $this->makeBidang('BIDB');
        $userA = $this->makeUser('user', $bidangA);

        $this->makeNotaDinas($bidangA, 'ND-2026-001', 'Nota dinas unikA');
        $this->makeNotaDinas($bidangB, 'ND-2026-002', 'Nota dinas unikB');

        $response = $this->actingAs($userA, 'sanctum')->getJson('/api/nav-bot/search?q=unik');

        $response->assertOk();
        $response->assertJsonPath('results.nota_dinas.0.perihal', 'Nota dinas unikA');
        $response->assertJsonMissing(['perihal' => 'Nota dinas unikB']);
    }

    public function test_search_with_empty_query_returns_empty_results(): void
    {
        $bidangA = $this->makeBidang('APTIKA');
        $userA = $this->makeUser('user', $bidangA);

        $response = $this->actingAs($userA, 'sanctum')->getJson('/api/nav-bot/search?q=');

        $response->assertOk();
        $response->assertJsonPath('results', []);
    }

    /**
     * Konsistensi config vs skema nyata: kegagalan Fase 4 awal adalah
     * nama tabel/kolom yang tidak cocok sehingga modul kosong diam-diam.
     * Test ini mengunci: semua tabel & kolom config ada, dan setiap modul
     * punya mekanisme scoping eksplisit (bidang_id, scope_via, atau global).
     */
    public function test_every_configured_module_matches_real_schema(): void
    {
        $modules = config('nav-bot.modules', []);
        $this->assertNotEmpty($modules);

        foreach ($modules as $label => $module) {
            $table = $module['table'];
            $this->assertTrue(Schema::hasTable($table), "{$label}: tabel {$table} tidak ada");

            $checkColumn = function (string $column) use ($table, $label) {
                if (str_contains($column, '.')) {
                    [$prefixTable, $prefixColumn] = explode('.', $column, 2);
                } else {
                    $prefixTable = $table;
                    $prefixColumn = $column;
                }
                $this->assertTrue(
                    Schema::hasColumn($prefixTable, $prefixColumn),
                    "{$label}: kolom {$column} tidak ada di skema"
                );
            };
            foreach ($module['select'] ?? [] as $column) {
                $checkColumn($column);
            }
            foreach ($module['search'] ?? [] as $column) {
                $checkColumn($column);
            }

            $viaValid = isset($module['scope_via'])
                && Schema::hasTable($module['scope_via']['table'])
                && Schema::hasColumn($module['scope_via']['table'], 'bidang_id');
            $hasScoping = ! empty($module['global'])
                || $viaValid
                || Schema::hasColumn($table, 'bidang_id');
            $this->assertTrue(
                $hasScoping,
                "{$label}: tidak ada mekanisme scoping (bidang_id/scope_via/global)"
            );
        }
    }

    public function test_me_returns_minimal_identity_for_route_verification(): void
    {
        $bidangA = $this->makeBidang('APTIKA');
        $userA = $this->makeUser('admin', $bidangA);

        $response = $this->actingAs($userA, 'sanctum')->getJson('/api/nav-bot/me');

        $response->assertOk();
        $response->assertJsonPath('id', $userA->id);
        $response->assertJsonPath('role', 'admin');
        $response->assertJsonPath('bidang_id', $bidangA->id);
        $response->assertJsonMissingPath('email');
    }

    public function test_summary_cached_payload_does_not_leak_first_users_identity(): void
    {
        $bidangA = $this->makeBidang('APTIKA');
        $first = User::factory()->create([
            'name' => 'Pengguna Pertama',
            'role' => 'user',
            'bidang_id' => $bidangA->id,
            'is_active' => 1,
        ]);
        $second = User::factory()->create([
            'name' => 'Pengguna Kedua',
            'role' => 'user',
            'bidang_id' => $bidangA->id,
            'is_active' => 1,
        ]);

        $this->actingAs($first, 'sanctum')->getJson('/api/nav-bot/summary')
            ->assertOk()
            ->assertJsonPath('user.name', 'Pengguna Pertama');

        // Respons kedua hit cache yang sama per bidang — identitas harus
        // tetap milik pemanggilnya, bukan user pertama yang mengisi cache.
        $this->actingAs($second, 'sanctum')->getJson('/api/nav-bot/summary')
            ->assertOk()
            ->assertJsonPath('user.name', 'Pengguna Kedua');
    }

    public function test_broken_module_does_not_break_summary_or_search(): void
    {
        Config::set('nav-bot.modules.modul_rusak', [
            'table' => 'nota_dinas',
            'select' => ['id', 'perihal'],
            'search' => ['perihal'],
            'scope_via' => [
                'table' => 'tabel_hantu_xyz',
                'foreign_key' => 'bidang_id',
                'key' => 'id',
            ],
        ]);

        $bidangA = $this->makeBidang('APTIKA');
        $userA = $this->makeUser('user', $bidangA);
        $this->makeNotaDinas($bidangA, 'ND-2026-001', 'Nota sehat selalu');

        $this->actingAs($userA, 'sanctum')->getJson('/api/nav-bot/summary')
            ->assertOk()
            ->assertJsonPath('total_per_modul.nota_dinas', 1);

        $this->actingAs($userA, 'sanctum')->getJson('/api/nav-bot/search?q=sehat')
            ->assertOk()
            ->assertJsonPath('results.nota_dinas.0.perihal', 'Nota sehat selalu')
            ->assertJsonMissingPath('results.modul_rusak');
    }

    public function test_search_treats_percent_as_literal_character(): void
    {
        $bidangA = $this->makeBidang('APTIKA');
        $userA = $this->makeUser('user', $bidangA);
        $this->makeNotaDinas($bidangA, 'ND-2026-001', 'Diskon 100% khusus');
        $this->makeNotaDinas($bidangA, 'ND-2026-002', 'Diskon 1000 khusus');

        $response = $this->actingAs($userA, 'sanctum')
            ->getJson('/api/nav-bot/search?q='.urlencode('100%'));

        $response->assertOk();
        $response->assertJsonPath('results.nota_dinas.0.perihal', 'Diskon 100% khusus');
        $response->assertJsonMissing(['perihal' => 'Diskon 1000 khusus']);
    }

    public function test_guest_cannot_access_navbot_context(): void
    {
        $this->getJson('/api/nav-bot/summary')->assertUnauthorized();
        $this->getJson('/api/nav-bot/me')->assertUnauthorized();
    }
}
