<?php

class SimplePdf
{
    private $pages = [];
    private $current = [];
    private $width = 595;
    private $height = 842;

    public function addPage()
    {
        if (!empty($this->current)) {
            $this->pages[] = $this->current;
        }
        $this->current = [];
    }

    public function text(float $x, float $y, string $text, int $size = 12)
    {
        $lines = preg_split('/\r\n|\r|\n/', $text);
        foreach ($lines as $i => $line) {
            $this->current[] = sprintf(
                '0 g BT /F1 %d Tf %.2F %.2F Td (%s) Tj ET',
                $size,
                $x,
                $this->height - $y - ($i * ($size + 4)),
                $this->escape($line)
            );
        }
    }

    public function line(float $x1, float $y1, float $x2, float $y2)
    {
        $this->current[] = sprintf('%.2F %.2F m %.2F %.2F l S', $x1, $this->height - $y1, $x2, $this->height - $y2);
    }

    public function rect(float $x, float $y, float $w, float $h, string $rgb = '37 99 235')
    {
        $parts = array_map('floatval', preg_split('/\s+/', trim($rgb)));
        while (count($parts) < 3) {
            $parts[] = 0;
        }
        $parts = array_map(function ($value) {
            return max(0, min(1, $value > 1 ? $value / 255 : $value));
        }, array_slice($parts, 0, 3));

        $this->current[] = sprintf(
            '%.4F %.4F %.4F rg %.2F %.2F %.2F %.2F re f',
            $parts[0],
            $parts[1],
            $parts[2],
            $x,
            $this->height - $y - $h,
            $w,
            $h
        );
    }

    public function output(string $mode = 'S', string $path = '', string $name = 'document.pdf')
    {
        if (!empty($this->current)) {
            $this->pages[] = $this->current;
            $this->current = [];
        }
        if (!$this->pages) {
            $this->pages[] = [];
        }

        $objects = [];
        $kids = [];
        $fontId = 3;
        $nextId = 4;

        foreach ($this->pages as $page) {
            $content = implode("\n", $page);
            $contentId = $nextId++;
            $pageId = $nextId++;
            $objects[$contentId] = "<< /Length " . strlen($content) . " >>\nstream\n$content\nendstream";
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$this->width} {$this->height}] /Resources << /Font << /F1 {$fontId} 0 R >> >> /Contents {$contentId} 0 R >>";
            $kids[] = "{$pageId} 0 R";
        }

        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[2] = '<< /Type /Pages /Kids [' . implode(' ', $kids) . '] /Count ' . count($kids) . ' >>';
        $objects[$fontId] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [0];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= $id . " 0 obj\n" . $body . "\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (max(array_keys($objects)) + 1) . "\n0000000000 65535 f \n";
        for ($i = 1; $i <= max(array_keys($objects)); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }
        $pdf .= "trailer\n<< /Size " . (max(array_keys($objects)) + 1) . " /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";

        if ($mode === 'F') {
            file_put_contents($path, $pdf);
            return $path;
        }
        if ($mode === 'S') {
            return $pdf;
        }
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $name . '"');
        echo $pdf;
        return null;
    }

    private function escape(string $text): string
    {
        $text = iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $text);
        return str_replace(['\\', '(', ')'], ['\\\\', '\(', '\)'], $text);
    }
}
