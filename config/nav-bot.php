<?php

/*
|--------------------------------------------------------------------------
| Konfigurasi Modul NavBot (Fase 4)
|--------------------------------------------------------------------------
| Satu-satunya tempat definisi modul yang boleh dibaca/di-ringkas/di-cari
| NavBot. Kunci array adalah label yang dipakai LLM (total_per_modul &
| hasil search) — jangan diubah tanpa menyesuaikan prompt/tool di FE.
|
| - table        : nama tabel sebenarnya (sesuai model/migrasi)
| - select       : kolom yang boleh dikembalikan (yang tidak ada di DB
|                  akan dilewati otomatis oleh controller)
| - search       : kolom yang dicari dengan LIKE
| - scope_via    : (opsional) scoping bidang lewat tabel relasi, untuk
|                  tabel tanpa kolom bidang_id (tugas -> boards)
|
| Scoping: user non-admin-Aptika hanya melihat data bidangnya sendiri
| (mengikuti trait BelongsToBidang); admin Aptika melihat semua.
*/

return [
    'modules' => [
        'aset_ti' => [
            'table' => 'daftar_aset_tis',
            'select' => ['id', 'kode', 'nama_aset', 'no_seri', 'pemanfaatan', 'lokasi'],
            'search' => ['kode', 'nama_aset', 'no_seri'],
        ],
        'perubahan_it_rfc' => [
            'table' => 'permohonan_tis',
            'select' => ['id', 'no_rfc', 'nama_aplikasi', 'perihal', 'status', 'tanggal_permohonan'],
            'search' => ['no_rfc', 'nama_aplikasi', 'perihal', 'instansi', 'pemohon'],
        ],
        'smki_daftar_rekaman' => [
            'table' => 'smki_daftar_rekamans',
            'select' => ['id', 'judul', 'created_at'],
            'search' => ['judul'],
        ],
        'smki_daftar_penyedia' => [
            'table' => 'smki_penyedia_barang_jasas',
            'select' => ['id', 'nama_perusahaan', 'no_kontrak', 'berita_acara'],
            'search' => ['nama_perusahaan', 'no_kontrak'],
        ],
        'smki_perangkat_pribadi' => [
            'table' => 'smki_byod_forms',
            'select' => ['id', 'nama', 'unit_kerja', 'jabatan'],
            'search' => ['nama', 'unit_kerja'],
        ],
        'smki_pelaporan_insiden' => [
            'table' => 'smki_insiden_reports',
            'select' => ['id', 'kategori_insiden', 'nama_sistem', 'jenis_sistem', 'status_laporan', 'tanggal_laporan'],
            'search' => ['kategori_insiden', 'nama_sistem', 'nama_pelapor'],
        ],
        'smki_aset_informasi' => [
            'table' => 'smki_formulir_aset_informasis',
            'select' => ['id', 'no_formulir', 'tanggal', 'klasifikasi_dokumen', 'bidang_nama'],
            'search' => ['no_formulir', 'bidang_nama', 'klasifikasi_dokumen'],
        ],
        'smki_risk_register' => [
            // Register risiko FR-002 adalah dokumen global Aptika: modelnya
            // memang tidak memakai BelongsToBidang dan tabelnya tidak punya
            // bidang_id. Tandai global secara eksplisit — modul tanpa
            // bidang_id/scope_via/global akan fail-closed di controller.
            'global' => true,
            'table' => 'smki_fr002_risikos',
            'select' => ['id', 'kode_kategori', 'nama_aset_proses', 'status_risiko_current', 'status_risiko_residual'],
            'search' => ['nama_aset_proses', 'kode_kategori'],
        ],
        'spd' => [
            'table' => 'spds',
            'select' => ['id', 'no_spd', 'nama', 'maksud', 'tempat_tujuan', 'status', 'tgl_mulai'],
            'search' => ['no_spd', 'nama', 'maksud', 'tempat_tujuan'],
        ],
        'magang' => [
            'table' => 'magangs',
            'select' => ['id', 'nama', 'nama_kampus', 'tgl_mulai_magang'],
            'search' => ['nama', 'nama_kampus'],
        ],
        'nota_dinas' => [
            'table' => 'nota_dinas',
            'select' => ['id', 'nomor_surat', 'perihal', 'tujuan', 'status', 'tanggal_surat'],
            'search' => ['nomor_surat', 'perihal', 'tujuan'],
        ],
        'hasil_pentest' => [
            'table' => 'hasil_pentests',
            'select' => ['id', 'nomor_surat', 'aplikasi', 'perihal', 'status', 'tanggal'],
            'search' => ['nomor_surat', 'aplikasi', 'perihal'],
        ],
        'kerentanan' => [
            'table' => 'kerentanans',
            'select' => ['id', 'nomor_surat', 'aplikasi', 'tingkat_kerentanan', 'status', 'tanggal'],
            'search' => ['nomor_surat', 'aplikasi', 'perihal'],
        ],
        'tugas_digital' => [
            'table' => 'tasks',
            'select' => ['tasks.id', 'tasks.title', 'tasks.priority', 'tasks.status', 'tasks.due_date'],
            'search' => ['title', 'description'],
            'scope_via' => [
                'table' => 'boards',
                'foreign_key' => 'board_id',
                'key' => 'id',
            ],
        ],
    ],
];
