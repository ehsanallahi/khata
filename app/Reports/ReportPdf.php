<?php

declare(strict_types=1);

namespace App\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * Renders a report Blade view to a downloadable PDF (FR-7.6).
 */
final class ReportPdf
{
    /**
     * @param  array<string, mixed>  $data
     */
    public static function download(string $view, array $data, string $filename, bool $landscape = false): Response
    {
        return Pdf::loadView($view, $data)
            ->setPaper('a4', $landscape ? 'landscape' : 'portrait')
            ->download($filename);
    }
}
