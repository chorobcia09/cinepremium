<?php

namespace App\Contracts;

/**
 * Adapter generatora PDF (NFR-ROZ-01): renderuje widok Blade do dokumentu PDF.
 * Używany przez bilety PDF (FR-TCK-06) i eksport danych RODO (FR-AUTH-13).
 */
interface PdfRenderer
{
    /**
     * @param  array<string, mixed>  $data
     * @return string zawartość binarna PDF
     */
    public function renderView(string $view, array $data = []): string;
}
