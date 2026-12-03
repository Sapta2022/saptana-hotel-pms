<?php

namespace App\Support\Pdf;

/**
 * A small PDF writer with no dependencies, so invoices can be downloaded on any shared hosting.
 * A4, Helvetica and Helvetica-Bold, text, lines, filled boxes and tables that continue on a new page.
 * Positions are in points measured from the top-left of the page. The rupee sign is not in the PDF base fonts, so it is written as "Rs.".
 */
class SimplePdf
{
    public const W = 595.28;

    public const H = 841.89;

    public float $margin = 40;

    public float $y = 40;

    /** @var string[] */
    private array $pages = [];

    private int $cur = -1;

    private string $footer = '';

    private const REG = [32 => 278, 33 => 278, 34 => 355, 35 => 556, 36 => 556, 37 => 889, 38 => 667, 39 => 191, 40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556, 56 => 556, 57 => 556, 58 => 278, 59 => 278, 60 => 584, 61 => 584, 62 => 584, 63 => 556, 64 => 1015,
        65 => 667, 66 => 667, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778, 72 => 722, 73 => 278, 74 => 500, 75 => 667, 76 => 556, 77 => 833, 78 => 722, 79 => 778, 80 => 667, 81 => 778,
        82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944, 88 => 667, 89 => 667, 90 => 611, 91 => 278, 92 => 278, 93 => 278, 94 => 469, 95 => 556, 96 => 333,
        97 => 556, 98 => 556, 99 => 500, 100 => 556, 101 => 556, 102 => 278, 103 => 556, 104 => 556, 105 => 222, 106 => 222, 107 => 500, 108 => 222, 109 => 833, 110 => 556, 111 => 556, 112 => 556,
        113 => 556, 114 => 333, 115 => 500, 116 => 278, 117 => 556, 118 => 500, 119 => 722, 120 => 500, 121 => 500, 122 => 500, 123 => 334, 124 => 260, 125 => 334, 126 => 584];

    private const BOLD = [32 => 278, 33 => 333, 34 => 474, 35 => 556, 36 => 556, 37 => 889, 38 => 722, 39 => 238, 40 => 333, 41 => 333, 42 => 389, 43 => 584, 44 => 278, 45 => 333, 46 => 278, 47 => 278,
        48 => 556, 49 => 556, 50 => 556, 51 => 556, 52 => 556, 53 => 556, 54 => 556, 55 => 556, 56 => 556, 57 => 556, 58 => 333, 59 => 333, 60 => 584, 61 => 584, 62 => 584, 63 => 611, 64 => 975,
        65 => 722, 66 => 722, 67 => 722, 68 => 722, 69 => 667, 70 => 611, 71 => 778, 72 => 722, 73 => 278, 74 => 556, 75 => 722, 76 => 611, 77 => 833, 78 => 722, 79 => 778, 80 => 667, 81 => 778,
        82 => 722, 83 => 667, 84 => 611, 85 => 722, 86 => 667, 87 => 944, 88 => 667, 89 => 667, 90 => 611, 91 => 333, 92 => 278, 93 => 333, 94 => 584, 95 => 556, 96 => 333,
        97 => 556, 98 => 611, 99 => 556, 100 => 611, 101 => 556, 102 => 333, 103 => 611, 104 => 611, 105 => 278, 106 => 278, 107 => 556, 108 => 278, 109 => 889, 110 => 611, 111 => 611, 112 => 611,
        113 => 611, 114 => 389, 115 => 556, 116 => 333, 117 => 611, 118 => 556, 119 => 778, 120 => 556, 121 => 556, 122 => 500, 123 => 389, 124 => 280, 125 => 389, 126 => 584];

    public function __construct(string $footer = '')
    {
        $this->footer = $this->clean($footer);
        $this->addPage();
    }

    public function addPage(): void
    {
        $this->pages[] = '';
        $this->cur = count($this->pages) - 1;
        $this->y = $this->margin;
    }

    /** Text the PDF base fonts can show: Windows-1252, with the rupee sign spelled out. */
    public function clean(string $s): string
    {
        $s = str_replace(['₹', '–', '—', '‘', '’', '“', '”', '•', '…', "\u{00A0}"], ['Rs.', '-', '-', "'", "'", '"', '"', '-', '...', ' '], $s);
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s);

