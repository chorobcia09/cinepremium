<?php

namespace App\Integrations\Dompdf;

use App\Contracts\PdfRenderer;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;

/**
 * Produkcyjny sterownik PDF (NFR-ROZ-01): renderuje widok Blade biblioteką dompdf.
 * Czcionka DejaVu Sans (dołączona do dompdf) obsługuje polskie znaki. Zasoby zdalne są wyłączone:
 * obrazy (kod QR, plakat) przekazujemy jako data URI.
 */
class DompdfRenderer implements PdfRenderer
{
    public function renderView(string $view, array $data = []): string
    {
        $html = View::make($view, $data)->render();

        $options = new Options;
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isRemoteEnabled', false);
        $options->set('isPhpEnabled', false);
        $options->set('isHtml5ParserEnabled', true);
        $options->set('dpi', 96);
        // zapis podręczny poza katalogiem vendor (w kontenerze vendor jest tylko do odczytu dla serwera WWW)
        $cache = storage_path('app/dompdf');
        File::ensureDirectoryExists($cache);
        $options->set('tempDir', $cache);
        $options->set('fontCache', $cache);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }
}
