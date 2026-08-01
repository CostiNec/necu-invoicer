<?php

namespace App\Http\Controllers;

use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'factureaza_client_id' => [
                'required',
                'string',
                'max:100',
                Rule::unique('companies')->where('user_id', $request->user()->id),
            ],
        ]);

        $request->user()->companies()->create($validated);

        return redirect()->route('companies.index')->with('success', 'Company added. Create its invoice template next.');
    }

    public function destroy(Request $request, Company $company): RedirectResponse
    {
        $this->ensureOwnership($request, $company);
        $company->delete();

        return redirect()->route('companies.index')->with('success', 'Company and its local invoice data were deleted.');
    }

    private function ensureOwnership(Request $request, Company $company): void
    {
        abort_unless($company->user_id === $request->user()->id, 404);
    }
}
