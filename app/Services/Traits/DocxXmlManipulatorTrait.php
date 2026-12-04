<?php

namespace App\Services\Traits;

use DOMDocument;
use DOMElement;
use DOMXPath;

trait DocxXmlManipulatorTrait
{
    use DocxLampiranTrait;

    private function hasDots($p, DOMXPath $xpath): bool
    {
        foreach ($xpath->query('w:r/w:t', $p) as $t) {
            if (preg_match('/[….]{3,}/u', $t->nodeValue)) {
                return true;
            }
        }
        return false;
    }

    private function fillDots(DOMXPath $xpath, $p, string $value): void
    {
        if ($value === '') {
            return;
        }
        $done = false;
        foreach ($xpath->query('w:r/w:t', $p) as $t) {
            $text = $t->nodeValue;
            if (!$done && preg_match('/[….]{3,}/u', $text)) {
                $t->nodeValue = (string) preg_replace_callback(
                    '/^([\s\S]*?)([….][….…\s.]*)$/u',
                    static fn ($m) => $m[1] . $value,
                    $text,
                    1
                );
                $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                $done = true;
            } elseif ($done && preg_match('/^\s*[.…\s]+$/u', $text)) {
                $t->nodeValue = '';
            }
        }
    }

    private function fillUrlDots(DOMXPath $xpath, $p, string $value): void
    {
        if ($value === '') {
            return;
        }
        $clearedHttp = false;
        $done = false;
        foreach ($xpath->query('w:r/w:t', $p) as $t) {
            $text = $t->nodeValue;
            if (!$clearedHttp && trim($text) === 'http://') {
                $t->nodeValue = '';
                $clearedHttp = true;
                continue;
            }
            if (!$done && preg_match('/[….]{3,}/u', $text)) {
                $t->nodeValue = (string) preg_replace_callback('/[….][….…\s.]*/u', static fn () => $value, $text, 1);
                $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
                $done = true;
            }
        }
    }

    private function markCategories(DOMXPath $xpath, DOMDocument $dom, $p, string $selected): void
    {
        $names = [
            'web defacement', 'hacking', 'malware detection', 'phishing',
            'spoofing', 'brute force', 'denial of service', 'sniffing',
        ];
        foreach ($xpath->query('.//w:r', $p) as $r) {
            $t = $xpath->query('w:t', $r)->item(0);
            if ($t) {
                $this->applyOptionCheckmarkToRun($xpath, $dom, $r, $t, $names, $selected);
            }
        }
    }

    private function applyOptionCheckmarkToRun(DOMXPath $xpath, DOMDocument $dom, DOMElement $r, DOMElement $t, array $names, string $selected): void
    {
        $text = $t->nodeValue;
        foreach ($names as $name) {
            if (mb_stripos($text, $name) === false) {
                continue;
            }
            $isSelected = mb_strtolower(trim($selected)) === $name;
            $mark = $isSelected ? self::CHECKED : self::UNCHECKED;
            $t->nodeValue = $this->formatMarkedOptionText($text, $mark);
            if ($isSelected) {
                $this->boldRun($xpath, $dom, $r);
            }
            break;
        }
    }

    private function formatMarkedOptionText(string $text, string $mark): string
    {
        if (mb_strpos($text, self::CHECKED) !== false) {
            return str_replace(self::CHECKED, $mark, $text);
        }
        if (mb_strpos($text, '(') !== false) {
            return (string) preg_replace('/\(.*?\)/u', "({$mark})", $text, 1);
        }
        return trim($text) . " ({$mark})";
    }

    private function markBracketOptions(DOMXPath $xpath, $p, array $map): void
    {
        foreach ($xpath->query('w:r/w:t', $p) as $t) {
            $this->replaceBracketMapInNode($t, $map);
        }
        $this->mergeBracketRuns($xpath, $p, $map);
    }

    private function replaceBracketMapInNode($t, array $map): void
    {
        $text = $t->nodeValue;
        $changed = false;
        foreach ($map as $label => $active) {
            $needle = '[' . $label . ']';
            if (mb_stripos($text, $needle) !== false) {
                $text = str_ireplace($needle, $active ? '[√ ' . $label . ']' : '[  ' . $label . ']', $text);
                $changed = true;
            }
        }
        if ($changed) {
            $t->nodeValue = $text;
            $t->setAttributeNS('http://www.w3.org/XML/1998/namespace', 'xml:space', 'preserve');
        }
    }

    private function mergeBracketRuns(DOMXPath $xpath, $p, array $map): void
    {
        $runs = [];
        $joined = '';
        foreach ($xpath->query('w:r', $p) as $r) {
            $t = $xpath->query('w:t', $r)->item(0);
            if ($t) {
                $runs[] = [$r, $t];
                $joined .= $t->nodeValue;
            }
        }
        $changed = false;
        foreach ($map as $label => $active) {
            $needle = '[' . $label . ']';
            if (mb_stripos($joined, $needle) !== false) {
                $joined = str_ireplace($needle, $active ? '[√ ' . $label . ']' : '[  ' . $label . ']', $joined);
                $changed = true;
            }
        }
        if ($changed && count($runs) > 0) {
            $runs[0][1]->nodeValue = $joined;
            for ($k = 1; $k < count($runs); $k++) {
                $runs[$k][1]->nodeValue = '';
            }
        }
    }

    private function markSlashOptions(DOMXPath $xpath, $p, array $options, string $selected): void
    {
        foreach ($xpath->query('w:r', $p) as $r) {
            $t = $xpath->query('w:t', $r)->item(0);
            if ($t && $this->containsAllOptions($t->nodeValue, $options)) {
                $t->nodeValue = $this->formatSlashOptionsText($t->nodeValue, $options, $selected);
                break;
            }
        }
    }

    private function containsAllOptions(string $text, array $options): bool
    {
        foreach ($options as $opt) {
            if (mb_stripos($text, $opt) === false) {
                return false;
            }
        }
        return true;
    }

    private function formatSlashOptionsText(string $text, array $options, string $selected): string
    {
        $parts = preg_split('/(\s*\/\s*)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $out = '';
        foreach ($parts as $part) {
            $out .= $this->formatSingleSlashPart($part, $options, $selected);
        }
        return $out;
    }

    private function formatSingleSlashPart(string $part, array $options, string $selected): string
    {
        $trimmed = trim($part);
        if ($trimmed === '') {
            return $part;
        }
        foreach ($options as $opt) {
            if (mb_strtolower($trimmed) === mb_strtolower($opt)) {
                return (mb_strtolower($opt) === mb_strtolower(trim($selected))) ? '√' . $opt : $opt;
            }
        }
        return $part;
    }

    private function boldRun(DOMXPath $xpath, DOMDocument $dom, $run): void
    {
        $rPr = $xpath->query('w:rPr', $run)->item(0);
        if (!$rPr) {
            $rPr = $dom->createElementNS(self::W, 'w:rPr');
            $run->insertBefore($rPr, $run->firstChild);
        }
        if ($xpath->query('w:b', $rPr)->length === 0) {
            $rPr->appendChild($dom->createElementNS(self::W, 'w:b'));
        }
    }
}
