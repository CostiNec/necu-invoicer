<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceTemplateController extends Controller
{
    public function edit(Request $request, Company $company): View
    {
        $this->ensureOwnership($request, $company);
        $company->load('invoiceTemplate');
        $invoiceSeries = $request->user()->invoiceSeries()
            ->orderByDesc('year')
            ->orderBy('prefix')
            ->get();

        return view('templates.edit', compact('company', 'invoiceSeries'));
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $this->ensureOwnership($request, $company);

        $validated = $request->validate([
            'currency' => ['required', 'string', 'size:3'],
            'factureaza_series_id' => ['required', 'string', 'max:100'],
            'vat_type' => ['required', Rule::in(array_map('strval', range(1, 11)))],
            'description' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:30'],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'product_code' => ['nullable', 'string', 'max:100'],
            'due_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'upper_annotation' => ['nullable', 'string', 'max:5000'],
            'lower_annotation' => ['nullable', 'string', 'max:5000'],
        ]);

        $validated['currency'] = strtoupper($validated['currency']);
        $company->invoiceTemplate()->updateOrCreate([], $validated);

        return redirect()->route('companies.index')->with('success', 'Invoice template saved for '.$company->name.'.');
    }

    private function ensureOwnership(Request $request, Company $company): void
    {
        abort_unless($company->user_id === $request->user()->id, 404);
    }
}
