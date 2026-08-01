<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Factureaza\FactureazaClient;
use App\Services\Factureaza\FactureazaException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function create(Request $request, Company $company): View|RedirectResponse
    {
        $this->ensureOwnership($request, $company);
        $company->load('invoiceTemplate');

        if (! $company->invoiceTemplate) {
            return redirect()
                ->route('companies.template.edit', $company)
                ->with('error', 'Create a template before preparing an invoice.');
        }

        $invoiceSeries = $request->user()->invoiceSeries()
            ->orderByDesc('year')
            ->orderBy('prefix')
            ->get();

        $documentDate = now()->format('Y-m-d');
        $defaultSeriesId = $this->resolveSeriesForDate(
            $request,
            $company->invoiceTemplate->factureaza_series_id,
            $documentDate,
        );

        return view('invoices.create', compact('company', 'invoiceSeries', 'documentDate', 'defaultSeriesId'));
    }

    public function store(Request $request, Company $company): RedirectResponse
    {
        $this->ensureOwnership($request, $company);
        $company->load('invoiceTemplate');
        abort_unless($company->invoiceTemplate, 422);

        $validated = $request->validate([
            'action' => ['required', Rule::in(['draft', 'submit'])],
            'document_date' => ['required', 'date'],
            'currency' => ['required', 'string', 'size:3'],
            'factureaza_series_id' => ['required', 'string', 'max:100'],
            'vat_type' => ['required', Rule::in(array_map('strval', range(1, 11)))],
            'description' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:30'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'amount' => ['required', 'numeric', 'min:0', 'max:999999999999.99'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'product_code' => ['nullable', 'string', 'max:100'],
            'due_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'upper_annotation' => ['nullable', 'string', 'max:5000'],
            'lower_annotation' => ['nullable', 'string', 'max:5000'],
            'annex' => ['nullable', 'file', 'mimes:pdf,doc,docx,xls,xlsx', 'max:10240'],
            'send_email_requested' => ['nullable', 'boolean'],
        ]);

        $requestedSeriesId = $validated['factureaza_series_id'];
        $resolvedSeriesId = $this->resolveSeriesForDate(
            $request,
            $requestedSeriesId,
            $validated['document_date'],
        );

        if ($resolvedSeriesId === null) {
            $selectedSeries = $request->user()->invoiceSeries()
                ->where('factureaza_series_id', $requestedSeriesId)
                ->first();
            $documentYear = Carbon::parse($validated['document_date'])->format('Y');

            throw ValidationException::withMessages([
                'factureaza_series_id' => 'The selected series'.($selectedSeries?->year ? ' is for '.$selectedSeries->year : '').'. Sync Facturează and choose a series for '.$documentYear.'.',
            ]);
        }

        $validated['factureaza_series_id'] = $resolvedSeriesId;
        $seriesAdjustment = $requestedSeriesId === $resolvedSeriesId
            ? ''
            : ' The series was automatically changed to match the invoice year.';

        $action = $validated['action'];
        unset($validated['action'], $validated['annex']);
        $validated['currency'] = strtoupper($validated['currency']);
        $validated['send_email_requested'] = $request->boolean('send_email_requested');
        $validated['invoice_template_id'] = $company->invoiceTemplate->id;
        $validated['status'] = 'draft';

        if ($request->hasFile('annex')) {
            $validated['annex_path'] = $request->file('annex')->store('annexes/'.$request->user()->id);
            $validated['annex_original_name'] = $request->file('annex')->getClientOriginalName();
        }

        $invoice = $request->user()->invoices()->make($validated);
        $invoice->company()->associate($company);
        $invoice->save();

        if ($action === 'draft') {
            return redirect()->route('invoices.index')->with('success', 'Invoice saved as a local draft.'.$seriesAdjustment);
        }

        try {
            $result = (new FactureazaClient)->createInvoice($invoice->load('company'));

            $invoice->update([
                'factureaza_invoice_id' => $result['id'],
                'status' => 'factureaza_draft',
                'submitted_at' => now(),
                'submission_error' => null,
            ]);
        } catch (FactureazaException $exception) {
            $invoice->update([
                'status' => 'failed',
                'submission_error' => $exception->getMessage(),
            ]);

            return redirect()->route('invoices.index')->with('error', $exception->getMessage());
        }

        $message = 'Draft created in Facturează (ID '.$invoice->factureaza_invoice_id.'). Review it, then use Emit + send to SPV.';
        $message .= $seriesAdjustment;

        if ($invoice->annex_path || $invoice->send_email_requested) {
            $message .= ' Annex/email preferences were saved locally and are not transmitted yet.';
        }

        return redirect()->route('invoices.index')->with('success', $message);
    }

    private function ensureOwnership(Request $request, Company $company): void
    {
        abort_unless($company->user_id === $request->user()->id, 404);
    }

    private function resolveSeriesForDate(Request $request, string $seriesId, string $documentDate): ?string
    {
        $selectedSeries = $request->user()->invoiceSeries()
            ->where('factureaza_series_id', $seriesId)
            ->first();

        if (! $selectedSeries || blank($selectedSeries->year)) {
            return $seriesId;
        }

        $documentYear = Carbon::parse($documentDate)->format('Y');

        if ($selectedSeries->year === $documentYear) {
            return $seriesId;
        }

        return $request->user()->invoiceSeries()
            ->where('prefix', $selectedSeries->prefix)
            ->where('year', $documentYear)
            ->first()
            ?->factureaza_series_id;
    }
}
