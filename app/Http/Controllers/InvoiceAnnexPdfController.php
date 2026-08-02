<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InvoiceAnnexPdfController extends Controller
{
    private const TEMPLATE_VERSION = 2;

    public function __invoke(Request $request, Invoice $invoice): StreamedResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);
        abort_unless($invoice->annex_enabled, 404);
        $invoice->load('company');

        $disk = Storage::disk('local');
        $path = $invoice->annex_unsigned_pdf_path;
        $expectedPath = 'annexes/'.$request->user()->id.'/unsigned/invoice-'.$invoice->id.'-annex-v'.self::TEMPLATE_VERSION.'.pdf';
        $isMutable = in_array($invoice->status, ['draft', 'failed', 'factureaza_draft'], true);
        $hasOutdatedTemplate = filled($path) && $path !== $expectedPath && $isMutable;

        if (blank($path) || ! $disk->exists($path) || $hasOutdatedTemplate) {
            $outdatedPaths = $hasOutdatedTemplate
                ? array_filter([$invoice->annex_unsigned_pdf_path, $invoice->annex_signed_pdf_path])
                : [];
            $pdf = Pdf::loadView('invoices.annex-pdf', compact('invoice'))->setPaper('a4');
            $bytes = $pdf->output();
            $path = $expectedPath;
            $disk->put($path, $bytes);

            $updates = [
                'annex_unsigned_pdf_path' => $path,
                'annex_unsigned_pdf_hash' => hash('sha256', $bytes),
                'annex_signature_status' => $invoice->annex_signature_status ?: 'unsigned',
            ];

            if ($hasOutdatedTemplate) {
                $updates = [...$updates,
                    'annex_signed_pdf_path' => null,
                    'annex_signed_pdf_original_name' => null,
                    'annex_signature_status' => 'unsigned',
                    'annex_signature_provider' => null,
                    'annex_signer_name' => null,
                    'annex_signer_serial' => null,
                    'annex_certificate_issuer' => null,
                    'annex_certificate_valid_from' => null,
                    'annex_certificate_valid_to' => null,
                    'annex_signature_verified_at' => null,
                    'annex_signature_error' => null,
                ];
            }

            $invoice->update($updates);
            $disk->delete(array_diff($outdatedPaths, [$path]));
        }

        $safeAnnexNumber = str_replace(['/', '\\'], '-', $invoice->annex_number);

        return $disk->download($path, 'anexa-'.$safeAnnexNumber.'-pentru-semnare.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
