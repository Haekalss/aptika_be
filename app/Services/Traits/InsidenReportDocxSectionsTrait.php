<?php

namespace App\Services\Traits;

use DOMXPath;

trait InsidenReportDocxSectionsTrait
{
    private function isCategoryParagraph(string $low): bool
    {
        foreach (['web defacement', 'hacking', 'malware detection', 'phishing', 'spoofing', 'brute force', 'denial of service', 'sniffing'] as $name) {
            if (mb_strpos($low, $name) !== false && mb_strpos($low, 'jenis insiden') === false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Isi gugus titik di paragraf sendiri, atau paragraf bertitik pertama
     * sesudahnya yang belum dikonsumsi.
     */
    private function fillSelfOrNext(DOMXPath $xpath, array $paras, int $i, array &$consumed, string $value): void
    {
        if ($value === '') {
            return;
        }
        if ($this->hasDots($paras[$i], $xpath) && ! isset($consumed[$i])) {
            $this->fillDots($xpath, $paras[$i], $value);
            $consumed[$i] = true;

            return;
        }
        $count = count($paras);
        for ($j = $i + 1; $j < $count && $j <= $i + 4; $j++) {
            if (isset($consumed[$j])) {
                continue;
            }
            if ($this->hasDots($paras[$j], $xpath)) {
                $this->fillDots($xpath, $paras[$j], $value);
                $consumed[$j] = true;

                return;
            }
        }
    }

    /**
     * Tulis "*Terlampir: ..." pada run Terlampir di paragraf sendiri
     * atau paragraf berikutnya.
     */
    private function fillTerlampirNext(DOMXPath $xpath, array $paras, int $i, string $value): void
    {
        if ($value === '') {
            return;
        }
        $count = count($paras);
        for ($j = $i; $j < $count && $j <= $i + 3; $j++) {
            foreach ($xpath->query('w:r/w:t', $paras[$j]) as $t) {
                if (mb_stripos($t->nodeValue, 'terlampir') !== false) {
                    $t->nodeValue = '*Terlampir: ' . $value;
                    $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');

                    return;
                }
            }
        }
    }

    private function fillBagianI(DOMXPath $xpath, array $paras, int $i, array &$consumed, string $low, $item, callable $take): void
    {
        $p = $paras[$i];
        $fill = function (string $value) use ($xpath, $paras, $i, &$consumed) {
            $this->fillSelfOrNext($xpath, $paras, $i, $consumed, $value);
        };
        if (mb_strpos($low, 'tanggal laporan') !== false && $take('tgl_lapor')) {
            $fill($this->fmtDate($this->field($item, 'tanggal_laporan')));
            return;
        }
        if (mb_strpos($low, 'mulai tanggal dan waktu') !== false && $take('waktu')) {
            $fill($this->fmtDate($this->field($item, 'waktu_kejadian'), 'd F Y, H:i'));
            return;
        }
        if (mb_strpos($low, 'nama sistem') !== false && $take('nama_sistem')) {
            $fill($this->text($item, 'nama_sistem'));
            return;
        }
        if (mb_strpos($low, 'jenis sistem') !== false && $take('jenis_sistem')) {
            $this->markSlashOptions($xpath, $p, ['Server', 'Website', 'PC', 'Network'], $this->text($item, 'jenis_sistem'));
            return;
        }
        if (mb_strpos($low, 'url') !== false && $take('url')) {
            $this->fillUrlDots($xpath, $p, $this->text($item, 'url'));
            return;
        }
        if (mb_strpos($low, 'ip address') !== false && $take('ip')) {
            $fill($this->text($item, 'ip_address'));
            return;
        }
        if (preg_match('/\bos\b/', $low) && $take('os')) {
            $fill($this->text($item, 'os'));
            return;
        }
        if (mb_strpos($low, 'web server') !== false && $take('web')) {
            $fill($this->text($item, 'web_server'));
            return;
        }
        if (mb_strpos($low, 'bukti dari pelapor') !== false && $take('bukti')) {
            $this->fillTerlampirNext($xpath, $paras, $i, $this->text($item, 'bukti_pelapor_nama'));
            return;
        }
        // Blok identitas pelapor (kemunculan pertama tiap label di tabel 1).
        if (mb_strpos($low, 'asal instansi') !== false && $take('instansi')) {
            $fill($this->text($item, 'instansi_pelapor'));
            return;
        }
        if (preg_match('/\bnip\b/', $low) && mb_strpos($low, 'pic') === false && $take('nip')) {
            $fill($this->text($item, 'nip_pelapor'));
            return;
        }
        if (mb_strpos($low, 'no hp') !== false && $take('nohp')) {
            $fill($this->text($item, 'no_hp_pelapor'));
            return;
        }
        if (mb_strpos($low, 'email') !== false && $take('email')) {
            $fill($this->text($item, 'email_pelapor'));
            return;
        }
        if (mb_strpos($low, 'jabatan') !== false && $take('jabatan')) {
            $fill($this->text($item, 'jabatan_pelapor'));
            return;
        }
        if (preg_match('/\bnama\b/', $low)
            && mb_strpos($low, 'sistem') === false
            && mb_strpos($low, 'instansi') === false
            && $take('nama')) {
            $fill($this->text($item, 'nama_pelapor'));
            return;
        }
    }

    private function fillBagianII(DOMXPath $xpath, array $paras, int $i, array &$consumed, string $low, $item, callable $take): void
    {
        $p = $paras[$i];
        $fill = function (string $value) use ($xpath, $paras, $i, &$consumed) {
            $this->fillSelfOrNext($xpath, $paras, $i, $consumed, $value);
        };
        if (mb_strpos($low, 'nama instansi') !== false && $take('instansi')) {
            $fill($this->text($item, 'nama_instansi_pemilik'));
            return;
        }
        if (mb_strpos($low, 'nama sistem') !== false && $take('nama_sistem')) {
            $fill($this->text($item, 'nama_sistem'));
            return;
        }
        if (mb_strpos($low, 'jenis sistem') !== false && $take('jenis_sistem')) {
            $this->markSlashOptions($xpath, $p, ['Server', 'Website', 'PC', 'Network'], $this->text($item, 'jenis_sistem'));
            return;
        }
        if (mb_strpos($low, 'url') !== false && $take('url')) {
            $this->fillUrlDots($xpath, $p, $this->text($item, 'url'));
            return;
        }
        if (mb_strpos($low, 'ip address') !== false && $take('ip')) {
            $fill($this->text($item, 'ip_address'));
            return;
        }
        if (preg_match('/\bos\b/', $low) && $take('os')) {
            $fill($this->text($item, 'os'));
            return;
        }
        if (mb_strpos($low, 'web server') !== false && $take('web')) {
            $fill($this->text($item, 'web_server'));
            return;
        }
        if (mb_strpos($low, 'mulai tanggal dan waktu') !== false && $take('waktu')) {
            $fill($this->fmtDate($this->field($item, 'waktu_kejadian'), 'd F Y, H:i'));
            return;
        }
        if (mb_strpos($low, 'lokasi insiden') !== false && $take('lokasi')) {
            $fill($this->text($item, 'lokasi_insiden'));
            return;
        }
        if (mb_strpos($low, 'deskripsi') !== false && $take('deskripsi')) {
            $desc = $this->text($item, 'deskripsi_kejadian');
            $file = $this->text($item, 'bukti_pemilik_nama') ?: $this->text($item, 'bukti_pelapor_nama');
            $this->fillTerlampirNext($xpath, $paras, $i, $desc !== '' ? $desc . ($file !== '' ? " (Terlampir: {$file})" : '') : $file);
            return;
        }
        if (mb_strpos($low, 'internet services provider') !== false && $take('isp')) {
            $fill($this->text($item, 'isp'));
            return;
        }
        if (mb_strpos($low, 'tindakan teknis') !== false && $take('tindakan')) {
            $fill($this->text($item, 'tindakan_awal'));
            return;
        }
        if (mb_strpos($low, 'alamat') !== false && $take('alamat')) {
            $fill($this->text($item, 'alamat_instansi'));
            return;
        }
        if (mb_strpos($low, 'telp') !== false && $take('telp')) {
            $fill($this->text($item, 'telp_fax_instansi'));
            return;
        }
        // Email instansi (kemunculan 1) vs email PIC (kemunculan 2).
        if (mb_strpos($low, 'email') !== false) {
            $n = $this->takeCount('email');
            if ($n === 1) {
                $fill($this->text($item, 'email_instansi'));
            } elseif ($n === 2) {
                $fill($this->text($item, 'email_pic'));
            }

            return;
        }
        if (mb_strpos($low, 'jabatan') !== false && $take('jabatan')) {
            $fill($this->text($item, 'jabatan_pic'));
            return;
        }
        if (preg_match('/\bnip\b/', $low) && $take('nip')) {
            $fill($this->text($item, 'nip_pic'));
            return;
        }
        if (mb_strpos($low, 'no hp') !== false && $take('nohp')) {
            $fill($this->text($item, 'no_hp_pic'));
            return;
        }
        if (preg_match('/\bnama\b/', $low)
            && mb_strpos($low, 'sistem') === false
            && mb_strpos($low, 'instansi') === false
            && $take('nama')) {
            $fill($this->text($item, 'nama_pic'));
            return;
        }
    }

}
