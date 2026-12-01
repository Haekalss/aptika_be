<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\ProfileController;

use App\Http\Controllers\SPD\DetailPerjalananController;
use App\Http\Controllers\SPD\PegawaiController;
use App\Http\Controllers\SPD\RekeningController;
use App\Http\Controllers\SPD\SpdPesertaController;
use App\Http\Controllers\SPD\AlatAngkutanController;

use App\Http\Controllers\LaporanController;
use App\Http\Controllers\SpdProposalController;

use App\Http\Controllers\Rekayasa\ApplicationReplicationController;
use App\Http\Controllers\Rekayasa\MentoringPerformanceController;

use App\Http\Controllers\Intop\IntegrationSummaryController;
use App\Http\Controllers\Intop\ServiceCatalogController;
use App\Http\Controllers\Intop\IntopMandateServiceSummaryController;

use App\Http\Controllers\Sidebar\DocumentStatController;
use App\Http\Controllers\Sidebar\MetricController;
use App\Http\Controllers\Sidebar\OpdUsageController;

use App\Http\Controllers\SmartJabar\JoinedAppController;
use App\Http\Controllers\SmartJabar\UsageStatController;
use App\Http\Controllers\SadaJabar\AppIntegrationController;
use App\Http\Controllers\SadaJabar\EncryptionStatController;
use App\Http\Controllers\SpdController;

use App\Http\Controllers\Appman\AppVulnerabilityController;
use App\Http\Controllers\Appman\DevelopmentTargetController;
use App\Http\Controllers\Appman\DriveJabarStatController;
use App\Http\Controllers\Appman\EmailManagementStatController;
use App\Http\Controllers\Appman\IntegrationMappingController;
use App\Http\Controllers\Appman\InventoryStatController;
use App\Http\Controllers\Appman\KatalapsRegencyController;
use App\Http\Controllers\Appman\TeamSupportFacilityController;

use App\Http\Controllers\TaskManagement\BoardController;
use App\Http\Controllers\TaskManagement\BoardMemberController;
use App\Http\Controllers\TaskManagement\TaskController;
use App\Http\Controllers\TaskManagement\TaskAttachmentController;
use App\Http\Controllers\TaskManagement\TaskCommentController;
use App\Http\Controllers\TaskManagement\TaskActivityController;
use App\Http\Controllers\TaskManagement\DashboardController;
use App\Http\Controllers\TaskManagement\MyTaskController;
use App\Http\Controllers\TaskManagement\NotificationController;

use App\Http\Controllers\MagangController;
use App\Http\Controllers\NotaDinasController;
use App\Http\Controllers\PermohonanTiController;
use App\Http\Controllers\Admin\BidangServiceController;
use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\ImpersonateController;
use App\Http\Controllers\Admin\ActiveSessionController;
use App\Http\Controllers\Admin\AdminStatsController;

use App\Http\Controllers\SmkiSpesimenTteController;
use App\Http\Controllers\Api\AsetSistemInformasiController;

// Route::post('/register', [RegisteredUserController::class, 'store']);
// Dinonaktifkan karena registrasi publik tidak diperbolehkan.
Route::post('/login', [AuthenticatedSessionController::class, 'store']);

// Form Perubahan IT (permohonan TI)
Route::prefix('form-perubahan-it')->group(function () {
    Route::get('/', [PermohonanTiController::class, 'index']);
    Route::get('/opd', [PermohonanTiController::class, 'getOpd']);
    Route::post('/', [PermohonanTiController::class, 'store']);
    Route::get('/ticket/{rfc}', [PermohonanTiController::class, 'getByRfc']);
    Route::get('/{id}', [PermohonanTiController::class, 'show']);
    Route::patch('/{id}/status', [PermohonanTiController::class, 'updateStatus']);
    Route::patch('/{id}/assign', [PermohonanTiController::class, 'assign']);
});

// =====================================================                ]);

// PUBLIC MASTER DATA & SYSTEM HEALTH
// =====================================================                ]);


// Public Health Check & Database Status
Route::get('/system/db-status', function () {
    try {
        // Tandai semua data eksisting yang bidang_id-nya masih NULL ke APTIKA (id: 3)
        $tablesToSync = [
            'users',
            'boards',
            'nota_dinas',
            'hasil_pentests',
            'kerentanans',
            'permohonan_tis',
            'magangs',
            'detail_perjalanan',
            'spds',
        ];

        $updatedCounts = [];
        foreach ($tablesToSync as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table) && \Illuminate\Support\Facades\Schema::hasColumn($table, 'bidang_id')) {
                $affected = \Illuminate\Support\Facades\DB::table($table)->whereNull('bidang_id')->update(['bidang_id' => 3]);
                $updatedCounts[$table] = $affected;
            }
        }

        $bidangsCount = \Illuminate\Support\Facades\DB::table('bidangs')->count();
        $servicesCount = \Illuminate\Support\Facades\DB::table('services')->count();
        $bidangServicesCount = \Illuminate\Support\Facades\DB::table('bidang_services')->count();
        
        $nullCheck = [];
        $isAllClean = true;
        foreach ($tablesToSync as $table) {
            if (\Illuminate\Support\Facades\Schema::hasTable($table) && \Illuminate\Support\Facades\Schema::hasColumn($table, 'bidang_id')) {
                $cnt = \Illuminate\Support\Facades\DB::table($table)->whereNull('bidang_id')->count();
                $nullCheck[$table . '_null_bidang'] = $cnt;
                if ($cnt > 0) {
                    $isAllClean = false;
                }
            }
        }

        return response()->json([
            'success' => true,
            'database' => 'connected',
            'summary' => [
                'total_bidangs' => $bidangsCount,
                'total_services' => $servicesCount,
                'total_bidang_services' => $bidangServicesCount,
            ],
            'auto_tagged_to_aptika' => $updatedCounts,
            'data_tagged_aptika_check' => array_merge($nullCheck, [
                'is_all_clean' => $isAllClean,
            ]),
            'bidangs' => \Illuminate\Support\Facades\DB::table('bidangs')->get(['id', 'code', 'name']),
        ]);
    } catch (\Throwable $e) {
        return response()->json([
            'success' => false,
            'error' => $e->getMessage(),
        ], 500);
    }
});

// Public API: Daftar Bidang / Unit Kerja Diskominfo Jabar
Route::get('/bidangs', function () {
    return response()->json([
        'success' => true,
        // Tambahkan whereNotIn untuk memfilter 5 bidang saja
        'data' => \App\Models\Bidang::whereNotIn('code', ['SEKRETARIAT', 'PLDDIG'])
            ->select(
                'id',
                'code',
                'name',
                'description'
            )->get(),
    ]);
});

// Public API: Daftar Layanan / Service
Route::get('/services', function () {
    return response()->json([
        'success' => true,
        'data' => \App\Models\Service::select(
            'id',
            'parent_id',
            'code',
            'name',
            'description'
        )
            ->orderBy('id')
            ->get(),
    ]);
});

// Pendaftaran Magang Publik & File Serving
Route::post('/magang', [MagangController::class, 'store']);
Route::post('/magang/{id}/upload-nda', [MagangController::class, 'uploadNda']);
Route::get('/storage/{path}', [MagangController::class, 'serveFile'])
    ->where('path', '.*');


// =====================================================                ]);

// AUTHENTICATED API
// =====================================================                ]);


