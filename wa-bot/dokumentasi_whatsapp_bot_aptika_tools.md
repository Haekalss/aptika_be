# 🤖 WhatsApp Bot — APTIKA Tools

Bot WhatsApp resmi untuk mendukung operasional **Bidang APTIKA Diskominfo Provinsi Jawa Barat**. Dibangun menggunakan **Node.js**, **Baileys** (WhatsApp Web API), **MySQL / TiDB Cloud**, dan **Google Gemini AI** untuk menjawab pertanyaan data secara *real-time* serta mencatat agenda harian secara otomatis.

---

## ✨ Fitur Utama

* **Integrasi Database Real-Time:** Mengambil data langsung dari database produksi (TiDB Cloud / MySQL) untuk informasi **Mahasiswa Magang** (aktif maupun per bulan), **Data Pegawai**, **Daftar Tugas**, dan **Aset TI**.
* **Manajemen Agenda Otomatis:** Mencatat agenda baru lewat perintah `/tambahagenda` (mendukung format pemisah `|`, format multi-baris, maupun kalimat bebas via Smart AI) dan menampilkannya dalam format resmi **Agenda Bidang Aptika**.
* **Smart Chat AI (Gemini):** Menjawab pertanyaan bebas di chat personal dan Web Dashboard dengan pilihan gaya bahasa **Ramah** atau **Formal**.
* **Automation Manual:** Membalas kata kunci statis (seperti `jam kerja`, `alamat kantor`, dll.) yang dapat dikelola melalui Web Dashboard.
* **Anti-Spam di Grup:** Di dalam grup WhatsApp, bot hanya merespons perintah dan kata kunci resmi agar tidak mengganggu percakapan grup.

---

## 📋 Prasyarat

* **Node.js** v18 atau lebih baru
* **NPM** (bawaan Node.js)
* Akses kredensial database **MySQL / TiDB Cloud**
* **Gemini API Key** *(opsional, untuk fitur Smart Chat AI & ekstraksi agenda kalimat bebas)*
* Koneksi internet yang **tidak memblokir WebSocket WhatsApp**

---

## ⚙️ Instalasi & Konfigurasi

### 1. Masuk ke Folder Bot & Install Dependensi
```bash
cd wa-bot
npm install
```

### 2. Buat File `.env`
Buat file `.env` di dalam folder `wa-bot/` dan isi sesuai kredensial database aktif (misalnya TiDB Cloud dari tab *Variables* Railway):

```env
DB_CONNECTION=mysql
DB_HOST=gateway01.ap-southeast-1.prod.aws.tidbcloud.com
DB_PORT=4000
DB_DATABASE=railway
DB_USERNAME=kodeprefix.root
DB_PASSWORD="password_database_kamu"

# Opsional: untuk mengaktifkan Smart Chat AI (Gemini)
GEMINI_API_KEY=isi_api_key_gemini_kamu
```

> **Catatan Keamanan:** Pastikan `.env` sudah terdaftar di dalam `.gitignore` agar kredensial database dan API Key tidak ikut ter-push ke GitHub.

### 3. Jalankan Bot
```bash
node index.js
```
Saat pertama kali dijalankan, pindai **QR Code** yang muncul di terminal (atau melalui Web Dashboard) menggunakan WhatsApp di HP yang akan dijadikan nomor bot.

---

## 💬 Daftar Perintah & Kata Kunci

### 1. Cek Data APTIKA (Berlaku di Grup & Personal)
| Perintah / Kata Kunci | Fungsi |
| :--- | :--- |
| `menu`, `halo`, `hai`, `ping` | Menampilkan daftar perintah cepat & status Smart Chat AI |
| `info magang` | Menampilkan total & seluruh daftar mahasiswa magang aktif |
| `magang [bulan]` | Menampilkan daftar mahasiswa magang pada bulan tertentu *(contoh: `magang agustus`, `magang desember`)* |
| `info pegawai` | Menampilkan total pegawai & 10 data teratas |
| `info tugas` | Menampilkan 5 tugas terbaru beserta statusnya |
| `daftar aset` | Menampilkan total Aset TI & 10 aset teratas |

### 2. Agenda Bidang Aptika (Berlaku di Grup & Personal)
| Perintah / Kata Kunci | Fungsi |
| :--- | :--- |
| `agenda hari ini` / `/agenda` / `rekap agenda` | Menampilkan rekap format resmi **Agenda Bidang Aptika** |
| `/tambahagenda [detail]` | Menambahkan agenda baru ke jadwal posting otomatis |

**Contoh penggunaan `/tambahagenda`:**
* **Pakai pemisah `|` (disarankan):**
  ```text
  /tambahagenda 10.00 - Selesai | Desk Aplikasi Dinas Sosial | RR Bidang Aptika | Tim Layanan
  ```
* **Kalimat bebas (otomatis dirapikan Smart AI):**
  ```text
  /tambahagenda Jam 13.00 - Selesai Optimalisasi Aplikasi Dishut di Kantor Dishut peserta Kabid, Mdeni, Dwi
  ```

### 3. Fitur Khusus Chat Personal & Admin
| Perintah / Kata Kunci | Fungsi |
| :--- | :--- |
| `jam kerja`, `alamat kantor` | Balasan otomatis dari aturan *Automation Manual* *(khusus Personal & Web Chat)* |
| *Pertanyaan bebas apa saja* | Dijawab otomatis oleh **Smart Chat AI** *(khusus Personal & Web Chat)* |
| `!idgrup` / `!idgroup` | Menampilkan ID Grup/Chat (JID) untuk keperluan konfigurasi admin |

---

## 🛠️ Troubleshooting

### 1. Error `405 Connection Failure` / Bot Terus `Disconnected`
* **Penyebab:** Jaringan Wi-Fi kantor memblokir koneksi WebSocket ke server WhatsApp (*firewall*).
* **Solusi:** Gunakan jaringan luar / hotspot HP untuk pengujian lokal, atau *deploy* bot ke VPS/server cloud agar bisa berjalan stabil 24 jam.

### 2. Error `ECONNREFUSED 127.0.0.1:3306`
* **Penyebab:** Konfigurasi masih mengarah ke MySQL lokal dan service MySQL (XAMPP/Laragon) belum menyala.
* **Solusi:** Pastikan file `wa-bot/.env` sudah diisi kredensial database *cloud* (TiDB Cloud/Railway), atau nyalakan MySQL lokal jika memang sedang menguji secara lokal.

### 3. Error `Access denied` / `ENOTFOUND` saat Koneksi ke TiDB Cloud
* **Penyebab:** Ada spasi terselip di `.env`, username tidak memakai *prefix* TiDB (contoh: `cyN2wcMBVyHnEVX.root`), atau password mengandung karakter khusus tanpa tanda kutip.
* **Solusi:** Hapus spasi di akhir baris `.env`, bungkus `DB_PASSWORD` dengan tanda kutip ganda `"..."`, dan pastikan `ssl` aktif di `db.js`.

### 4. Perubahan Kode di `waHandler.js` Tidak Berefek
* **Penyebab:** File belum tersimpan atau proses `node index.js` belum di-restart.
* **Solusi:** Tekan `Ctrl + S` pada file yang diedit, hentikan bot di terminal dengan `Ctrl + C`, lalu jalankan ulang `node index.js`.

---

*Bidang APTIKA — Diskominfo Provinsi Jawa Barat*  
*#Aptika, Maju Kolaborasi Hebat 💪*