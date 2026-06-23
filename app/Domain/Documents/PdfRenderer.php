<?php

namespace App\Domain\Documents;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Renders HTML / Blade views to PDF bytes. The single seam for PDF generation —
 * swap the underlying engine here without touching callers (payslips, statements).
 */
class PdfRenderer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function renderView(string $view, array $data = []): string
    {
        return Pdf::loadView($view, $data)->output();
    }

    public function renderHtml(string $html): string
    {
        return Pdf::loadHTML($html)->output();
    }
}
