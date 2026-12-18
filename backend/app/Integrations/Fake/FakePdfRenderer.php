<?php

namespace App\Integrations\Fake;

use App\Contracts\PdfRenderer;
use Illuminate\Support\Facades\View;

/**
 * Sterownik „fake”: renderuje widok Blade, usuwa znaczniki HTML i zapisuje tekst
 * w minimalnym, poprawnym dokumencie PDF (bez zewnętrznych bibliotek).
 * Polskie znaki są transliterowane, bo standardowa czcionka Helvetica ich nie obsługuje.
 * Produkcyjny sterownik (np. dompdf) wyrenderuje ten sam widok z pełną typografią i kodami QR.
 */
class FakePdfRenderer implements PdfRenderer
{
    private const LINES_PER_PAGE = 60;

    public function renderView(string $view, array $data = []): string
    {
        $html = preg_replace('/<head\b.*?<\/head>/is', '', View::make($view, $data)->render());
        $text = html_entity_decode(strip_tags(preg_replace('/<(br|\/p|\/div|\/h[1-6]|\/li|\/tr)\b[^>]*>/i', "\n", $html)), ENT_QUOTES, 'UTF-8');
        $lines = array_values(array_filter(array_map('trim', explode("\n", $text)), fn (string $l) => $l !== ''));

        return $this->buildPdf(array_map([$this, 'toLatin'], $lines ?: ['']));
    }

    /** @param list<string> $lines */
    private function buildPdf(array $lines): string
    {
        $pages = array_chunk($lines, self::LINES_PER_PAGE);
        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $next = 4;
        foreach ($pages as $pageLines) {
            $stream = "BT /F1 10 Tf 14 TL 50 800 Td\n";
            foreach ($pageLines as $line) {
                $stream .= '('.addcslashes($line, '()\\').") '\n";
            }
            $stream .= 'ET';
            $pageId = $next++;
            $contentId = $next++;
            $objects[$pageId] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R >> >> /Contents {$contentId} 0 R >>";
            $objects[$contentId] = '<< /Length '.strlen($stream)." >>\nstream\n{$stream}\nendstream";
            $kids[] = "{$pageId} 0 R";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $id => $body) {
            $offsets[$id] = strlen($pdf);
            $pdf .= "{$id} 0 obj\n{$body}\nendobj\n";
        }
        $xref = strlen($pdf);
        $count = count($objects) + 1;
        $pdf .= "xref\n0 {$count}\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }

        return $pdf."trailer\n<< /Size {$count} /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private function toLatin(string $line): string
    {
        $line = strtr($line, [
            'ą' => 'a', 'ć' => 'c', 'ę' => 'e', 'ł' => 'l', 'ń' => 'n', 'ó' => 'o', 'ś' => 's', 'ź' => 'z', 'ż' => 'z',
            'Ą' => 'A', 'Ć' => 'C', 'Ę' => 'E', 'Ł' => 'L', 'Ń' => 'N', 'Ó' => 'O', 'Ś' => 'S', 'Ź' => 'Z', 'Ż' => 'Z',
            '–' => '-', '—' => '-', '„' => '"', '”' => '"', '…' => '...',
        ]);

        return preg_replace('/[^\x20-\x7E]/', '?', $line);
    }
}
