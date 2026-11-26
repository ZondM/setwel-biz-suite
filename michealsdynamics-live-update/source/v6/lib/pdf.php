<?php
/* Small PDF writer (A4, Helvetica) for quotes and invoices. No external libraries needed.
   Coordinates are in points from the TOP-LEFT corner of the page. */
if (!defined('MD_APP')) { http_response_code(404); exit; }

class MDPdf {
    const W = 595.28; const H = 841.89;
    private $pages = []; private $cur = -1; private $font = 'R'; private $size = 10;
    private $widths; private $fill = '0 0 0';
    function __construct() { $this->widths = require __DIR__ . '/helv.php'; }

    function addPage() { $this->pages[] = ''; $this->cur = count($this->pages) - 1; }
    function pageNo() { return $this->cur + 1; }
    function pageCount() { return count($this->pages); }
    function setPage($n) { $this->cur = $n - 1; }
    function font($style, $size) { $this->font = $style === 'B' ? 'B' : 'R'; $this->size = $size; }
    function color($r, $g, $b) { $this->fill = sprintf('%.3F %.3F %.3F', $r / 255, $g / 255, $b / 255); }

    static function enc($s) {
        $s = str_replace(["\u{2014}", "\u{2013}", "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2022}", "\u{2026}", "\u{00A0}", "\u{2212}"],
                         ['-', '-', "'", "'", '"', '"', '*', '...', ' ', '-'], (string)$s);
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);
        return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
    }
    function width($s, $style = null, $size = null) {
        $w = $this->widths[$style ?: $this->font]; $t = 0;
        $e = self::enc($s);
        for ($i = 0, $n = strlen($e); $i < $n; $i++) $t += $w[ord($e[$i])];
        return $t * ($size ?: $this->size) / 1000;
    }
    function text($x, $y, $s) {
        $e = str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], self::enc($s));
        $this->pages[$this->cur] .= sprintf("BT /F%s %.2F Tf %s rg %.2F %.2F Td (%s) Tj ET\n", $this->font, $this->size, $this->fill, $x, self::H - $y, $e);
    }
    function textRight($xRight, $y, $s) { $this->text($xRight - $this->width($s), $y, $s); }
    /* Split text into lines that fit a width. */
    function wrap($s, $maxW) {
        $lines = [];
        foreach (preg_split('/\r?\n/', (string)$s) as $para) {
            $line = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $line === '' ? $word : $line . ' ' . $word;
                if ($this->width($try) <= $maxW || $line === '') {
                    while ($line === '' && $this->width($try) > $maxW && strlen($try) > 1) {      // very long word
                        $cut = strlen($try);
                        while ($cut > 1 && $this->width(substr($try, 0, $cut)) > $maxW) $cut--;
                        $lines[] = substr($try, 0, $cut); $try = substr($try, $cut);
                    }
                    $line = $try;
                } else { $lines[] = $line; $line = $word; }
            }
            $lines[] = $line;
        }
        return $lines;
    }
    function rect($x, $y, $w, $h, array $rgb) {
        $this->pages[$this->cur] .= sprintf("%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n", $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255, $x, self::H - $y - $h, $w, $h);
    }
    function line($x1, $y1, $x2, $y2, array $rgb = [200, 210, 214], $w = 0.6) {
        $this->pages[$this->cur] .= sprintf("%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S\n", $rgb[0] / 255, $rgb[1] / 255, $rgb[2] / 255, $w, $x1, self::H - $y1, $x2, self::H - $y2);
    }

    function output($title = '') {
        $objs = []; $n = count($this->pages);
        // 1 catalog, 2 pages, 3 font R, 4 font B, then page+content pairs, then info
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $n; $i++) $kids[] = (5 + 2 * $i) . ' 0 R';
        $objs[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . $n . ' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        for ($i = 0; $i < $n; $i++) {
            $p = 5 + 2 * $i;
            $objs[$p] = sprintf('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /FR 3 0 R /FB 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, $p + 1);
            $data = $this->pages[$i];
            if (function_exists('gzcompress')) $objs[$p + 1] = '<< /Length ' . strlen($z = gzcompress($data)) . " /Filter /FlateDecode >>\nstream\n" . $z . "\nendstream";
            else $objs[$p + 1] = '<< /Length ' . strlen($data) . " >>\nstream\n" . $data . "\nendstream";
        }
        $info = 5 + 2 * $n;
        $objs[$info] = '<< /Title (' . str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], self::enc($title)) . ') /Producer (Micheals Dynamics) /CreationDate (D:' . date('YmdHis') . ') >>';
        $out = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n"; $off = [];
        for ($i = 1; $i <= $info; $i++) { $off[$i] = strlen($out); $out .= $i . " 0 obj\n" . $objs[$i] . "\nendobj\n"; }
        $xref = strlen($out);
        $out .= "xref\n0 " . ($info + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= $info; $i++) $out .= sprintf("%010d 00000 n \n", $off[$i]);
        $out .= "trailer\n<< /Size " . ($info + 1) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF";
        return $out;
    }
}
