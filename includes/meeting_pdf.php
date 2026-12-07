<?php
/** A4 meeting layout using the standard PDF fonts, without an external runtime. */
final class CdcMeetingPdf {
    private array $pages = [];
    private string $stream = '';
    private float $y = 714;
    private string $section = '';
    private string $context = '';
    private array $widths;
    private const LEFT = 48;
    private const WIDTH = 499;
    private const TABLE_LEADING = 11;
    private const TABLE_HEADER = 25;
    private const BOTTOM = 72;

    public function __construct(private string $title, private string $project, private string $version, private bool $landscape = false) {
        $this->widths = require __DIR__.'/pdf_font_widths.php';
        $this->newPage();
    }

    private function contentWidth(): int {
        return $this->landscape ? 746 : self::WIDTH;
    }

    private function encoded(string $text): string {
        return str_replace(["\t", "\r"], ['    ', ''], (string)iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text));
    }

    private function width(string $bytes, float $size, bool $bold): float {
        $width = 0;
        foreach (str_split($bytes) as $byte) $width += $this->widths[$bold ? 1 : 0][ord($byte)] ?? 600;
        return $width * $size / 1000;
    }

    private function wrap(string $text, float $size, bool $bold, float $width): array {
        $lines = [];
        foreach (explode("\n", $this->encoded($text)) as $paragraph) {
            $line = '';
            foreach (preg_split('/ +/', trim($paragraph)) ?: [] as $word) {
                if ($this->width(trim($line.' '.$word), $size, $bold) <= $width) {
                    $line = trim($line.' '.$word);
                    continue;
                }
                if ($line !== '') { $lines[] = $line; $line = ''; }
                foreach (str_split($word) as $byte) {
                    if ($line !== '' && $this->width($line.$byte, $size, $bold) > $width) {
                        $lines[] = $line; $line = '';
                    }
                    $line .= $byte;
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    private function drawText(string $bytes, float $x, float $y, float $size, bool $bold, string $color): void {
        $font = $bold ? 'F2' : 'F1';
        $this->stream .= "$color rg BT /$font $size Tf $x $y Td (".cdcPdfEscapeBytes($bytes).") Tj ET\n";
    }

    private function rule(float $y, string $color = '0.79 0.84 0.86'): void {
        $right = self::LEFT + $this->contentWidth();
        $this->stream .= "$color RG 0.6 w 48 $y m $right $y l S\n";
    }

    private function short(string $text, float $width, float $size): string {
        $bytes = $this->encoded(preg_replace('/\s+/u', ' ', $text) ?? $text);
        if ($this->width($bytes, $size, false) <= $width) return $bytes;
        while ($bytes !== '' && $this->width($bytes.'...', $size, false) > $width) $bytes = substr($bytes, 0, -1);
        return $bytes.'...';
    }

    private function newPage(): void {
        if ($this->stream !== '') $this->pages[] = $this->stream;
        $this->stream = '';
        $top = $this->landscape ? 557 : 804;
        $width = $this->contentWidth();
        $this->drawText('OddWorks', 48, $top, 10, true, '0.05 0.36 0.43');
        $this->drawText($this->encoded($this->title), 48, $top - 24, 20, true, '0.06 0.16 0.22');
        $this->drawText($this->short($this->project, $width, 10), 48, $top - 44, 10, false, '0.30 0.38 0.43');
        $this->drawText($this->encoded('Version de contenu '.$this->version), 48, $top - 62, 8, false, '0.30 0.38 0.43');
        $this->rule($top - 72);
        $this->y = $top - 90;
        if ($this->section !== '') {
            $this->drawText($this->short($this->section.' / suite', 499, 9), 48, $this->y, 9, true, '0.05 0.36 0.43');
            $this->y -= 19;
        }
        if ($this->context !== '') {
            $this->drawText($this->short($this->context.' / suite', 499, 9), 48, $this->y, 9, false, '0.30 0.38 0.43');
            $this->y -= 19;
        }
    }

    private function room(float $height): void {
        if ($this->y - $height < self::BOTTOM) $this->newPage();
    }

    public function paragraph(string $text, float $size = 10.5, bool $bold = false, string $color = '0.12 0.18 0.23'): void {
        foreach ($this->wrap($text, $size, $bold, $this->contentWidth()) as $line) {
            $this->room($size + 5);
            $this->drawText($line, self::LEFT, $this->y, $size, $bold, $color);
            $this->y -= $size + 5;
        }
        $this->y -= 5;
    }

    public function section(string $title, float $minimumHeight = 76): void {
        $this->context = '';
        $this->section = '';
        $this->room($minimumHeight);
        $this->section = $title;
        $this->y -= 9;
        $this->rule($this->y + 6);
        $this->paragraph($title, 13, true, '0.05 0.36 0.43');
        $this->y -= 5;
    }

    public function field(string $label, string $text): void {
        $this->room(48);
        $this->paragraph($label, 8.5, true, '0.30 0.38 0.43');
        $this->paragraph(trim($text) !== '' ? $text : 'Non renseigné');
    }

    public function card(string $id, string $description, string $meta): void {
        $this->context = '';
        $this->room(100);
        $this->context = $id.' - '.$description;
        $this->y -= 5;
        $this->stream .= "0.91 0.95 0.96 rg 44 ".($this->y - 19)." 507 31 re f\n";
        $this->paragraph($id.'  |  '.$meta, 9, true, '0.05 0.36 0.43');
        $this->paragraph($description !== '' ? $description : 'Exigence à préciser', 12, true);
    }

    public function notes(string $label, int $lines = 2): void {
        $this->room(22 + $lines * 18);
        $this->paragraph($label, 8.5, false, '0.38 0.43 0.46');
        for ($i = 0; $i < $lines; $i++) {
            $this->rule($this->y - 4, '0.87 0.89 0.90');
            $this->y -= 18;
        }
        $this->y -= 10;
    }

    public function metrics(array $values): void {
        // Each cell is independently wrapped; long amounts cannot overlap adjacent cells.
        $cells = [];
        foreach ($values as $label => $value) {
            $cells[] = [$this->wrap($label, 8, false, 150), $this->wrap((string)$value, 10, true, 150)];
        }
        foreach (array_chunk($cells, 3) as $row) {
            $height = max(array_map(static fn($cell) => count($cell[0]) * 12 + count($cell[1]) * 14 + 16, $row));
            $this->room($height + 8);
            foreach ($row as $i => $cell) {
                $x = 48 + $i * 170;
                $this->stream .= '0.95 0.97 0.98 rg '.$x.' '.($this->y - $height + 4)." 159 $height re f\n";
                $y = $this->y - 9;
                foreach ($cell[0] as $line) { $this->drawText($line, $x + 5, $y, 8, false, '0.30 0.38 0.43'); $y -= 12; }
                foreach ($cell[1] as $line) { $this->drawText($line, $x + 5, $y, 10, true, '0.06 0.16 0.22'); $y -= 14; }
            }
            $this->y -= $height + 8;
        }
    }

    /** Draw a table; repeat its header and split even a single very long row across pages. */
    public function table(array $headers, array $widths, array $rows): void {
        if (!$rows) return;
        $this->room(self::TABLE_HEADER + self::TABLE_LEADING * 2 + 9);
        $this->tableCells(array_map(fn($label) => [$this->encoded($label)], $headers), $widths, 1, self::TABLE_HEADER, true, false);
        foreach (array_values($rows) as $index => $row) {
            $cells = array_map(fn($value, $width) => $this->wrap((string)$value, 9, false, $width - 12), $row, $widths);
            $count = max(array_map('count', $cells));
            for ($offset = 0; $offset < $count;) {
                $capacity = (int)floor(($this->y - self::BOTTOM - 9) / self::TABLE_LEADING);
                if ($capacity < 1 || ($offset === 0 && $capacity < min(2, $count))) {
                    $this->newPage();
                    $this->tableCells(array_map(fn($label) => [$this->encoded($label)], $headers), $widths, 1, self::TABLE_HEADER, true, false);
                    $capacity = (int)floor(($this->y - self::BOTTOM - 9) / self::TABLE_LEADING);
                }
                $lines = min($capacity, $count - $offset);
                $part = array_map(static fn($cell) => array_slice($cell, $offset, $lines), $cells);
                if ($offset > 0 && $part[0] === [] && $widths[0] >= 55) $part[0] = ['(suite)'];
                $this->tableCells($part, $widths, $lines, $lines * self::TABLE_LEADING + 9, false, $index % 2 === 0);
                $offset += $lines;
            }
        }
        $this->y -= 13;
    }

    private function tableCells(array $cells, array $widths, int $lines, float $height, bool $header, bool $stripe): void {
        $x = self::LEFT;
        $bottom = $this->y - $height;
        foreach ($widths as $i => $width) {
            $fill = $header ? '0.05 0.30 0.37' : ($stripe ? '0.93 0.96 0.97' : '1 1 1');
            $this->stream .= "$fill rg 0.77 0.83 0.85 RG 0.45 w $x $bottom $width $height re B\n";
            $y = $this->y - ($header ? 16 : 12);
            foreach (array_slice($cells[$i] ?? [], 0, $lines) as $line) {
                $this->drawText($line, $x + 6, $y, 9, $header, $header ? '1 1 1' : '0.12 0.18 0.23');
                $y -= self::TABLE_LEADING;
            }
            $x += $width;
        }
        $this->y = $bottom;
    }

    public function finish(): string {
        $this->pages[] = $this->stream;
        $objects = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
        ];
        $pageIds = [];
        foreach ($this->pages as $i => $stream) {
            $footer = 'OddWorks | Support de revue | '.date('d/m/Y').' | Page '.($i + 1).' / '.count($this->pages);
            $right = self::LEFT + $this->contentWidth();
            $stream .= "0.79 0.84 0.86 RG 0.6 w 48 48 m $right 48 l S\n";
            $stream .= '0.30 0.38 0.43 rg BT /F1 8 Tf 48 32 Td ('.cdcPdfLiteral($footer).") Tj ET\n";
            $page = 5 + $i * 2; $content = $page + 1; $pageIds[] = "$page 0 R";
            $media = $this->landscape ? '842 595' : '595 842';
            $objects[$page] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $media] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents $content 0 R >>";
            $objects[$content] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."endstream";
        }
        return cdcPdfSerialize($objects, $pageIds);
    }
}
