<?php

namespace App\Services;

use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Response;
use Illuminate\View\View;

final class PdfService
{
    /**
     * Génère un PDF à partir d'une vue Blade (format A4 par défaut).
     */
    public function depuisVue(View $vue, string $nomFichier, string $orientation = 'portrait'): Response
    {
        $options = new Options([
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'defaultFont' => 'DejaVu Sans',
        ]);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($vue->render());
        $dompdf->setPaper('a4', $orientation);
        $dompdf->render();

        return response()->make(
            $dompdf->output(),
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"{$nomFichier}\"",
            ],
        );
    }
}
