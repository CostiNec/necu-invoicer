<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AnnexTemplateController extends Controller
{
    public function edit(Request $request, Company $company): View
    {
        $this->ensureOwnership($request, $company);
        $company->load('annexTemplate');

        return view('annex-templates.edit', compact('company'));
    }

    public function update(Request $request, Company $company): RedirectResponse
    {
        $this->ensureOwnership($request, $company);

        $validated = $request->validate([
            'number_prefix' => ['required', 'string', 'max:30'],
            'contract_number' => ['nullable', 'string', 'max:100'],
            'contract_date' => ['nullable', 'date'],
            'provider_name' => ['required', 'string', 'max:255'],
            'beneficiary_name' => ['required', 'string', 'max:255'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:3650'],
            'copies' => ['required', 'integer', 'min:1', 'max:20'],
        ]);

        $company->annexTemplate()->updateOrCreate([], $validated);

        return redirect()->route('companies.index')->with('success', 'Annex template saved for '.$company->name.'.');
    }

    private function ensureOwnership(Request $request, Company $company): void
    {
        abort_unless($company->user_id === $request->user()->id, 404);
    }
}
