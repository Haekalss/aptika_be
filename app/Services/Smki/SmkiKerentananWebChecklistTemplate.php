<?php

namespace App\Services\Smki;

/**
 * Daftar item standar Checklist Penilaian Kerentanan Aplikasi Web (9 kategori, 40 aktivitas).
 * Merupakan versi terstruktur & terkalibrasi dari template checklist kerentanan aplikasi web.
 */
class SmkiKerentananWebChecklistTemplate
{
    /**
     * Definisi kategori dan aktivitas secara terstruktur agar tidak duplikatif.
     */
    private const GROUPS = [
        [
            'no' => 1,
            'jenis' => 'SQL Injection',
            'sub' => null,
            'aktivitas' => [
                'Membuat seluruh pernyataan SQL menggunakan placeholder (parameterized query / prepared statement).',
                'Saat menyusun pernyataan SQL melalui concatenation, gunakan fungsi escaping khusus yang disediakan oleh mesin basis data untuk memastikan literal pernyataan SQL valid.',
                'Tidak menyisipkan pernyataan SQL secara langsung melalui parameter yang dikirim ke aplikasi web.',
                'Membatasi informasi teknis basis data yang ditampilkan dalam pesan kesalahan pada peramban web.',
                'Memberikan hak akses minimum (least privilege) untuk akun basis data aplikasi.',
            ],
        ],
        [
            'no' => 2,
            'jenis' => 'Injeksi Perintah Sistem Operasi (OS Command Injection)',
            'sub' => null,
            'aktivitas' => [
                'Menghindari penggunaan fungsi yang dapat memanggil perintah shell sistem operasi.',
                'Apabila fungsi pemanggil perintah shell digunakan, validasi seluruh variabel pembentuk parameter dan pastikan hanya perintah yang diizinkan (whitelist) yang dieksekusi.',
            ],
        ],
        [
            'no' => 3,
            'jenis' => 'Directory / Path Traversal',
            'sub' => null,
            'aktivitas' => [
                'Tidak menggunakan parameter eksternal secara langsung untuk menentukan nama berkas yang disimpan di server web.',
                'Menggunakan direktori tetap dalam menangani nama berkas serta menyingkirkan segmen nama direktori (../) dari input nama berkas.',
                'Mengelola izin akses berkas (file permissions) pada server dengan benar.',
                'Memeriksa dan memvalidasi nama serta ekstensi berkas.',
            ],
        ],
        [
            'no' => 4,
            'jenis' => 'Manajemen Sesi yang Tidak Benar',
            'sub' => null,
            'aktivitas' => [
                'Membuat ID sesi (session ID) yang sulit ditebak.',
                'Tidak menggunakan parameter URL untuk menyimpan atau mengirimkan ID sesi.',
                'Mengatur atribut Secure pada cookie sesi ketika aplikasi berjalan melalui HTTPS.',
                'Memulai sesi baru (session regeneration) setelah proses login berhasil.',
                'Menerbitkan token rahasia setelah login dan memvalidasi autentikasi pengguna pada setiap permintaan halaman.',
                'Menggunakan ID sesi acak dengan entropi kriptografis yang memadai.',
                'Menetapkan tanggal/waktu kedaluwarsa cookie secara ketat saat menyimpan ID sesi di dalam cookie.',
            ],
        ],
        [
            'no' => 5,
            'jenis' => 'Cross-Site Scripting (XSS)',
            'sub' => 'Tindakan agar Aplikasi Web tidak mengizinkan input teks HTML',
            'aktivitas' => [
                'Melakukan output escaping/encoding untuk seluruh data yang ditampilkan ke halaman web.',
                'Saat menampilkan URL dalam HTML, hanya mengizinkan skema tertentu seperti "http://" dan "https://".',
                'Tidak membangkitkan konten tag <script>...</script> secara dinamis.',
                'Tidak mengizinkan pemuatan stylesheet (CSS) dari situs web yang tidak tepercaya.',
                'Memeriksa dan memvalidasi nilai input.',
            ],
        ],
        [
            'no' => 5,
            'jenis' => 'Cross-Site Scripting (XSS)',
            'sub' => 'Tindakan untuk Aplikasi Web yang mengizinkan input teks HTML',
            'aktivitas' => [
                'Melakukan parsing struktur DOM HTML (HTML Sanitizer) dan hanya mengekstrak elemen aman yang tidak mengandung skrip.',
                'Menghapus seluruh skrip dan event handler berbahaya dalam input teks HTML.',
            ],
        ],
        [
            'no' => 5,
            'jenis' => 'Cross-Site Scripting (XSS)',
            'sub' => 'Tindakan umum untuk semua aplikasi web',
            'aktivitas' => [
                'Mengatur parameter rangkaian karakter (charset, mis. UTF-8) pada header HTTP Content-Type.',
                'Mengatur atribut HttpOnly pada cookie dan menonaktifkan metode HTTP TRACE untuk mencegah pengungkapan informasi cookie.',
            ],
        ],
        [
            'no' => 6,
            'jenis' => 'CSRF (Cross-Site Request Forgery)',
            'sub' => null,
            'aktivitas' => [
                'Menjalankan akses operasi sensitif melalui metode POST dengan menyisipkan token rahasia (CSRF Token) pada hidden input halaman sebelumnya dan memvalidasi kesesuaiannya sebelum eksekusi.',
                'Meminta verifikasi ulang kata sandi (re-authentication) sebelum menjalankan operasi penting dan melanjutkan hanya bila kata sandi benar.',
                'Memeriksa header HTTP Referer/Origin apakah berasal dari URL yang diharapkan dan melanjutkan hanya ketika valid.',
                'Memberi tahu alamat email yang ditentukan sebelumnya secara otomatis ketika operasi penting telah dilakukan.',
            ],
        ],
        [
            'no' => 7,
            'jenis' => 'HTTP Header Injection',
            'sub' => null,
            'aktivitas' => [
                'Tidak mencetak header HTTP secara langsung, melainkan melalui API HTTP Header yang disediakan lingkungan eksekusi atau bahasa pemrograman.',
                'Jika API HTTP Header tidak menyediakan netralisasi karakter ganti baris secara otomatis, terapkan sanitasi secara manual.',
                'Menghapus seluruh karakter ganti baris (CR/LF / line feed) yang muncul pada input teks eksternal.',
            ],
        ],
        [
            'no' => 8,
            'jenis' => 'Mail Header Injection',
            'sub' => null,
            'aktivitas' => [
                'Menggunakan nilai tetap untuk elemen header email dan menempatkan seluruh masukan eksternal ke bagian isi (body) email.',
                'Jika nilai tetap tidak dapat digunakan untuk header, gunakan API pengiriman email resmi yang ditawarkan bahasa atau kerangka eksekusi aplikasi web.',
                'Tidak mencantumkan alamat email tujuan secara langsung di dalam form HTML.',
                'Menghapus seluruh karakter ganti baris (CR/LF / line feed) yang muncul pada input teks eksternal.',
            ],
        ],
        [
            'no' => 9,
            'jenis' => 'Kontrol Akses (Autentikasi & Otorisasi)',
            'sub' => null,
            'aktivitas' => [
                'Ketika aplikasi web memerlukan kontrol akses, terapkan mekanisme autentikasi yang mengharuskan pengguna memasukkan kredensial rahasia seperti kata sandi.',
                'Terapkan otorisasi di samping autentikasi untuk memastikan pengguna yang telah login tidak dapat menyamar menjadi pengguna lain dan mengakses data yang bukan haknya.',
            ],
        ],
    ];

    public static function getDefaultItems(): array
    {
        $items = [];
        $urutan = 1;

        foreach (self::GROUPS as $group) {
            foreach ($group['aktivitas'] as $aktivitas) {
                $items[] = [
                    'no_kategori'      => $group['no'],
                    'jenis_kerentanan' => $group['jenis'],
                    'sub_kategori'     => $group['sub'],
                    'urutan'           => $urutan++,
                    'status_checkbox'  => 'Not Done',
                    'aktivitas'        => $aktivitas,
                    'keterangan'       => '',
                ];
            }
        }

        return $items;
    }
}
