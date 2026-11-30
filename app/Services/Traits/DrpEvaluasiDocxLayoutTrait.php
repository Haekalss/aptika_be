<?php

namespace App\Services\Traits;

use DOMNode;
use DOMXPath;

trait DrpEvaluasiDocxLayoutTrait
{
    private function applyLayout(DOMXPath $xp, $tables): void
    {
        $pgSz = $xp->query('//w:body/w:sectPr/w:pgSz')->item(0);
        if ($pgSz) {
            $pgSz->setAttributeNS(self::W_NS, 'w:w', '11900');
            $pgSz->setAttributeNS(self::W_NS, 'w:h', '16840');
        }
        $pgMar = $xp->query('//w:body/w:sectPr/w:pgMar')->item(0);
        if ($pgMar) {
            $pgMar->setAttributeNS(self::W_NS, 'w:left', '720');
            $pgMar->setAttributeNS(self::W_NS, 'w:right', '720');
        }

        $this->fitWidth($xp, '//w:body/w:tbl');
        $this->setColumns($xp, $tables->item(0), self::WIDTHS_WAKTU);
        $this->setColumns($xp, $tables->item(1), self::WIDTHS_PROSES);
    }

    /** Samakan semua tabel dengan lebar area isi (indentasi dibuang, tabel tengah). */
    private function fitWidth(DOMXPath $xp, string $query): void
    {
        $this->fitTablesToWidth($xp, self::CONTENT_WIDTH, $query);
        foreach ($xp->query($query) as $tbl) {
            foreach ($xp->query('w:tblGrid/w:tblGridChange', $tbl) as $chg) {
                $chg->parentNode->removeChild($chg);
            }
        }
    }

    /** Atur ulang lebar kolom grid + lebar sel (menghormati gridSpan). */
    private function setColumns(DOMXPath $xp, DOMNode $tbl, array $widths): void
    {
        foreach ($xp->query('w:tblGrid/w:gridCol', $tbl) as $i => $g) {
            if (isset($widths[$i])) {
                $g->setAttributeNS(self::W_NS, 'w:w', (string) $widths[$i]);
            }
        }
        foreach ($xp->query('w:tr', $tbl) as $tr) {
            $col = 0;
            foreach ($xp->query('w:tc', $tr) as $tc) {
                $span = $xp->query('w:tcPr/w:gridSpan', $tc)->item(0);
                $n = $span ? max(1, (int) $span->getAttributeNS(self::W_NS, 'val')) : 1;
                $w = $xp->query('w:tcPr/w:tcW', $tc)->item(0);
                if ($w) {
                    $w->setAttributeNS(self::W_NS, 'w:w', (string) array_sum(array_slice($widths, $col, $n)));
                }
                $col += $n;
            }
        }
    }
}
