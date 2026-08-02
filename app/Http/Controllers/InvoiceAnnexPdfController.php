<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Annexes\AnnexPdfGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceAnnexPdfController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice, AnnexPdfGenerator $generator): StreamedResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);
        abort_unless($invoice->annex_enabled, 404);
        $path = $generator->ensureGenerated($invoice, $request->user()->id);

        $safeAnnexNumber = str_replace(['/', '\\'], '-', $invoice->annex_number);

        return Storage::disk('local')->download($path, 'anexa-'.$safeAnnexNumber.'-pentru-semnare.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
