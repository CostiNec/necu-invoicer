<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class InvoiceAnnexController extends Controller
{
    public function show(Request $request, Invoice $invoice): View
    {
        $this->ensureOwnership($request, $invoice);
        $invoice->load('company');
        $invoiceSeries = $request->user()->invoiceSeries()
            ->orderByDesc('year')
            ->orderBy('prefix')
            ->get();

        return view('invoices.annex-review', compact('invoice', 'invoiceSeries'));
    }

    public function update(Request $request, Invoice $invoice): RedirectResponse
    {
        $this->ensureOwnership($request, $invoice);

        if (! in_array($invoice->status, ['draft', 'failed', 'factureaza_draft'], true)) {
            return redirect()->route('invoices.index')->with('error', 'An emitted invoice annex can no longer be edited.');
        }

        $validated = $request->validate([
            'annex_enabled' => ['nullable', 'boolean'],
            'annex_number' => ['required_if:annex_enabled,1', 'nullable', 'string', 'max:100'],
            'annex_date' => ['required_if:annex_enabled,1', 'nullable', 'date'],
            'annex_tasks' => ['required_if:annex_enabled,1', 'nullable', 'array', 'min:1', 'max:'.config('annex.task_import.max_tasks')],
            'annex_tasks.*' => ['required', 'string', 'max:500'],
            'contract_number' => ['nullable', 'string', 'max:100'],
            'contract_date' => ['nullable', 'date'],
            'provider_name' => ['required_if:annex_enabled,1', 'nullable', 'string', 'max:255'],
            'beneficiary_name' => ['required_if:annex_enabled,1', 'nullable', 'string', 'max:255'],
            'payment_terms_days' => ['required_if:annex_enabled,1', 'nullable', 'integer', 'min:0', 'max:3650'],
            'copies' => ['required_if:annex_enabled,1', 'nullable', 'integer', 'min:1', 'max:20'],
        ]);

        $enabled = $request->boolean('annex_enabled');
        $tasks = $enabled
            ? collect($validated['annex_tasks'] ?? [])->map(fn (string $task): string => trim($task))->filter()->values()->all()
            : null;
        $filesToDelete = array_filter([
            $invoice->annex_unsigned_pdf_path,
            $invoice->annex_signed_pdf_path,
        ]);

        $invoice->update([
            'annex_enabled' => $enabled,
            'annex_number' => $enabled ? $validated['annex_number'] : null,
            'annex_date' => $enabled ? $validated['annex_date'] : null,
            'annex_tasks' => $tasks,
            'annex_template_snapshot' => $enabled ? [
                'contract_number' => $validated['contract_number'] ?? null,
                'contract_date' => $validated['contract_date'] ?? null,
                'provider_name' => $validated['provider_name'],
                'beneficiary_name' => $validated['beneficiary_name'],
                'payment_terms_days' => (int) $validated['payment_terms_days'],
                'copies' => (int) $validated['copies'],
            ] : null,
            'annex_reviewed_at' => null,
            'annex_unsigned_pdf_path' => null,
            'annex_unsigned_pdf_hash' => null,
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
        ]);

        Storage::disk('local')->delete($filesToDelete);

        return redirect()->route('invoices.annex.review', $invoice)->with('success', 'Annex changes saved. Review the preview before issuing.');
    }

    private function ensureOwnership(Request $request, Invoice $invoice): void
    {
        abort_unless($invoice->user_id === $request->user()->id, 404);
    }
}