Route::middleware(['auth:sanctum', 'active'])->group(function () {

    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy']);

    Route::get('/user', function (Request $request) {
        return $request->user();
    });

    // Endpoint profil lengkap dengan bidang dan service permission
    Route::get('/me', function (Request $request) {
        $user = $request->user();

        $user->load('bidang');

        $isAdminAptika = $user->isAdminAptika();

        // Map ketersediaan bidang_services untuk bidang user
        $bidangId = $user->bidang_id ?? 3;

        $bidangServicesMap = \App\Models\BidangService::where(
            'bidang_id',
            $bidangId
        )
            ->pluck('is_enabled', 'service_id')
            ->toArray();

        $allServices = \App\Models\Service::all();
        $servicesByParent = $allServices->keyBy('id');

        $services = $allServices->map(
            function ($service) use (
                $bidangServicesMap,
                $servicesByParent
            ) {
                $ownStatus = isset($bidangServicesMap[$service->id])
                    ? (bool) $bidangServicesMap[$service->id]
                    : true;

                if (
                    $service->parent_id &&
                    isset($servicesByParent[$service->parent_id])
                ) {
                    $parentStatus = isset(
                        $bidangServicesMap[$service->parent_id]
                    )
                        ? (bool) $bidangServicesMap[$service->parent_id]
                        : true;

                    $isEnabled = $ownStatus && $parentStatus;
                } else {
                    $isEnabled = $ownStatus;
                }

                return [
                    'id' => $service->id,
                    'parent_id' => $service->parent_id,
                    'code' => $service->code,
                    'name' => $service->name,
                    'is_enabled' => $isEnabled,
                ];
            }
        );

        return response()->json([
            'success' => true,

            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'position' => $user->position,
                'phone' => $user->phone,
                'avatar_url' => $user->avatar_url,
                'role' => $user->role,
            ],

            'bidang' => $user->bidang
                ? [
                    'id' => $user->bidang->id,
                    'code' => $user->bidang->code,
                    'name' => $user->bidang->name,
                ]
                : null,

            'services' => $services,

            'is_admin_aptika' => $isAdminAptika,
        ]);
    });

    // Profile
    Route::get('/profile', [ProfileController::class, 'edit']);
    Route::patch('/profile', [ProfileController::class, 'update']);
    Route::post('/profile', [ProfileController::class, 'update']);
    Route::delete('/profile', [ProfileController::class, 'destroy']);

    Route::put('/password', [PasswordController::class, 'update']);
    Route::put('/profile/password', [PasswordController::class, 'update']);

    // =================================================                ]);

    // MASTER DATA (REFERENSI TABEL SISTEM)
    // =================================================                ]);

    Route::prefix('master')->name('master.')->group(function () {
        Route::apiResource('rekening', RekeningController::class);
        Route::apiResource('alat-angkutan', AlatAngkutanController::class);
        Route::apiResource('pegawai', PegawaiController::class);
        Route::apiResource('nda', \App\Http\Controllers\MasterNdaController::class);
    });

    // =================================================
        // SPESIMEN TTE (TANDA TANGAN ELEKTRONIK)
        // Sumber data: master pegawai (tabel pegawai).
        // =================================================
        Route::prefix('tte')->name('tte.')->group(function () {
            Route::get('pegawai', [\App\Http\Controllers\Api\TteSpecimenController::class, 'pegawai'])->name('pegawai');
            Route::get('data/{pegawai}', [\App\Http\Controllers\Api\TteSpecimenController::class, 'data'])->name('data');
            Route::get('spesimen/{pegawai}', [\App\Http\Controllers\Api\TteSpecimenController::class, 'show'])->name('spesimen');

            // Resolver & daftar pilihan penanda tangan (dari master pegawai)
            Route::get('resolve', [\App\Http\Controllers\Api\TteResolverController::class, 'resolve'])->name('resolve');
            Route::get('resolve/image', [\App\Http\Controllers\Api\TteResolverController::class, 'image'])->name('resolve.image');
            Route::get('options', [\App\Http\Controllers\Api\TteResolverController::class, 'options'])->name('options');
        });

    // =================================================                ]);

    // ADMIN PANEL
    // =================================================                ]);


    Route::middleware(['role:admin'])
        ->prefix('admin')
        ->group(function () {

            // Statistik ringkasan dashboard admin
            Route::get(
                'stats',
                [AdminStatsController::class, 'index']
            );

            // Manajemen Pengguna
            Route::apiResource(
                'users',
                \App\Http\Controllers\Admin\UserController::class
            );

            // Konfigurasi Matriks Layanan Bidang
            Route::get(
                'bidang-services',
                [BidangServiceController::class, 'index']
            );

            Route::put(
                'bidang-services',
                [BidangServiceController::class, 'update']
            );

            // Super Admin Only
            Route::middleware(['super_admin'])->group(function () {

                // Audit Log
                Route::get(
                    'audit-logs',
                    [AuditLogController::class, 'index']
                );

                Route::get(
                    'audit-logs/{id}',
                    [AuditLogController::class, 'show']
                );

                // Impersonate User
                Route::post(
                    'impersonate/{userId}',
                    [ImpersonateController::class, 'impersonate']
                );

                Route::delete(
                    'impersonate/{userId}',
                    [ImpersonateController::class, 'stopImpersonate']
                );

                // Active Sessions & Force Logout
                Route::get(
                    'active-sessions',
                    [ActiveSessionController::class, 'index']
                );

                Route::delete(
                    'active-sessions/{tokenId}',
                    [ActiveSessionController::class, 'forceLogout']
                );
            });
        });


    // =================================================                ]);

    // LAYANAN: ADMINISTRASI SURAT
    // =================================================                ]);


    Route::middleware(['service.enabled:ADMINISTRASI_SURAT'])
        ->group(function () {

            Route::prefix('spd')->name('spd.')->group(function () {

                Route::apiResource(
                    'detail-perjalanan',
                    DetailPerjalananController::class
                );

                Route::patch(
                    'detail-perjalanan/{id}/status',
                    [
                        DetailPerjalananController::class,
                        'updateStatus'
                    ]
                );

                Route::apiResource(
                    'rekening',
                    RekeningController::class
                );

                Route::apiResource(
                    'pegawai',
                    PegawaiController::class
                );

                Route::apiResource(
                    'spd-peserta',
                    SpdPesertaController::class
                );

                Route::apiResource(
                    'alat-angkutan',
                    AlatAngkutanController::class
                );
            });

            Route::get(
                '/spd/stats',
                [SpdProposalController::class, 'stats']
            );

            Route::prefix('smartjabar')->group(function () {

                Route::get(
                    '/export',
                    [LaporanController::class, 'smartjabarExport']
                );

                Route::get(
                    '/joined-apps',
                    [JoinedAppController::class, 'index']
                );

                Route::get(
                    '/joined-apps/create',
                    [JoinedAppController::class, 'create']
                );

                Route::post(
                    '/joined-apps',
                    [JoinedAppController::class, 'store']
                );

                Route::get(
                    '/joined-apps/{id}/edit',
                    [JoinedAppController::class, 'edit']
                );

                Route::put(
                    '/joined-apps/{id}',
                    [JoinedAppController::class, 'update']
                );

                Route::delete(
                    '/joined-apps/{id}',
                    [JoinedAppController::class, 'destroy']
                );

                Route::get(
                    '/stats',
                    [UsageStatController::class, 'index']
                );

                Route::get(
                    '/stats/create',
                    [UsageStatController::class, 'create']
                );

                Route::post(
                    '/stats',
                    [UsageStatController::class, 'store']
                );

                Route::get(
                    '/stats/{id}/edit',
                    [UsageStatController::class, 'edit']
                );

                Route::put(
                    '/stats/{id}',
                    [UsageStatController::class, 'update']
                );

                Route::delete(
                    '/stats/{id}',
                    [UsageStatController::class, 'destroy']
                );
            });

            Route::prefix('spd')->group(function () {

                Route::get(
                    '/',
                    [SpdController::class, 'index']
                );

                Route::get(
                    '/{id}',
                    [SpdController::class, 'show']
                );

                Route::post(
                    '/',
                    [SpdController::class, 'store']
                );

                Route::put(
                    '/{id}',
                    [SpdController::class, 'update']
                );

                Route::delete(
                    '/{id}',
                    [SpdController::class, 'destroy']
                );

                Route::post(
                    '/laporan',
                    [SpdController::class, 'submitLaporan']
                );
            });
        });


    // =================================================                ]);

    // LAYANAN: IKI REPORT
    // =================================================                ]);


    Route::middleware(['service.enabled:IKI_REPORT'])
        ->group(function () {

            Route::middleware(['service.enabled:IKI_SADAJABAR'])->prefix('sadajabar')->group(function () {

                Route::get(
                    '/export',
                    [LaporanController::class, 'sadajabarExport']
                );

                Route::get(
                    '/integrasi',
                    [AppIntegrationController::class, 'index']
                );

                Route::get(
                    '/integrasi/create',
                    [AppIntegrationController::class, 'create']
                );

                Route::post(
                    '/integrasi',
                    [AppIntegrationController::class, 'store']
                );

                Route::get(
                    '/integrasi/{id}/edit',
                    [AppIntegrationController::class, 'edit']
                );

                Route::put(
                    '/integrasi/{id}',
                    [AppIntegrationController::class, 'update']
                );

                Route::delete(
                    '/integrasi/{id}',
                    [AppIntegrationController::class, 'destroy']
                );

                Route::get(
                    '/enkripsi',
                    [EncryptionStatController::class, 'index']
                );

                Route::get(
                    '/enkripsi/create',
                    [EncryptionStatController::class, 'create']
                );

                Route::post(
                    '/enkripsi',
                    [EncryptionStatController::class, 'store']
                );

                Route::get(
                    '/enkripsi/{id}/edit',
                    [EncryptionStatController::class, 'edit']
                );

                Route::put(
                    '/enkripsi/{id}',
                    [EncryptionStatController::class, 'update']
                );

                Route::delete(
                    '/enkripsi/{id}',
                    [EncryptionStatController::class, 'destroy']
                );
            });

            Route::prefix('rekayasa')->group(function () {

                Route::get(
                    '/export',
                    [LaporanController::class, 'rekayasaExport']
                );

                Route::get(
                    '/application-replications/summary',
                    [
                        ApplicationReplicationController::class,
                        'summary'
                    ]
                );

                Route::get(
                    '/application-replications',
                    [
                        ApplicationReplicationController::class,
                        'index'
                    ]
                );

                Route::get(
                    '/application-replications/create',
                    [
                        ApplicationReplicationController::class,
                        'create'
                    ]
                );

                Route::post(
                    '/application-replications',
                    [
                        ApplicationReplicationController::class,
                        'store'
                    ]
                );

                Route::get(
                    '/application-replications/{id}/edit',
                    [
                        ApplicationReplicationController::class,
                        'edit'
                    ]
                );

                Route::put(
                    '/application-replications/{id}',
                    [
                        ApplicationReplicationController::class,
                        'update'
                    ]
                );

                Route::delete(
                    '/application-replications/{id}',
                    [
                        ApplicationReplicationController::class,
                        'destroy'
                    ]
                );

                Route::get(
                    '/mentoring-performances',
                    [
                        MentoringPerformanceController::class,
                        'index'
                    ]
                );

                Route::get(
                    '/mentoring-performances/create',
                    [
                        MentoringPerformanceController::class,
                        'create'
                    ]
                );

                Route::post(
                    '/mentoring-performances',
                    [
                        MentoringPerformanceController::class,
                        'store'
                    ]
                );

                Route::get(
                    '/mentoring-performances/{id}/edit',
                    [
                        MentoringPerformanceController::class,
                        'edit'
                    ]
                );

                Route::put(
                    '/mentoring-performances/{id}',
                    [
                        MentoringPerformanceController::class,
                        'update'
                    ]
                );

                Route::delete(
                    '/mentoring-performances/{id}',
                    [
                        MentoringPerformanceController::class,
                        'destroy'
                    ]
                );
            });

            Route::prefix('intop')->group(function () {

                Route::get(
                    '/export',
                    [LaporanController::class, 'intopExport']
                );

                Route::get(
                    '/integration-summaries',
                    [IntegrationSummaryController::class, 'index']
                );

                Route::get(
                    '/integration-summaries/create',
                    [IntegrationSummaryController::class, 'create']
                );

                Route::post(
                    '/integration-summaries',
                    [IntegrationSummaryController::class, 'store']
                );

                Route::get(
                    '/integration-summaries/{id}/edit',
                    [IntegrationSummaryController::class, 'edit']
                );

                Route::put(
                    '/integration-summaries/{id}',
                    [IntegrationSummaryController::class, 'update']
                );

                Route::delete(
                    '/integration-summaries/{id}',
                    [IntegrationSummaryController::class, 'destroy']
                );

                Route::get(
                    '/service-catalogs',
                    [ServiceCatalogController::class, 'index']
                );

                Route::get(
                    '/service-catalogs/create',
                    [ServiceCatalogController::class, 'create']
                );

                Route::post(
                    '/service-catalogs',
                    [ServiceCatalogController::class, 'store']
                );

                Route::get(
                    '/service-catalogs/{id}/edit',
                    [ServiceCatalogController::class, 'edit']
                );

                Route::put(
                    '/service-catalogs/{id}',
                    [ServiceCatalogController::class, 'update']
                );

                Route::delete(
                    '/service-catalogs/{id}',
                    [ServiceCatalogController::class, 'destroy']
                );

                Route::get(
                    '/intop-mandate-service-summaries',
                    [
                        IntopMandateServiceSummaryController::class,
                        'index'
                    ]
                );

                Route::get(
                    '/intop-mandate-service-summaries/create',
                    [
                        IntopMandateServiceSummaryController::class,
                        'create'
                    ]
                );

                Route::post(
                    '/intop-mandate-service-summaries',
                    [
                        IntopMandateServiceSummaryController::class,
                        'store'
                    ]
                );

                Route::get(
                    '/intop-mandate-service-summaries/{id}/edit',
                    [
                        IntopMandateServiceSummaryController::class,
                        'edit'
                    ]
                );

                Route::put(
                    '/intop-mandate-service-summaries/{id}',
                    [
                        IntopMandateServiceSummaryController::class,
                        'update'
                    ]
                );

                Route::delete(
                    '/intop-mandate-service-summaries/{id}',
                    [
                        IntopMandateServiceSummaryController::class,
                        'destroy'
                    ]
                );
            });

            Route::prefix('sidebar')->group(function () {

                Route::get(
                    '/export',
                    [LaporanController::class, 'sidebarExport']
                );

                Route::get(
                    '/document-stats',
                    [DocumentStatController::class, 'index']
                );

                Route::get(
                    '/document-stats/create',
                    [DocumentStatController::class, 'create']
                );

                Route::post(
                    '/document-stats',
                    [DocumentStatController::class, 'store']
                );

                Route::get(
                    '/document-stats/{id}/edit',
                    [DocumentStatController::class, 'edit']
                );

                Route::put(
                    '/document-stats/{id}',
                    [DocumentStatController::class, 'update']
                );

                Route::delete(
                    '/document-stats/{id}',
                    [DocumentStatController::class, 'destroy']
                );

                Route::get(
                    '/metrics',
                    [MetricController::class, 'index']
                );

                Route::get(
                    '/metrics/create',
                    [MetricController::class, 'create']
                );

                Route::post(
                    '/metrics',
                    [MetricController::class, 'store']
                );

                Route::get(
                    '/metrics/{id}/edit',
                    [MetricController::class, 'edit']
                );

                Route::put(
                    '/metrics/{id}',
                    [MetricController::class, 'update']
                );

                Route::delete(
                    '/metrics/{id}',
                    [MetricController::class, 'destroy']
                );

                Route::get(
                    '/opd-usages',
                    [OpdUsageController::class, 'index']
                );

                Route::get(
                    '/opd-usages/create',
                    [OpdUsageController::class, 'create']
                );

                Route::post(
                    '/opd-usages',
                    [OpdUsageController::class, 'store']
                );

                Route::get(
                    '/opd-usages/{id}/edit',
                    [OpdUsageController::class, 'edit']
                );

                Route::put(
                    '/opd-usages/{id}',
                    [OpdUsageController::class, 'update']
                );

                Route::delete(
                    '/opd-usages/{id}',
                    [OpdUsageController::class, 'destroy']
                );
            });

            Route::prefix('appman')->group(function () {

                Route::get(
                    '/export',
                    [LaporanController::class, 'appmanExport']
                );

                // Kerentanan pada aplikasi Pemprov Jabar
                Route::get(
                    '/app-vulnerabilities',
                    [AppVulnerabilityController::class, 'index']
                );

                Route::get(
                    '/app-vulnerabilities/create',
                    [AppVulnerabilityController::class, 'create']
                );

                Route::post(
                    '/app-vulnerabilities',
                    [AppVulnerabilityController::class, 'store']
                );

                Route::get(
                    '/app-vulnerabilities/{id}/edit',
                    [AppVulnerabilityController::class, 'edit']
                );

                Route::put(
                    '/app-vulnerabilities/{id}',
                    [AppVulnerabilityController::class, 'update']
                );

                Route::delete(
                    '/app-vulnerabilities/{id}',
                    [AppVulnerabilityController::class, 'destroy']
                );

                // Aplikasi / layanan yang menjadi target pengembangan
                Route::get(
                    '/development-targets',
                    [DevelopmentTargetController::class, 'index']
                );

                Route::get(
                    '/development-targets/create',
                    [DevelopmentTargetController::class, 'create']
                );

                Route::post(
                    '/development-targets',
                    [DevelopmentTargetController::class, 'store']
                );

                Route::get(
                    '/development-targets/{id}/edit',
                    [DevelopmentTargetController::class, 'edit']
                );

                Route::put(
                    '/development-targets/{id}',
                    [DevelopmentTargetController::class, 'update']
                );

                Route::delete(
                    '/development-targets/{id}',
                    [DevelopmentTargetController::class, 'destroy']
                );

                // Layanan Drive Jabar
                Route::get(
                    '/drive-jabar-stats',
                    [DriveJabarStatController::class, 'index']
                );

                Route::get(
                    '/drive-jabar-stats/create',
                    [DriveJabarStatController::class, 'create']
                );

                Route::post(
                    '/drive-jabar-stats',
                    [DriveJabarStatController::class, 'store']
                );

                Route::get(
                    '/drive-jabar-stats/{id}/edit',
                    [DriveJabarStatController::class, 'edit']
                );

                Route::put(
                    '/drive-jabar-stats/{id}',
                    [DriveJabarStatController::class, 'update']
                );

                Route::delete(
                    '/drive-jabar-stats/{id}',
                    [DriveJabarStatController::class, 'destroy']
                );

                // Layanan Pengelolaan Email
                Route::get(
                    '/email-management-stats',
                    [EmailManagementStatController::class, 'index']
                );

                Route::get(
                    '/email-management-stats/create',
                    [EmailManagementStatController::class, 'create']
                );

                Route::post(
                    '/email-management-stats',
                    [EmailManagementStatController::class, 'store']
                );

                Route::get(
                    '/email-management-stats/{id}/edit',
                    [EmailManagementStatController::class, 'edit']
                );

                Route::put(
                    '/email-management-stats/{id}',
                    [EmailManagementStatController::class, 'update']
                );

                Route::delete(
                    '/email-management-stats/{id}',
                    [EmailManagementStatController::class, 'destroy']
                );

                // Pemetaan integrasi aplikasi
                Route::get(
                    '/integration-mappings',
                    [IntegrationMappingController::class, 'index']
                );

                Route::get(
                    '/integration-mappings/create',
                    [IntegrationMappingController::class, 'create']
                );

                Route::post(
                    '/integration-mappings',
                    [IntegrationMappingController::class, 'store']
                );

                Route::get(
                    '/integration-mappings/{id}/edit',
                    [IntegrationMappingController::class, 'edit']
                );

                Route::put(
                    '/integration-mappings/{id}',
                    [IntegrationMappingController::class, 'update']
                );

                Route::delete(
                    '/integration-mappings/{id}',
                    [IntegrationMappingController::class, 'destroy']
                );

                // Pendataan aplikasi 2026
                Route::get(
                    '/inventory-stats',
                    [InventoryStatController::class, 'index']
                );

                Route::get(
                    '/inventory-stats/create',
                    [InventoryStatController::class, 'create']
                );

                Route::post(
                    '/inventory-stats',
                    [InventoryStatController::class, 'store']
                );

                Route::get(
                    '/inventory-stats/{id}/edit',
                    [InventoryStatController::class, 'edit']
                );

                Route::put(
                    '/inventory-stats/{id}',
                    [InventoryStatController::class, 'update']
                );

                Route::delete(
                    '/inventory-stats/{id}',
                    [InventoryStatController::class, 'destroy']
                );

                // Katalaps Kabupaten Kota
                Route::get(
                    '/katalaps-regencies',
                    [KatalapsRegencyController::class, 'index']
                );

                Route::get(
                    '/katalaps-regencies/create',
                    [KatalapsRegencyController::class, 'create']
                );

                Route::post(
                    '/katalaps-regencies',
                    [KatalapsRegencyController::class, 'store']
                );

                Route::get(
                    '/katalaps-regencies/{id}/edit',
                    [KatalapsRegencyController::class, 'edit']
                );

                Route::put(
                    '/katalaps-regencies/{id}',
                    [KatalapsRegencyController::class, 'update']
                );

                Route::delete(
                    '/katalaps-regencies/{id}',
                    [KatalapsRegencyController::class, 'destroy']
                );

                // Fasilitasi dukungan tim pada pengembangan aplikasi
                Route::get(
                    '/team-support-facilities',
                    [TeamSupportFacilityController::class, 'index']
                );

                Route::get(
                    '/team-support-facilities/create',
                    [TeamSupportFacilityController::class, 'create']
                );

                Route::post(
                    '/team-support-facilities',
                    [TeamSupportFacilityController::class, 'store']
                );

                Route::get(
                    '/team-support-facilities/{id}/edit',
                    [TeamSupportFacilityController::class, 'edit']
                );

                Route::put(
                    '/team-support-facilities/{id}',
                    [TeamSupportFacilityController::class, 'update']
                );

                Route::delete(
                    '/team-support-facilities/{id}',
                    [TeamSupportFacilityController::class, 'destroy']
                );
            });
        });


    // =================================================                ]);

    // LAYANAN: MANAJEMEN TUGAS DIGITAL
    // =================================================                ]);


    Route::middleware(['service.enabled:MANAJEMEN_TUGAS'])
        ->group(function () {

            Route::prefix('task-management')->group(function () {

                Route::get(
                    '/boards',
                    [BoardController::class, 'index']
                );

                Route::post(
                    '/boards',
                    [BoardController::class, 'store']
                );

                Route::get(
                    '/boards/{id}',
                    [BoardController::class, 'show']
                );

                Route::put(
                    '/boards/{id}',
                    [BoardController::class, 'update']
                );

                Route::delete(
                    '/boards/{id}',
                    [BoardController::class, 'destroy']
                );

                Route::post(
                    '/boards/{boardId}/members/join',
                    [BoardMemberController::class, 'join']
                );

                Route::get(
                    '/boards/{boardId}/members',
                    [BoardMemberController::class, 'members']
                );

                Route::get(
                    '/boards/{boardId}/join-requests',
                    [BoardMemberController::class, 'joinRequests']
                );

                Route::post(
                    '/boards/{boardId}/members/{userId}/approve',
                    [BoardMemberController::class, 'approve']
                );

                Route::post(
                    '/boards/{boardId}/members/{userId}/reject',
                    [BoardMemberController::class, 'reject']
                );

                Route::patch(
                    '/boards/{boardId}/members/{userId}/permission',
                    [BoardMemberController::class, 'updatePermission']
                );

                Route::delete(
                    '/boards/{boardId}/members/leave',
                    [BoardMemberController::class, 'leave']
                );

                Route::get(
                    '/tasks',
                    [TaskController::class, 'index']
                );

                Route::post(
                    '/tasks',
                    [TaskController::class, 'store']
                );

                Route::get(
                    '/tasks/my',
                    [TaskController::class, 'myTasks']
                );

                Route::get(
                    '/tasks/{id}',
                    [TaskController::class, 'show']
                );

                Route::put(
                    '/tasks/{id}',
                    [TaskController::class, 'update']
                );

                Route::patch(
                    '/tasks/{id}/status',
                    [TaskController::class, 'updateStatus']
                );

                Route::patch(
                    '/tasks/{id}/approve',
                    [TaskController::class, 'approve']
                );

                Route::delete(
                    '/tasks/{id}',
                    [TaskController::class, 'destroy']
                );

                Route::get(
                    '/task-comments',
                    [TaskCommentController::class, 'index']
                );

                Route::post(
                    '/task-comments',
                    [TaskCommentController::class, 'store']
                );

                Route::delete(
                    '/task-comments/{id}',
                    [TaskCommentController::class, 'destroy']
                );

                Route::get(
                    '/task-attachments',
                    [TaskAttachmentController::class, 'index']
                );

                Route::post(
                    '/task-attachments',
                    [TaskAttachmentController::class, 'store']
                );

                Route::delete(
                    '/task-attachments/{id}',
                    [TaskAttachmentController::class, 'destroy']
                );

                Route::get(
                    '/task-activities',
                    [TaskActivityController::class, 'index']
                );

                Route::get(
                    '/dashboard',
                    [DashboardController::class, 'index']
                );

                Route::get(
                    '/my-tasks',
                    [MyTaskController::class, 'index']
                );

                // Notifications
                // Urutan penting: route khusus sebelum /{id}
                Route::get(
                    '/notifications',
                    [NotificationController::class, 'index']
                );

                Route::get(
                    '/notifications/unread-count',
                    [NotificationController::class, 'unreadCount']
                );

                Route::patch(
                    '/notifications/read-all',
                    [NotificationController::class, 'markAllAsRead']
                );

                Route::patch(
                    '/notifications/{id}/read',
                    [NotificationController::class, 'markAsRead']
                );

                Route::delete(
                    '/notifications/{id}',
                    [NotificationController::class, 'destroy']
                );
            });
        });


    // =================================================                ]);

    // LAYANAN: MAGANG
    // =================================================                ]);


    Route::middleware(['service.enabled:MAGANG'])
        ->group(function () {

            Route::post(
                'magang/{id}/upload-nda',
                [MagangController::class, 'uploadNda']
            );

            Route::apiResource(
                'magang',
                MagangController::class
            )->except(['store']);
        });


    // =================================================                ]);

    // LAYANAN: ADMINISTRASI SURAT - BAGIAN 2
    // =================================================                ]);


    Route::middleware(['service.enabled:ADMINISTRASI_SURAT'])
        ->group(function () {

            // Nota Dinas
            Route::apiResource(
                'nota-dinas',
                NotaDinasController::class
            );

            Route::get(
                'nota-dinas-export',
                [NotaDinasController::class, 'export']
            );

            // Hasil Pentest
            Route::apiResource(
                'hasil-pentest',
                \App\Http\Controllers\HasilPentestController::class
            );

            Route::get(
                'hasil-pentest-export',
                [\App\Http\Controllers\HasilPentestController::class, 'export']
            );

            // Kerentanan
            Route::apiResource(
                'kerentanan',
                \App\Http\Controllers\KerentananController::class
            );

            Route::get(
                'kerentanan-export',
                [\App\Http\Controllers\KerentananController::class, 'export']
            );
        });

    // =================================================                ]);

    // LAYANAN: SMKI - MANAJEMEN DAFTAR SOFTWARE STANDAR & ASET TI
    // =================================================                ]);


    Route::middleware(['service.enabled:SMKI'])
        ->prefix('smki')
        ->group(function () {
            Route::put('komunikasi/header', [\App\Http\Controllers\Smki\SmkiKomunikasiController::class, 'updateHeader']);
            Route::apiResource('komunikasi', \App\Http\Controllers\Smki\SmkiKomunikasiController::class)
                ->names([
                    'index' => 'smki.komunikasi.index',
                    'store' => 'smki.komunikasi.store',
                    'show' => 'smki.komunikasi.show',
                    'update' => 'smki.komunikasi.update',
                    'destroy' => 'smki.komunikasi.destroy',
                ]);

            // Formulir Review Hak Akses (FR-034)
            Route::get('review-hak-akses/lookup', [\App\Http\Controllers\Smki\SmkiReviewHakAksesController::class, 'lookup']);
            Route::apiResource('review-hak-akses', \App\Http\Controllers\Smki\SmkiReviewHakAksesController::class);

            // Formulir Log Perubahan (FR-032)
            Route::get('log-perubahan/lookup', [\App\Http\Controllers\Smki\SmkiLogPerubahanController::class, 'lookup']);
            Route::apiResource('log-perubahan', \App\Http\Controllers\Smki\SmkiLogPerubahanController::class);

            // Formulir Daftar Role / User Access Matrix (FR-033)
            Route::get('daftar-role/{daftar_role}/export-docx', [\App\Http\Controllers\Smki\SmkiDaftarRoleController::class, 'exportDocx'])
                ->name('smki.daftar-role.export-docx');
            Route::get('daftar-role/lookup', [\App\Http\Controllers\Smki\SmkiDaftarRoleController::class, 'lookup']);
            Route::apiResource('daftar-role', \App\Http\Controllers\Smki\SmkiDaftarRoleController::class)
                ->names([
                    'index' => 'smki.daftar-role.index',
                    'store' => 'smki.daftar-role.store',
                    'show' => 'smki.daftar-role.show',
                    'update' => 'smki.daftar-role.update',
                    'destroy' => 'smki.daftar-role.destroy',
                ]);

            // Formulir Tindakan Perbaikan dan Pencegahan (FR-009)
            Route::get('tindakan-perbaikan/lookup', [\App\Http\Controllers\Smki\SmkiTindakanPerbaikanController::class, 'lookup']);
            Route::post('tindakan-perbaikan/{tindakanPerbaikan}/submit', [\App\Http\Controllers\Smki\SmkiTindakanPerbaikanController::class, 'submit']);
            Route::post('tindakan-perbaikan/{tindakanPerbaikan}/verify', [\App\Http\Controllers\Smki\SmkiTindakanPerbaikanController::class, 'verify']);
            Route::get('tindakan-perbaikan/{tindakanPerbaikan}/export-docx', [\App\Http\Controllers\Smki\SmkiTindakanPerbaikanExportController::class, 'docx']);
            Route::get('tindakan-perbaikan/{tindakanPerbaikan}/export-pdf', [\App\Http\Controllers\Smki\SmkiTindakanPerbaikanExportController::class, 'pdf']);
            Route::get('tindakan-perbaikan/{tindakanPerbaikan}/export-pdf-data', [\App\Http\Controllers\Smki\SmkiTindakanPerbaikanExportController::class, 'pdfData']);
            Route::apiResource('tindakan-perbaikan', \App\Http\Controllers\Smki\SmkiTindakanPerbaikanController::class)
                ->parameters(['tindakan-perbaikan' => 'tindakanPerbaikan']);

            // Evaluasi Kinerja Penyedia Barang/Jasa (FR-021)
            Route::get('evaluasi-penyedia/master', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'master'])
                ->name('smki.evaluasi-penyedia.master');
            Route::get('evaluasi-penyedia/admins', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'admins'])
                ->name('smki.evaluasi-penyedia.admins');
            Route::get('evaluasi-penyedia/{evaluasiPenyedia}/riwayat', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'riwayat'])
                ->name('smki.evaluasi-penyedia.riwayat');
            Route::get('evaluasi-penyedia/{evaluasiPenyedia}/riwayat/{log}/penilaian', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'snapshot'])
                ->name('smki.evaluasi-penyedia.snapshot');
            Route::put('evaluasi-penyedia/{evaluasiPenyedia}/identifikasi', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'updateIdentifikasi'])
                ->name('smki.evaluasi-penyedia.identifikasi');
            Route::put('evaluasi-penyedia/{evaluasiPenyedia}/penilaian', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'updatePenilaian'])
                ->name('smki.evaluasi-penyedia.penilaian');
            Route::post('evaluasi-penyedia/{evaluasiPenyedia}/hitung', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'hitung'])
                ->name('smki.evaluasi-penyedia.hitung');
            Route::post('evaluasi-penyedia/{evaluasiPenyedia}/ajukan', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'ajukan'])
                ->name('smki.evaluasi-penyedia.ajukan');
            Route::post('evaluasi-penyedia/{evaluasiPenyedia}/setujui', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'setujui'])
                ->name('smki.evaluasi-penyedia.setujui');
            Route::post('evaluasi-penyedia/{evaluasiPenyedia}/kembalikan', [\App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class, 'kembalikan'])
                ->name('smki.evaluasi-penyedia.kembalikan');
            Route::apiResource('evaluasi-penyedia', \App\Http\Controllers\Smki\SmkiEvaluasiPenyediaController::class)
                ->parameters(['evaluasi-penyedia' => 'evaluasiPenyedia'])
                ->only(['index', 'store', 'show', 'destroy'])
                ->names([
                    'index' => 'smki.evaluasi-penyedia.index',
                    'store' => 'smki.evaluasi-penyedia.store',
                    'show' => 'smki.evaluasi-penyedia.show',
                    'destroy' => 'smki.evaluasi-penyedia.destroy',
                ]);
            Route::get('penyedia', [\App\Http\Controllers\Smki\SmkiPenyediaJasaController::class, 'lookup'])
                ->name('smki.penyedia.lookup');
            Route::post('penyedia', [\App\Http\Controllers\Smki\SmkiPenyediaJasaController::class, 'store'])
                ->name('smki.penyedia.store');

            Route::get('backup-restore/lookup', [\App\Http\Controllers\Smki\SmkiBackupRestoreController::class, 'lookup']);
            Route::get('backup-restore/{report}/signatories/{role}/specimen', [\App\Http\Controllers\Smki\SmkiBackupRestoreExportController::class, 'specimen'])->whereNumber('report')->whereIn('role', ['pelaksana', 'penanggung-jawab']);
            Route::get('backup-restore/{report}/export-docx', [\App\Http\Controllers\Smki\SmkiBackupRestoreExportController::class, 'docx'])->whereNumber('report');
            Route::post('backup-restore/{report}/entries/{entry}/attachments', [\App\Http\Controllers\Smki\SmkiBackupRestoreAttachmentController::class, 'store'])->whereNumber(['report', 'entry']);
            Route::get('backup-restore/{report}/attachments/{attachment}', [\App\Http\Controllers\Smki\SmkiBackupRestoreAttachmentController::class, 'show'])->whereNumber(['report', 'attachment']);
            Route::delete('backup-restore/{report}/attachments/{attachment}', [\App\Http\Controllers\Smki\SmkiBackupRestoreAttachmentController::class, 'destroy'])->whereNumber(['report', 'attachment']);
            Route::apiResource('backup-restore', \App\Http\Controllers\Smki\SmkiBackupRestoreController::class)
                ->parameters(['backup-restore' => 'report'])->whereNumber('report');

            Route::get('removable-media/lookup', [\App\Http\Controllers\Smki\SmkiRemovableMediaController::class, 'lookup']);
            Route::get('removable-media/{removable_media}/export-data', [\App\Http\Controllers\Smki\SmkiRemovableMediaController::class, 'exportData']);
            Route::apiResource('removable-media', \App\Http\Controllers\Smki\SmkiRemovableMediaController::class)
                ->parameters(['removable-media' => 'removable_media']);

            // Capacity Planning (FR-026)
            Route::get('capacity-planning/export-data', [\App\Http\Controllers\Smki\SmkiCapacityPlanningController::class, 'exportData'])
                ->name('smki.capacity-planning.export-data');
            Route::get('capacity-planning', [\App\Http\Controllers\Smki\SmkiCapacityPlanningController::class, 'index'])
                ->name('smki.capacity-planning.index');
            Route::post('capacity-planning/assets', [\App\Http\Controllers\Smki\SmkiCapacityPlanningController::class, 'store'])
                ->name('smki.capacity-planning.assets.store');
            Route::put('capacity-planning/assets/{asset}', [\App\Http\Controllers\Smki\SmkiCapacityPlanningController::class, 'update'])
                ->name('smki.capacity-planning.assets.update');
            Route::delete('capacity-planning/assets/{asset}', [\App\Http\Controllers\Smki\SmkiCapacityPlanningController::class, 'destroy'])
                ->name('smki.capacity-planning.assets.destroy');
            Route::put('capacity-planning/assets/{asset}/logs', [\App\Http\Controllers\Smki\SmkiCapacityPlanningController::class, 'saveLog'])
                ->name('smki.capacity-planning.logs.save');
            // Daftar Aset Virtual (FR-035)
            Route::apiResource('daftar-aset-virtual', \App\Http\Controllers\Smki\SmkiDaftarAsetVirtualController::class)
                ->parameters(['daftar-aset-virtual' => 'daftar_aset_virtual'])
                ->names([
                    'index' => 'smki.daftar-aset-virtual.index',
                    'store' => 'smki.daftar-aset-virtual.store',
                    'show' => 'smki.daftar-aset-virtual.show',
                    'update' => 'smki.daftar-aset-virtual.update',
                    'destroy' => 'smki.daftar-aset-virtual.destroy',
                ]);

            Route::get('software-standar/lookup', [\App\Http\Controllers\Smki\SmkiSoftwareStandarController::class, 'lookup']);
            Route::get('software-standar/export-docx', [\App\Http\Controllers\Smki\SmkiSoftwareStandarController::class, 'exportDocx']);
            Route::apiResource('software-standar', \App\Http\Controllers\Smki\SmkiSoftwareStandarController::class);

            // Daftar Rekaman (Formulir FR-003)
            Route::get('daftar-rekaman/lookup', [\App\Http\Controllers\Smki\SmkiDaftarRekamanController::class, 'lookup'])
                ->name('smki.daftar-rekaman.lookup');
            Route::get('daftar-rekaman/export-docx', [\App\Http\Controllers\Smki\SmkiDaftarRekamanController::class, 'exportDocx'])
                ->name('smki.daftar-rekaman.export-docx');
            Route::apiResource('daftar-rekaman', \App\Http\Controllers\Smki\SmkiDaftarRekamanController::class)
                ->names([
                    'index'   => 'smki.daftar-rekaman.index',
                    'store'   => 'smki.daftar-rekaman.store',
                    'show'    => 'smki.daftar-rekaman.show',
                    'update'  => 'smki.daftar-rekaman.update',
                    'destroy' => 'smki.daftar-rekaman.destroy',
                ]);

            // Daftar Penyedia Barang/Jasa (Formulir FR-020)
            Route::get('daftar-penyedia/lookup', [\App\Http\Controllers\Smki\SmkiPenyediaBarangJasaController::class, 'lookup'])
                ->name('smki.daftar-penyedia.lookup');
            Route::get('daftar-penyedia/export-docx', [\App\Http\Controllers\Smki\SmkiPenyediaBarangJasaController::class, 'exportDocx'])
                ->name('smki.daftar-penyedia.export-docx');
            Route::apiResource('daftar-penyedia', \App\Http\Controllers\Smki\SmkiPenyediaBarangJasaController::class)
                ->names([
                    'index'   => 'smki.daftar-penyedia.index',
                    'store'   => 'smki.daftar-penyedia.store',
                    'show'    => 'smki.daftar-penyedia.show',
                    'update'  => 'smki.daftar-penyedia.update',
                    'destroy' => 'smki.daftar-penyedia.destroy',
                ]);

            // Formulir Evaluasi Kepatuhan Terhadap Regulasi dan Aturan Lain (FR-044)
            Route::get('evaluasi-kepatuhan/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiEvaluasiKepatuhanController::class, 'exportDocx'])
                ->name('smki.evaluasi-kepatuhan.export-docx');
            Route::apiResource('evaluasi-kepatuhan', \App\Http\Controllers\Smki\SmkiEvaluasiKepatuhanController::class)
                ->names([
                    'index'   => 'smki.evaluasi-kepatuhan.index',
                    'store'   => 'smki.evaluasi-kepatuhan.store',
                    'show'    => 'smki.evaluasi-kepatuhan.show',
                    'update'  => 'smki.evaluasi-kepatuhan.update',
                    'destroy' => 'smki.evaluasi-kepatuhan.destroy',
                ]);

            // Formulir Review Log (FR-040)
            Route::get('review-log/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiReviewLogController::class, 'exportDocx'])
                ->name('smki.review-log.export-docx');
            Route::apiResource('review-log', \App\Http\Controllers\Smki\SmkiReviewLogController::class)
                ->names([
                    'index'   => 'smki.review-log.index',
                    'store'   => 'smki.review-log.store',
                    'show'    => 'smki.review-log.show',
                    'update'  => 'smki.review-log.update',
                    'destroy' => 'smki.review-log.destroy',
                ]);

            // Formulir Bring Your Own Device / Penggunaan Perangkat Pribadi (FR-045)
            Route::get('perangkat-pribadi/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiByodController::class, 'exportDocx'])
                ->name('smki.perangkat-pribadi.export-docx');
            Route::apiResource('perangkat-pribadi', \App\Http\Controllers\Smki\SmkiByodController::class)
                ->names([
                    'index'   => 'smki.perangkat-pribadi.index',
                    'store'   => 'smki.perangkat-pribadi.store',
                    'show'    => 'smki.perangkat-pribadi.show',
                    'update'  => 'smki.perangkat-pribadi.update',
                    'destroy' => 'smki.perangkat-pribadi.destroy',
                ]);

            // Formulir Reviu Monitoring dan Pemeliharaan CCTV (FR-038)
            Route::get('reviu-cctv/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiReviuCctvController::class, 'exportDocx'])
                ->name('smki.reviu-cctv.export-docx');
            Route::apiResource('reviu-cctv', \App\Http\Controllers\Smki\SmkiReviuCctvController::class)
                ->names([
                    'index'   => 'smki.reviu-cctv.index',
                    'store'   => 'smki.reviu-cctv.store',
                    'show'    => 'smki.reviu-cctv.show',
                    'update'  => 'smki.reviu-cctv.update',
                    'destroy' => 'smki.reviu-cctv.destroy',
                ]);

            // Formulir Laporan Evaluasi dan Pengujian DRP (FR-039)
            Route::get('evaluasi-drp/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiDrpEvaluasiController::class, 'exportDocx'])
                ->name('smki.evaluasi-drp.export-docx');
            Route::apiResource('evaluasi-drp', \App\Http\Controllers\Smki\SmkiDrpEvaluasiController::class)
                ->names([
                    'index'   => 'smki.evaluasi-drp.index',
                    'store'   => 'smki.evaluasi-drp.store',
                    'show'    => 'smki.evaluasi-drp.show',
                    'update'  => 'smki.evaluasi-drp.update',
                    'destroy' => 'smki.evaluasi-drp.destroy',
                ]);

            // Formulir Checklist Monitoring dan Pemeliharaan CCTV (FR-037)
            Route::get('pemeriksaan-cctv/terakhir', [\App\Http\Controllers\Smki\SmkiPemeriksaanCctvController::class, 'terakhir'])
                ->name('smki.pemeriksaan-cctv.terakhir');
            Route::get('pemeriksaan-cctv/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiPemeriksaanCctvController::class, 'exportDocx'])
                ->name('smki.pemeriksaan-cctv.export-docx');
            Route::apiResource('pemeriksaan-cctv', \App\Http\Controllers\Smki\SmkiPemeriksaanCctvController::class)
                ->names([
                    'index'   => 'smki.pemeriksaan-cctv.index',
                    'store'   => 'smki.pemeriksaan-cctv.store',
                    'show'    => 'smki.pemeriksaan-cctv.show',
                    'update'  => 'smki.pemeriksaan-cctv.update',
                    'destroy' => 'smki.pemeriksaan-cctv.destroy',
                ]);

            // Berita Acara Penghancuran Media (FR014-SMKI)
            Route::get('berita-acara/lookup', [\App\Http\Controllers\Smki\SmkiBeritaAcaraController::class, 'lookup'])
                ->name('smki.berita-acara.lookup');
            Route::get('berita-acara/export-docx', [\App\Http\Controllers\Smki\SmkiBeritaAcaraController::class, 'exportDocx'])
                ->name('smki.berita-acara.export-docx-all');
            Route::get('berita-acara/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiBeritaAcaraController::class, 'exportDocx'])
                ->name('smki.berita-acara.export-docx-single');
            Route::apiResource('berita-acara', \App\Http\Controllers\Smki\SmkiBeritaAcaraController::class)
                ->names([
                    'index'   => 'smki.berita-acara.index',
                    'store'   => 'smki.berita-acara.store',
                    'show'    => 'smki.berita-acara.show',
                    'update'  => 'smki.berita-acara.update',
                    'destroy' => 'smki.berita-acara.destroy',
                ]);
            // Daftar Aset TI (dalam prefix smki)
            Route::get('daftar-aset-ti/lookup', [\App\Http\Controllers\DaftarAsetTiController::class, 'lookup'])
                ->name('smki.daftar-aset-ti.lookup');
            Route::apiResource('daftar-aset-ti', \App\Http\Controllers\DaftarAsetTiController::class)
                ->names([
                    'index'   => 'smki.daftar-aset-ti.index',
                    'store'   => 'smki.daftar-aset-ti.store',
                    'show'    => 'smki.daftar-aset-ti.show',
                    'update'  => 'smki.daftar-aset-ti.update',
                    'destroy' => 'smki.daftar-aset-ti.destroy',
                ]);

            Route::get('daftar-aset-sdm/lookup', [\App\Http\Controllers\Smki\SmkiAsetSdmController::class, 'lookup'])
                ->name('smki.daftar-aset-sdm.lookup');
            Route::apiResource('daftar-aset-sdm', \App\Http\Controllers\Smki\SmkiAsetSdmController::class)
                ->names([
                    'index'   => 'smki.daftar-aset-sdm.index',
                    'store'   => 'smki.daftar-aset-sdm.store',
                    'show'    => 'smki.daftar-aset-sdm.show',
                    'update'  => 'smki.daftar-aset-sdm.update',
                    'destroy' => 'smki.daftar-aset-sdm.destroy',
                ]);

            Route::get('perubahan-it/lookup', [\App\Http\Controllers\Smki\SmkiPerubahanItController::class, 'lookup']);
            Route::get('perubahan-it/{id}/lampiran/{lampiranId}', [\App\Http\Controllers\Smki\SmkiPerubahanItController::class, 'unduhLampiran']);
            Route::post('perubahan-it/{id}/aksi', [\App\Http\Controllers\Smki\SmkiPerubahanItController::class, 'aksi']);
            Route::apiResource('perubahan-it', \App\Http\Controllers\Smki\SmkiPerubahanItController::class)
                ->parameters(['perubahan-it' => 'id']);

            Route::prefix('spesimen-tte')->group(function () {
                Route::get('saya', [SmkiSpesimenTteController::class, 'saya']);
                Route::post('/', [SmkiSpesimenTteController::class, 'simpan']);
                Route::delete('/', [SmkiSpesimenTteController::class, 'hapus']);
                Route::get('{userId}', [SmkiSpesimenTteController::class, 'tampil'])->whereNumber('userId');
            });
                            
            // Formulir Hardening Pengecekan Aset (FR-047)
            Route::get('formulir-hardening/lookup', [\App\Http\Controllers\Smki\SmkiFormulirHardeningController::class, 'lookup'])
                ->name('smki.formulir-hardening.lookup');
            Route::get('formulir-hardening/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiFormulirHardeningController::class, 'exportDocx'])
                ->name('smki.formulir-hardening.export-docx');
            Route::apiResource('formulir-hardening', \App\Http\Controllers\Smki\SmkiFormulirHardeningController::class)
                ->names([
                    'index'   => 'smki.formulir-hardening.index',
                    'store'   => 'smki.formulir-hardening.store',
                    'show'    => 'smki.formulir-hardening.show',
                    'update'  => 'smki.formulir-hardening.update',
                    'destroy' => 'smki.formulir-hardening.destroy',
                ]);

            // Checklist Penilaian Kerentanan Aplikasi Web
            Route::get('kerentanan-web/lookup', [\App\Http\Controllers\Smki\SmkiKerentananWebController::class, 'lookup'])
                ->name('smki.kerentanan-web.lookup');
            Route::get('kerentanan-web/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiKerentananWebController::class, 'exportDocx'])
                ->name('smki.kerentanan-web.export-docx');
            Route::apiResource('kerentanan-web', \App\Http\Controllers\Smki\SmkiKerentananWebController::class)
                ->names([
                    'index'   => 'smki.kerentanan-web.index',
                    'store'   => 'smki.kerentanan-web.store',
                    'show'    => 'smki.kerentanan-web.show',
                    'update'  => 'smki.kerentanan-web.update',
                    'destroy' => 'smki.kerentanan-web.destroy',
                ]);

            // Daftar Kriptografi SMKI
            Route::get('daftar-kriptografi/lookup', [\App\Http\Controllers\Smki\SmkiDaftarKriptografiController::class, 'lookup'])
                ->name('smki.daftar-kriptografi.lookup');
            Route::get('daftar-kriptografi/{id}/export-excel', [\App\Http\Controllers\Smki\SmkiDaftarKriptografiController::class, 'exportExcel'])
                ->name('smki.daftar-kriptografi.export-excel');
            Route::apiResource('daftar-kriptografi', \App\Http\Controllers\Smki\SmkiDaftarKriptografiController::class)
                ->names([
                    'index'   => 'smki.daftar-kriptografi.index',
                    'store'   => 'smki.daftar-kriptografi.store',
                    'show'    => 'smki.daftar-kriptografi.show',
                    'update'  => 'smki.daftar-kriptografi.update',
                    'destroy' => 'smki.daftar-kriptografi.destroy',
                ]);

            // FR-042 Rekomendasi Minimum Keamanan Aplikasi
            Route::get('rekomendasi-keamanan/lookup', [\App\Http\Controllers\Smki\SmkiFr042RekomendasiController::class, 'lookup'])
                ->name('smki.rekomendasi-keamanan.lookup');
            Route::get('rekomendasi-keamanan/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiFr042RekomendasiController::class, 'exportDocx'])
                ->name('smki.rekomendasi-keamanan.export-docx');
            Route::apiResource('rekomendasi-keamanan', \App\Http\Controllers\Smki\SmkiFr042RekomendasiController::class)
                ->names([
                    'index'   => 'smki.rekomendasi-keamanan.index',
                    'store'   => 'smki.rekomendasi-keamanan.store',
                    'show'    => 'smki.rekomendasi-keamanan.show',
                    'update'  => 'smki.rekomendasi-keamanan.update',
                    'destroy' => 'smki.rekomendasi-keamanan.destroy',
                ]);

                // Formulir Aset Informasi (FR-028)
            Route::get('aset-informasi/{id}/export-excel', [\App\Http\Controllers\Smki\SmkiAsetInformasiController::class, 'exportExcel'])
                ->name('smki.aset-informasi.export-excel');
            Route::apiResource('aset-informasi', \App\Http\Controllers\Smki\SmkiAsetInformasiController::class)
                ->names([
                    'index'   => 'smki.aset-informasi.index',
                    'store'   => 'smki.aset-informasi.store',
                    'show'    => 'smki.aset-informasi.show',
                    'update'  => 'smki.aset-informasi.update',
                    'destroy' => 'smki.aset-informasi.destroy',
                ]);

            // Formulir Rencana Audit (F05-SMKI)
            Route::get('rencana-audit/lookup', [\App\Http\Controllers\Smki\SmkiRencanaAuditController::class, 'lookup'])
                ->name('smki.rencana-audit.lookup');
            Route::apiResource('rencana-audit', \App\Http\Controllers\Smki\SmkiRencanaAuditController::class)
                ->names([
                    'index'   => 'smki.rencana-audit.index',
                    'store'   => 'smki.rencana-audit.store',
                    'show'    => 'smki.rencana-audit.show',
                    'update'  => 'smki.rencana-audit.update',
                    'destroy' => 'smki.rencana-audit.destroy',
                ]);

            // Formulir Tahunan Audit Internal (FR-008)
            Route::get('laporan-audit-tahunan/lookup', [\App\Http\Controllers\Smki\SmkiLaporanAuditTahunanController::class, 'lookup'])->name('smki.laporan-audit-tahunan.lookup');
            Route::post('laporan-audit-tahunan/store-all', [\App\Http\Controllers\Smki\SmkiLaporanAuditTahunanController::class, 'storeAll'])->name('smki.laporan-audit-tahunan.store-all');
            Route::get('laporan-audit-tahunan/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiLaporanAuditTahunanController::class, 'exportDocx'])->name('smki.laporan-audit-tahunan.export-docx');
            Route::get('laporan-audit-tahunan', [\App\Http\Controllers\Smki\SmkiLaporanAuditTahunanController::class, 'index'])->name('smki.laporan-audit-tahunan.index');
            Route::get('laporan-audit-tahunan/{id}', [\App\Http\Controllers\Smki\SmkiLaporanAuditTahunanController::class, 'show'])->name('smki.laporan-audit-tahunan.show');
            Route::delete('laporan-audit-tahunan/{id}', [\App\Http\Controllers\Smki\SmkiLaporanAuditTahunanController::class, 'destroy'])->name('smki.laporan-audit-tahunan.destroy');

            // Laporan Audit Internal SMKI (FR-006)
            Route::get('laporan-audit/lookup', [\App\Http\Controllers\Smki\SmkiLaporanAuditController::class, 'lookup'])
                ->name('smki.laporan-audit.lookup');
            Route::get('laporan-audit/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiLaporanAuditController::class, 'exportDocx'])
                ->name('smki.laporan-audit.export-docx');
            Route::apiResource('laporan-audit', \App\Http\Controllers\Smki\SmkiLaporanAuditController::class)
                ->names([
                    'index'   => 'smki.laporan-audit.index',
                    'store'   => 'smki.laporan-audit.store',
                    'show'    => 'smki.laporan-audit.show',
                    'update'  => 'smki.laporan-audit.update',
                    'destroy' => 'smki.laporan-audit.destroy',
                ]);

            // Formulir Hak Akses Fisik (FR-019)
            Route::get('hak-akses-fisik/lookup', [\App\Http\Controllers\Smki\SmkiHakAksesFisikController::class, 'lookup'])
                ->name('smki.hak-akses-fisik.lookup');
            Route::get('hak-akses-fisik/export-docx', [\App\Http\Controllers\Smki\SmkiHakAksesFisikController::class, 'exportDocx'])
                ->name('smki.hak-akses-fisik.export-docx');
            Route::apiResource('hak-akses-fisik', \App\Http\Controllers\Smki\SmkiHakAksesFisikController::class)
                ->names([
                    'index'   => 'smki.hak-akses-fisik.index',
                    'store'   => 'smki.hak-akses-fisik.store',
                    'show'    => 'smki.hak-akses-fisik.show',
                    'update'  => 'smki.hak-akses-fisik.update',
                    'destroy' => 'smki.hak-akses-fisik.destroy',
                ]);

            // Risk Register (FR-002)
            Route::get('risk-register/lookup', [\App\Http\Controllers\Smki\SmkiFr002RiskRegisterController::class, 'lookup'])
                ->name('smki.risk-register.lookup');
            Route::get('risk-register/export-excel', [\App\Http\Controllers\Smki\SmkiFr002RiskRegisterController::class, 'exportExcel'])
                ->name('smki.risk-register.export-excel');
            Route::get('risk-register/export-pdf', [\App\Http\Controllers\Smki\SmkiFr002RiskRegisterController::class, 'exportPdf'])
                ->name('smki.risk-register.export-pdf');
            Route::post('risk-register/update-header', [\App\Http\Controllers\Smki\SmkiFr002RiskRegisterController::class, 'updateHeader'])
                ->name('smki.risk-register.update-header');
            Route::apiResource('risk-register', \App\Http\Controllers\Smki\SmkiFr002RiskRegisterController::class)
                ->names([
                    'index'   => 'smki.risk-register.index',
                    'store'   => 'smki.risk-register.store',
                    'show'    => 'smki.risk-register.show',
                    'update'  => 'smki.risk-register.update',
                    'destroy' => 'smki.risk-register.destroy',
                ]);

            // Formulir Hak Akses TI (FR-018)
            Route::get('hak-akses-ti/lookup', [\App\Http\Controllers\Smki\HakAksesTiController::class, 'lookup'])
                ->name('smki.hak-akses-ti.lookup');
            Route::get('hak-akses-ti/export-docx', [\App\Http\Controllers\Smki\HakAksesTiController::class, 'exportDocx'])
                ->name('smki.hak-akses-ti.export-docx');
            Route::apiResource('hak-akses-ti', \App\Http\Controllers\Smki\HakAksesTiController::class)
                ->names([
                    'index'   => 'smki.hak-akses-ti.index',
                    'store'   => 'smki.hak-akses-ti.store',
                    'show'    => 'smki.hak-akses-ti.show',
                    'update'  => 'smki.hak-akses-ti.update',
                    'destroy' => 'smki.hak-akses-ti.destroy',
                ]);

                // Formulir Notulen Management Review SMKI (FR-011)
            Route::get('notulen/lookup', [\App\Http\Controllers\Smki\SmkiNotulenController::class, 'lookup'])
                ->name('smki.notulen.lookup');
            Route::get('notulen/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiNotulenController::class, 'exportDocx'])
                ->name('smki.notulen.export-docx');
            Route::apiResource('notulen', \App\Http\Controllers\Smki\SmkiNotulenController::class)
                ->names([
                    'index'   => 'smki.notulen.index',
                    'store'   => 'smki.notulen.store',
                    'show'    => 'smki.notulen.show',
                    'update'  => 'smki.notulen.update',
                    'destroy' => 'smki.notulen.destroy',
                ]);

            // Laporan Kerusakan Data Center (Sub-Modul SMKI)
            Route::get('laporan-kerusakan/lookup', [\App\Http\Controllers\Smki\SmkiLaporanKerusakanController::class, 'lookup'])
                ->name('smki.laporan-kerusakan.lookup');
            Route::get('laporan-kerusakan/export-docx', [\App\Http\Controllers\Smki\SmkiLaporanKerusakanController::class, 'exportBatchDocx'])
                ->name('smki.laporan-kerusakan.export-batch-docx');
            Route::get('laporan-kerusakan/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiLaporanKerusakanController::class, 'exportDocx'])
                ->name('smki.laporan-kerusakan.export-docx');
            Route::patch('laporan-kerusakan/{id}/assign', [\App\Http\Controllers\Smki\SmkiLaporanKerusakanController::class, 'assign'])
                ->name('smki.laporan-kerusakan.assign');
            Route::patch('laporan-kerusakan/{id}/validate', [\App\Http\Controllers\Smki\SmkiLaporanKerusakanController::class, 'validateReport'])
                ->name('smki.laporan-kerusakan.validate');
            Route::apiResource('laporan-kerusakan', \App\Http\Controllers\Smki\SmkiLaporanKerusakanController::class)
                ->names([
                    'index'   => 'smki.laporan-kerusakan.index',
                    'store'   => 'smki.laporan-kerusakan.store',
                    'show'    => 'smki.laporan-kerusakan.show',
                    'update'  => 'smki.laporan-kerusakan.update',
                    'destroy' => 'smki.laporan-kerusakan.destroy',
                ]);

            // ==========================================
            // PELAPORAN INSIDEN KEAMANAN INFORMASI (FR-016)
            // ==========================================
            Route::get('pelaporan-insiden/lookup', [\App\Http\Controllers\Smki\SmkiInsidenReportController::class, 'lookup'])
                ->name('smki.pelaporan-insiden.lookup');
            Route::get('pelaporan-insiden/export-docx', [\App\Http\Controllers\Smki\SmkiInsidenReportController::class, 'exportDocx'])
                ->name('smki.pelaporan-insiden.export-docx-all');
            Route::get('pelaporan-insiden/{id}/export-docx', [\App\Http\Controllers\Smki\SmkiInsidenReportController::class, 'exportDocx'])
                ->name('smki.pelaporan-insiden.export-docx-single');
            Route::get('pelaporan-insiden/{id}/unduh', [\App\Http\Controllers\Smki\SmkiInsidenReportController::class, 'downloadBukti'])
                ->name('smki.pelaporan-insiden.download');
            Route::apiResource('pelaporan-insiden', \App\Http\Controllers\Smki\SmkiInsidenReportController::class)
                ->names([
                    'index'   => 'smki.pelaporan-insiden.index',
                    'store'   => 'smki.pelaporan-insiden.store',
                    'show'    => 'smki.pelaporan-insiden.show',
                    'update'  => 'smki.pelaporan-insiden.update',
                    'destroy' => 'smki.pelaporan-insiden.destroy',
                ]);

            // ==========================================
            // ASET SISTEM INFORMASI (FR-036)
            // ==========================================
            Route::get('aset-sistem-informasi', [AsetSistemInformasiController::class, 'index'])
                ->name('smki.aset-sistem-informasi.index');
            Route::post('aset-sistem-informasi', [AsetSistemInformasiController::class, 'store'])
                ->name('smki.aset-sistem-informasi.store');
            Route::get('aset-sistem-informasi/{id}', [AsetSistemInformasiController::class, 'show'])
                ->name('smki.aset-sistem-informasi.show');
            Route::put('aset-sistem-informasi/{id}', [AsetSistemInformasiController::class, 'update'])
                ->name('smki.aset-sistem-informasi.update');
            Route::delete('aset-sistem-informasi/{id}', [AsetSistemInformasiController::class, 'destroy'])
                ->name('smki.aset-sistem-informasi.destroy');
            // ==========================================

            // Berita Acara Screening Karyawan Outsourcing (FR-012/KOM.03.05/SANDIKAMI)
            Route::get('screening-karyawan/lookup', [\App\Http\Controllers\Smki\SmkiScreeningKaryawanController::class, 'lookup'])
                ->name('smki.screening-karyawan.lookup');
            Route::get('screening-karyawan/{id}/print', [\App\Http\Controllers\Smki\SmkiScreeningKaryawanController::class, 'printHtml'])
                ->name('smki.screening-karyawan.print');
            Route::apiResource('screening-karyawan', \App\Http\Controllers\Smki\SmkiScreeningKaryawanController::class)
                ->names([
                    'index'   => 'smki.screening-karyawan.index',
                    'store'   => 'smki.screening-karyawan.store',
                    'show'    => 'smki.screening-karyawan.show',
                    'update'  => 'smki.screening-karyawan.update',
                    'destroy' => 'smki.screening-karyawan.destroy',
                ]);

            // Matriks Kompetensi SMKI (FR-031)
            Route::get('matrix-competency/lookup', [\App\Http\Controllers\Smki\SmkiMatrixCompetencyController::class, 'lookup'])
                ->name('smki.matrix-competency.lookup');
            Route::apiResource('matrix-competency', \App\Http\Controllers\Smki\SmkiMatrixCompetencyController::class)
                ->parameters(['matrix-competency' => 'id'])
                ->names([
                    'index'   => 'smki.matrix-competency.index',
                    'store'   => 'smki.matrix-competency.store',
                    'show'    => 'smki.matrix-competency.show',
                    'update'  => 'smki.matrix-competency.update',
                    'destroy' => 'smki.matrix-competency.destroy',
                ]);

            // Pemantauan Manajemen Konfigurasi (FR-048)
            Route::prefix('pemantauan-konfigurasi')->group(function () {
                Route::get('summary', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'summary'])->name('smki.pemantauan-konfigurasi.summary');
                Route::get('/', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'index'])->name('smki.pemantauan-konfigurasi.index');
                Route::post('/', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'store'])->name('smki.pemantauan-konfigurasi.store');
                Route::get('/{id}', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'show'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.show');
                Route::put('/{id}/identifikasi', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'updateIdentifikasi'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.identifikasi');
                Route::put('/{id}/konfigurasi', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'saveKonfigurasi'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.konfigurasi');
                Route::post('/{id}/periksa', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'periksaKesesuaian'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.periksa');
                Route::post('/{id}/ajukan', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'ajukan'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.ajukan');
                Route::post('/{id}/selesaikan', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'selesaikan'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.selesaikan');
                Route::post('/{id}/kembalikan', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'kembalikan'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.kembalikan');
                Route::delete('/{id}', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'destroy'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.destroy');

                // Lookup (terbuka untuk user SMKI)
                Route::get('lookup/jenis', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'lookupJenis'])->name('smki.pemantauan-konfigurasi.lookup.jenis');
                Route::get('lookup/objek', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'lookupObjek'])->name('smki.pemantauan-konfigurasi.lookup.objek');
                Route::get('lookup/admins', [\App\Http\Controllers\Smki\SmkiPemantauanKonfigurasiController::class, 'lookupAdmins'])->name('smki.pemantauan-konfigurasi.lookup.admins');

                // Data Master (khusus admin)
                Route::middleware('role:admin')->prefix('master')->group(function () {
                    Route::get('jenis', [\App\Http\Controllers\Smki\SmkiMasterKonfigurasiController::class, 'jenisIndex'])->name('smki.pemantauan-konfigurasi.master.jenis.index');
                    Route::post('jenis', [\App\Http\Controllers\Smki\SmkiMasterKonfigurasiController::class, 'jenisStore'])->name('smki.pemantauan-konfigurasi.master.jenis.store');
                    Route::put('jenis/{id}', [\App\Http\Controllers\Smki\SmkiMasterKonfigurasiController::class, 'jenisUpdate'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.master.jenis.update');

                    Route::get('objek', [\App\Http\Controllers\Smki\SmkiMasterKonfigurasiController::class, 'objekIndex'])->name('smki.pemantauan-konfigurasi.master.objek.index');
                    Route::post('objek', [\App\Http\Controllers\Smki\SmkiMasterKonfigurasiController::class, 'objekStore'])->name('smki.pemantauan-konfigurasi.master.objek.store');
                    Route::put('objek/{id}', [\App\Http\Controllers\Smki\SmkiMasterKonfigurasiController::class, 'objekUpdate'])->whereNumber('id')->name('smki.pemantauan-konfigurasi.master.objek.update');

                    Route::get('nilai-standar', [\App\Http\Controllers\Smki\SmkiMasterKonfigurasiController::class, 'nilaiStandarIndex'])->name('smki.pemantauan-konfigurasi.master.nilai-standar.index');
                    Route::put('nilai-standar/{objekId}', [\App\Http\Controllers\Smki\SmkiMasterKonfigurasiController::class, 'nilaiStandarUpdate'])->whereNumber('objekId')->name('smki.pemantauan-konfigurasi.master.nilai-standar.update');
                });
            });
        });

    // =================================================                ]);

    // LAYANAN: INVENTARISASI DAFTAR ASET TI (BIDANG APTIKA)
    // Route standalone (tanpa prefix smki) - memiliki nama default apiResource
    // =================================================                ]);

    Route::get('daftar-aset-ti/lookup', [\App\Http\Controllers\DaftarAsetTiController::class, 'lookup'])
        ->name('daftar-aset-ti.lookup');
    Route::get('daftar-aset-ti/export-excel', [\App\Http\Controllers\DaftarAsetTiController::class, 'exportExcel'])
        ->name('daftar-aset-ti.export-excel');
    Route::apiResource('daftar-aset-ti', \App\Http\Controllers\DaftarAsetTiController::class);
});
