<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

class PdfDocument
{
    /** Call after gathering every model/aggregate in InventoryReadSnapshot; rendering never opens a transaction. */
    public static function response(Request $request, string $view, array $data, string $filename)
    {
        $pdf = Pdf::loadView($view, $data)->setPaper('a4', $data['options']['orientation'] ?? 'portrait');
        $response = $request->boolean('preview') ? $pdf->stream($filename) : $pdf->download($filename);
        return $response->header('Cache-Control', 'private, no-store')->header('X-Content-Type-Options', 'nosniff');
    }
}
