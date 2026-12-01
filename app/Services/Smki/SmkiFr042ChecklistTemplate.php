<?php

namespace App\Services\Smki;

/**
 * Daftar 74 item standar FR-042 Rekomendasi Minimum Keamanan (Kategori A s/d M).
 */
class SmkiFr042ChecklistTemplate
{
    private const GROUPS = [
        ['A', 'Penyimpanan Data dan Persyaratan Privasi', [
            'Menyimpan seluruh data dan informasi yang dikecualikan hanya dalam fasilitas penyimpanan kredensial sistem',
            'Membatasi pertukaran data dan informasi yang dikecualikan dengan third party',
            'Menonaktifkan cache keyboard pada saat memasukkan data dan informasi yang dikecualikan',
            'Melindungi informasi yang dikecualikan saat terjadi inter process communication',
            'Melindungi data dan informasi yang dikecualikan yang dimasukkan melalui antarmuka pengguna',
        ]],
        ['B', 'Kriptografi', [
            'Menghindari penggunaan kriptografi simetrik dengan hardcoded key',
            'Mengimplementasikan metode kriptografi yang sudah teruji sesuai kebutuhan',
            'Menghindari penggunaan protokol kriptografi atau algoritme kriptografi yang obsolet',
            'Menghindari penggunaan kunci kriptografi yang sama',
            'Menggunakan pembangkit kunci acak yang memenuhi kriteria keacakan kunci',
        ]],
        ['C', 'Autentikasi dan Manajemen Sesi', [
            'Menerapkan autentikasi pada remote endpoint terhadap aplikasi yang menyediakan akses pengguna untuk layanan jarak jauh',
            'Menggunakan session identifier yang acak tanpa perlu mengirimkan kredensial pengguna apabila menggunakan stateful manajemen sesi',
            'Memastikan server menyediakan token yang telah ditandatangani menggunakan algoritme yang aman apabila menggunakan autentikasi stateless berbasis token',
            'Memastikan remote endpoint memutus sesi yang ada saat pengguna log out',
            'Menerapkan pengaturan sandi pada remote endpoint',
            'Membatasi jumlah percobaan log in pada remote endpoint',
            'Menentukan masa berlaku sesi dan masa kedaluwarsa token pada remote endpoint',
            'Melakukan otorisasi pada remote endpoint',
        ]],
        ['D', 'Komunikasi Jaringan', [
            'Menerapkan secure socket layer atau transport layer security yang tidak obsolet secara konsisten',
            'Memverifikasi sertifikat remote endpoint',
        ]],
        ['E', 'Interaksi Platform', [
            'Memastikan aplikasi hanya meminta akses terhadap sumber daya yang diperlukan',
            'Melakukan validasi terhadap seluruh input dari sumber eksternal dan pengguna',
            'Menghindari pengiriman fungsionalitas sensitif melalui skema custom uniform resource locator dan fasilitas inter process communication',
            'Menghindari penggunaan JavaScript dalam WebView',
            'Menggunakan protokol hypertext transfer protocol secure pada WebView',
            'Mengimplementasikan penggunaan serialisasi API yang aman',
        ]],
        ['F', 'Kualitas Kode dan Pengaturan Build', [
            'Menandatangani aplikasi dengan sertifikat yang valid',
            'Memastikan aplikasi dalam mode rilis',
            'Menghapus simbol debugging dari native binary',
            'Menghapus kode debugging dan kode bantuan pengembang',
            'Mengidentifikasi kelemahan seluruh komponen third party',
            'Menentukan mekanisme penanganan eror',
            'Mengelola memori secara aman',
            'Mengaktifkan fitur keamanan yang tersedia',
        ]],
        ['G', 'Ketahanan', [
            'Mencegah aplikasi berjalan pada perangkat yang telah dilakukan modifikasi yang tidak sah',
            'Mendeteksi dan merespons debugger',
            'Mencegah executable file melakukan perubahan pada sumber daya perangkat',
            'Mendeteksi dan merespons keberadaan perangkat reverse engineering',
            'Mencegah aplikasi berjalan dalam emulator',
            'Mendeteksi perubahan kode dan data di ruang memori',
            'Menerapkan fungsi device binding dengan menggunakan property unik pada perangkat',
            'Melindungi seluruh file dan library pada aplikasi',
            'Menerapkan metode obfuscation',
        ]],
        ['H', 'Keamanan Komunikasi', [
            'Menggunakan komunikasi terenkripsi',
            'Mengatur koneksi masuk dan keluar yang aman dan terenkripsi dari sisi pengguna',
            'Mengatur jenis algoritma yang digunakan dan alat pengujiannya',
            'Mengatur aktivasi dan konfigurasi sertifikat elektronik yang diterbitkan oleh penyelenggara sertifikasi elektronik',
        ]],
        ['I', 'Pengendalian Kode Berbahaya', [
            'Menggunakan analisis kode dalam kontrol kode berbahaya',
            'Memastikan kode sumber aplikasi dan pustaka tidak mengandung kode berbahaya dan fungsionalitas lain yang tidak diinginkan',
            'Mengatur izin terkait fitur atau sensor terkait privasi',
            'Mengatur pelindungan integritas',
            'Mengatur mekanisme fitur pembaruan',
        ]],
        ['J', 'Logika Bisnis', [
            'Memproses alur logika bisnis dalam urutan langkah dan waktu yang realistis',
            'Memastikan logika bisnis memiliki batasan dan validasi',
            'Memonitor aktivitas yang tidak biasa',
            'Membantu dalam kontrol antiotomatisasi',
            'Memberikan peringatan ketika terjadi serangan otomatis atau aktivitas yang tidak biasa',
        ]],
        ['K', 'File', [
            'Mengatur jumlah file untuk setiap pengguna dan kuota ukuran file yang diunggah',
            'Melakukan validasi file sesuai dengan tipe konten yang diharapkan',
            'Melakukan pelindungan terhadap metadata input dan metadata file',
            'Melakukan pemindaian file yang diperoleh dari sumber yang tidak dipercaya',
            'Melakukan konfigurasi server untuk mengunduh file sesuai ekstensi yang ditentukan',
        ]],
        ['L', 'Keamanan API dan Web Services', [
            'Melakukan konfigurasi layanan web',
            'Memverifikasi uniform resource identifier API tidak menampilkan informasi yang berpotensi sebagai celah keamanan',
            'Membuat keputusan otorisasi',
            'Menampilkan metode RESTful hypertext transfer protocol apabila input pengguna dinyatakan valid',
            'Menggunakan validasi skema dan verifikasi sebelum menerima input',
            'Menggunakan metode pelindungan layanan berbasis web',
            'Menerapkan kontrol antiotomatisasi',
        ]],
        ['M', 'Keamanan Konfigurasi', [
            'Mengonfigurasi server sesuai rekomendasi server aplikasi dan kerangka kerja aplikasi yang digunakan',
            'Mendokumentasi, menyalin konfigurasi, dan semua dependensi',
            'Menghapus fitur, dokumentasi, sampel, dan konfigurasi yang tidak diperlukan',
            'Memvalidasi integritas aset jika aset aplikasi diakses secara eksternal',
            'Menggunakan respons aplikasi dan konten yang aman',
        ]],
    ];

    public static function getDefaultItems(): array
    {
        $items = [];
        $urutan = 1;
        foreach (self::GROUPS as [$kode, $nama, $list]) {
            foreach ($list as $idx => $rekomendasi) {
                $items[] = [
                    'kode_kategori'       => $kode,
                    'nama_kategori'       => $nama,
                    'no_item'             => $idx + 1,
                    'urutan'              => $urutan++,
                    'rekomendasi'         => $rekomendasi,
                    'checklist_penerapan' => 'Not Done',
                    'evidence'            => '',
                ];
            }
        }
        return $items;
    }
}
