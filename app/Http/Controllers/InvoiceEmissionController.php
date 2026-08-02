<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Factureaza\FactureazaClient;
use App\Services\Factureaza\FactureazaException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InvoiceEmissionController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);

        if (! in_array($invoice->status, ['factureaza_draft', 'emitted'], true) || blank($invoice->factureaza_invoice_id)) {
            return redirect()->route('invoices.index')->with('error', 'Only a Facturează draft or an emitted invoice awaiting SPV can use this action.');
        }

        $client = new FactureazaClient;

        if ($invoice->status === 'factureaza_draft') {
            if ($invoice->annex_enabled && ! $request->boolean('confirm_annex')) {
                return redirect()->route('invoices.annex.review', $invoice)->with(
                    'error',
                    'Review the annex preview and confirm it before issuing the invoice.',
                );
            }

            if ($invoice->annex_enabled && empty($invoice->annex_tasks)) {
                return redirect()->route('invoices.annex.review', $invoice)->with(
                    'error',
                    'The annex must contain at least one task before issuing the invoice.',
                );
            }

            if ($invoice->annex_enabled && config('annex.signature.required') && $invoice->annex_signature_status !== 'verified') {
                return redirect()->route('invoices.annex.review', $invoice)->with(
                    'error',
                    'Upload and verify the DigiSign-qualified signed annex PDF before issuing the invoice.',
                );
            }

            if ($invoice->annex_enabled) {
                $invoice->update(['annex_reviewed_at' => now()]);
            }

            try {
                $result = $client->emitInvoice($invoice);

                if (($result['documentState'] ?? null) !== 'open') {
                    throw new FactureazaException('Facturează did not confirm that the invoice was emitted.');
                }

                $invoice->update([
                    'status' => 'emitted',
                    'emitted_at' => now(),
                    'submission_error' => null,
                ]);
            } catch (FactureazaException $exception) {
                $invoice->update(['submission_error' => $exception->getMessage()]);

                return redirect()->route('invoices.index')->with('error', $exception->getMessage());
            }
        }

        try {
            $submission = $client->submitInvoiceToSpv($invoice);
        } catch (FactureazaException $exception) {
            $invoice->update(['submission_error' => $exception->getMessage()]);

            return redirect()->route('invoices.index')->with(
                'error',
                'The invoice was emitted, but SPV submission failed: '.$exception->getMessage().' You can retry SPV submission.',
            );
        }

        $invoice->update([
            'status' => 'spv_submitted',
            'spv_transaction' => $submission['efacturaTransaction'],
            'spv_status' => $submission['status'] ?? null,
            'spv_submission_index' => $submission['submissionIndex'] ?? null,
            'spv_submitted_at' => now(),
            'submission_error' => null,
        ]);

        return redirect()->route('invoices.index')->with(
            'success',
            'Invoice emitted in Facturează and submitted to SPV. ANAF processing continues asynchronously.',
        );
    }
}