        return $out === false ? preg_replace('/[^\x20-\x7E]/', '?', $s) : $out;
    }

    public function width(string $s, float $size, bool $bold = false): float
    {
        $t = $bold ? self::BOLD : self::REG;
        $w = 0;
        foreach (str_split($this->clean($s)) as $c) {
            $w += $t[ord($c)] ?? 556;
        }

        return $w * $size / 1000;
    }

    private function esc(string $s): string
    {
        return str_replace(['\\', '(', ')', "\r", "\n"], ['\\\\', '\\(', '\\)', '', ' '], $this->clean($s));
    }

    private function emit(string $op): void
    {
        $this->pages[$this->cur] .= $op."\n";
    }

    /** Text with its left edge at $x and its top at $y. */
    public function text(float $x, float $y, string $s, float $size = 10, bool $bold = false, array $rgb = [0, 0, 0]): void
    {
        $this->emit(sprintf('BT /%s %.2f Tf %.3f %.3f %.3f rg %.2f %.2f Td (%s) Tj ET', $bold ? 'F2' : 'F1', $size, $rgb[0], $rgb[1], $rgb[2], $x, self::H - $y - $size * 0.82, $this->esc($s)));
    }

    public function textRight(float $xRight, float $y, string $s, float $size = 10, bool $bold = false, array $rgb = [0, 0, 0]): void
    {
        $this->text($xRight - $this->width($s, $size, $bold), $y, $s, $size, $bold, $rgb);
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $w = 0.5, array $rgb = [0.75, 0.78, 0.83]): void
    {
        $this->emit(sprintf('%.2f w %.3f %.3f %.3f RG %.2f %.2f m %.2f %.2f l S', $w, $rgb[0], $rgb[1], $rgb[2], $x1, self::H - $y1, $x2, self::H - $y2));
    }

    public function box(float $x, float $y, float $w, float $h, array $rgb = [0.93, 0.95, 0.97]): void
    {
        $this->emit(sprintf('%.3f %.3f %.3f rg %.2f %.2f %.2f %.2f re f', $rgb[0], $rgb[1], $rgb[2], $x, self::H - $y - $h, $w, $h));
    }

    /** Break text into lines that fit $maxWidth. */
    public function wrap(string $s, float $maxWidth, float $size = 10, bool $bold = false): array
    {
        $lines = [];
        foreach (preg_split('/\R/', $s) as $para) {
            $cur = '';
            foreach (preg_split('/\s+/', trim($para)) as $word) {
                $try = $cur === '' ? $word : $cur.' '.$word;
                if ($cur !== '' && $this->width($try, $size, $bold) > $maxWidth) {
                    $lines[] = $cur;
                    $cur = $word;
                } else {
                    $cur = $try;
                }
            }
            $lines[] = $cur;
        }

        return $lines;
    }

    public function contentWidth(): float
    {
        return self::W - 2 * $this->margin;
    }

    public function ensure(float $height): void
    {
        if ($this->y + $height > self::H - $this->margin - 20) {
            $this->addPage();
        }
    }

    /** A paragraph at the cursor; returns after moving the cursor down. */
    public function paragraph(string $s, float $size = 10, bool $bold = false, float $x = null, float $width = null, array $rgb = [0, 0, 0]): void
    {
        $x ??= $this->margin;
        $width ??= $this->contentWidth() - ($x - $this->margin);
        foreach ($this->wrap($s, $width, $size, $bold) as $l) {
            $this->ensure($size + 3);
            $this->text($x, $this->y, $l, $size, $bold, $rgb);
            $this->y += $size + 3;
        }
    }

    /**
     * @param  array  $cols  each: [heading, width in points, 'L' or 'R']
     * @param  array  $rows  arrays of strings, one per column. A row flagged with 'bold' => true in $bold (same index) prints in bold.
     */
    public function table(array $cols, array $rows, array $bold = [], float $size = 9): void
    {
        $x0 = $this->margin;
        $draw = function () use ($cols, $x0, $size) {
            $this->ensure($size + 14);
            $this->box($x0, $this->y, array_sum(array_column($cols, 1)), $size + 8, [0.9, 0.93, 0.96]);
            $x = $x0;
            foreach ($cols as [$h, $w, $a]) {
                $a === 'R' ? $this->textRight($x + $w - 4, $this->y + 4, $h, $size, true) : $this->text($x + 4, $this->y + 4, $h, $size, true);
                $x += $w;
            }
            $this->y += $size + 8;
        };
        $draw();
        foreach ($rows as $ri => $row) {
            $isBold = $bold[$ri] ?? false;
            $cells = [];
            $h = 1;
            foreach ($cols as $i => [$hd, $w, $a]) {
                $cells[$i] = $this->wrap((string) ($row[$i] ?? ''), $w - 8, $size, $isBold);
                $h = max($h, count($cells[$i]));
            }
            $rowH = $h * ($size + 2) + 6;
            if ($this->y + $rowH > self::H - $this->margin - 20) {
                $this->addPage();
                $draw();
            }
            $x = $x0;
            foreach ($cols as $i => [$hd, $w, $a]) {
                foreach ($cells[$i] as $li => $l) {
                    $ty = $this->y + 3 + $li * ($size + 2);
                    $a === 'R' ? $this->textRight($x + $w - 4, $ty, $l, $size, $isBold) : $this->text($x + 4, $ty, $l, $size, $isBold);
                }
                $x += $w;
            }
            $this->y += $rowH;
            $this->line($x0, $this->y, $x0 + array_sum(array_column($cols, 1)), $this->y, 0.3);
        }
    }

    public function output(): string
    {
        $n = count($this->pages);
        $objs = [];
        $objs[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kids = [];
        for ($i = 0; $i < $n; $i++) {
            $kids[] = (5 + $i * 2).' 0 R';
        }
        $objs[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.$n.' >>';
        $objs[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objs[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        foreach ($this->pages as $i => $content) {
            $foot = sprintf('BT /F1 8 Tf 0.45 0.45 0.45 rg %.2f %.2f Td (%s) Tj ET', $this->margin, 22, $this->esc(trim($this->footer.'   Page '.($i + 1).' of '.$n)));
            $content .= $foot."\n";
            $pageObj = 5 + $i * 2;
            $objs[$pageObj] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 '.self::W.' '.self::H.'] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.($pageObj + 1).' 0 R >>';
            $objs[$pageObj + 1] = '<< /Length '.strlen($content).' >>'."\nstream\n".$content.'endstream';
        }
        $out = "%PDF-1.4\n";
        $offsets = [];
        ksort($objs);
        foreach ($objs as $num => $body) {
            $offsets[$num] = strlen($out);
            $out .= $num." 0 obj\n".$body."\nendobj\n";
        }
        $xref = strlen($out);
        $max = max(array_keys($objs));
        $out .= "xref\n0 ".($max + 1)."\n0000000000 65535 f \n";
        for ($i = 1; $i <= $max; $i++) {
            $out .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $out .= "trailer\n<< /Size ".($max + 1)." /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF";

        return $out;
    }
}
