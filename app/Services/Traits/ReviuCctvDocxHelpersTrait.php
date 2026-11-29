<?php

namespace App\Services\Traits;

use App\Models\SmkiReviuCctv;
use App\Services\TteResolverService;

trait ReviuCctvDocxHelpersTrait
{
    /** Lebar area isi (twip) = lebar kertas - margin kiri - margin kanan. */
    protected function contentWidth($xp): int
    {
        $pgSz = $xp->query('//w:body/w:sectPr/w:pgSz')->item(0);
        $pgMar = $xp->query('//w:body/w:sectPr/w:pgMar')->item(0);
        if (!$pgSz || !$pgMar) {
            return 15820;
        }

        return (int) $pgSz->getAttributeNS(self::W_NS, 'w')
            - (int) $pgMar->getAttributeNS(self::W_NS, 'left')
            - (int) $pgMar->getAttributeNS(self::W_NS, 'right');
    }

    protected function fillIdentity($dom, $xp, $rows, SmkiReviuCctv $reviu): void
    {
        $values = [
            3 => $this->tanggalIndo($reviu->tanggal_reviu),
            4 => $this->formatPeriodeReviu($reviu),
            5 => trim((string) $reviu->obyek_reviu),
            6 => trim((string) $reviu->pelaksana_reviu),
        ];
        foreach ($values as $i => $value) {
            $cells = $value !== '' ? $xp->query('w:tc', $rows->item($i)) : null;
            if (!$cells || $cells->length < 3) {
                continue;
            }
            $label = $xp->query('w:p', $cells->item(0))->item(0);
            $rPr = $label ? $this->paragraphRPr($xp, $label) : null;
            $this->setCellText($dom, $xp, $cells->item(2), $value, 'left', $rPr);
        }
    }

    private function formatPeriodeReviu(SmkiReviuCctv $reviu): string
    {
        $parts = array_values(array_filter([
            $this->tanggalIndo($reviu->periode_mulai),
            $this->tanggalIndo($reviu->periode_selesai),
        ]));

        return implode(' s.d. ', $parts);
    }

    protected function fillItems($dom, $xp, $table, SmkiReviuCctv $reviu, int $minRows = 3): void
    {
        $items = $reviu->items;
        $rowsData = $this->ensureDataRows($xp, $table, 8, max($minRows, $items->count()));

        $numP = $xp->query('w:tc[1]/w:p', $rowsData[0])->item(0);
        $rPr = $numP ? $this->paragraphRPr($xp, $numP) : null;
        $aligns = ['center', 'left', 'left', 'center', 'left'];

        foreach ($rowsData as $i => $tr) {
            $this->preventRowSplit($dom, $xp, $tr);
            $item = $items[$i] ?? null;
            $cells = $xp->query('w:tc', $tr);
            $data = [
                (string) ($i + 1),
                (string) ($item?->uraian_reviu),
                (string) ($item?->tindak_lanjut),
                $this->tanggalRingkas($item?->target_selesai),
                (string) ($item?->keterangan),
            ];
            foreach ($data as $c => $text) {
                $cell = $cells->item($c);
                if ($cell) {
                    $this->setCellText($dom, $xp, $cell, $text, $aligns[$c], $rPr);
                }
            }
        }
    }

    protected function fillSignature($dom, $xp, SmkiReviuCctv $reviu, ?array $override = null, bool $hasTte = false): void
    {
        if ($hasTte) {
            return;
        }
        $this->keepSignatureTogether($dom, $xp);

        [$nama, $nip] = $this->resolveSignerIdentity($reviu, $override);
        $target = ($nama . $nip !== '') ? $this->findSignaturePlaceholder($xp) : null;
        if (!$target) {
            return;
        }
        if ($nama !== '') {
            $this->setParagraphText($dom, $xp, $target, '(' . $nama . ')');
        }
        if ($nip !== '') {
            $nipPara = $target->cloneNode(true);
            $this->setParagraphText($dom, $xp, $nipPara, 'NIP. ' . $nip);
            $target->parentNode->insertBefore($nipPara, $target->nextSibling);
        }
    }

    private function resolveSignerIdentity(SmkiReviuCctv $reviu, ?array $override): array
    {
        $nama = trim((string) ($override ? ($override['nama'] ?? '') : $reviu->pengelola_nama));
        $nip = trim((string) ($override ? ($override['nip'] ?? '') : $reviu->pengelola_nip));

        return [$nama, $nip];
    }

    private function findSignaturePlaceholder($xp)
    {
        foreach ($xp->query('//w:body/w:p') as $p) {
            if (str_starts_with(trim($p->textContent), '(…')) {
                return $p;
            }
        }

        return null;
    }

    private function keepSignatureTogether($dom, $xp): void
    {
        $inBlock = false;
        foreach ($xp->query('//w:body/w:p') as $p) {
            if (str_contains($p->textContent, 'Pengelola CCTV')) {
                $inBlock = true;
            }
            if (!$inBlock) {
                continue;
            }
            if (str_starts_with($p->textContent, '(…')) {
                break;
            }
            $this->ensureParagraphKeepNext($dom, $xp, $p);
        }
    }

    private function ensureParagraphKeepNext($dom, $xp, $p): void
    {
        $pPr = $xp->query('w:pPr', $p)->item(0)
            ?: $p->insertBefore($dom->createElementNS(self::W_NS, 'w:pPr'), $p->firstChild);
        if (!$xp->query('w:keepNext', $pPr)->length) {
            $pPr->insertBefore($dom->createElementNS(self::W_NS, 'w:keepNext'), $pPr->firstChild);
        }
    }

    protected function fillTteImage($zip, $dom, $xp, SmkiReviuCctv $reviu, ?array $override = null): bool
    {
        [$nama, $nip] = $this->resolveSignerIdentity($reviu, $override);
        $path = ($nama . $nip !== '') ? app(TteResolverService::class)->imagePath($nip, $nama) : null;
        $target = $path ? $this->findSignaturePlaceholder($xp) : null;
        if (!$target) {
            return false;
        }

        $imgPara = $dom->createElementNS(self::W_NS, 'w:p');
        $pPr = $dom->createElementNS(self::W_NS, 'w:pPr');
        $spacing = $dom->createElementNS(self::W_NS, 'w:spacing');
        $spacing->setAttributeNS(self::W_NS, 'w:before', '120');
        $spacing->setAttributeNS(self::W_NS, 'w:after', '60');
        $pPr->appendChild($spacing);
        $imgPara->appendChild($pPr);

        if (!$this->insertImageIntoParagraph($zip, $dom, $xp, $imgPara, $path, 340)) {
            return false;
        }
        $target->parentNode->insertBefore($imgPara, $target);
        $target->parentNode->removeChild($target);

        return true;
    }
}
