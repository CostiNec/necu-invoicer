<?php

namespace App\Services\Annexes;

use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class AnnexPdfGenerator
{
    private const TEMPLATE_VERSION = 2;

    public function ensureGenerated(Invoice $invoice, int $userId): string
    {
        $invoice->loadMissing('company');
        $disk = Storage::disk('local');
        $path = $invoice->annex_unsigned_pdf_path;
        $expectedPath = 'annexes/'.$userId.'/unsigned/invoice-'.$invoice->id.'-annex-v'.self::TEMPLATE_VERSION.'.pdf';
        $isMutable = in_array($invoice->status, ['draft', 'failed', 'factureaza_draft'], true);
        $hasOutdatedTemplate = filled($path) && $path !== $expectedPath && $isMutable;

        if (blank($path) || ! $disk->exists($path) || $hasOutdatedTemplate) {
            $outdatedPaths = $hasOutdatedTemplate
                ? array_filter([$invoice->annex_unsigned_pdf_path, $invoice->annex_signed_pdf_path])
                : [];
            $bytes = Pdf::loadView('invoices.annex-pdf', compact('invoice'))->setPaper('a4')->output();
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

        return $path;
    }
}
