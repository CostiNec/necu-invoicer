<x-layouts.app title="Invoice template — {{ $company->name }}">
    @php($template = $company->invoiceTemplate)
    <section class="mx-auto max-w-4xl px-6 pb-24 pt-10 lg:px-8 lg:pt-16">
        <a href="{{ route('companies.index') }}" class="text-sm font-semibold text-slate-500 transition hover:text-slate-900">← Back to companies</a>
        <div class="mt-7">
            <p class="text-sm font-semibold text-teal-700">Company template</p>
            <h1 class="mt-2 text-4xl font-semibold tracking-tight">{{ $company->name }}</h1>
            <p class="mt-3 text-slate-500">These values mirror Facturează's <code>createInvoice</code> inputs and prefill every new invoice.</p>
        </div>

        @if ($errors->any())
            <div class="mt-7 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm text-rose-800">
                <ul class="list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('companies.template.update', $company) }}" class="mt-9 space-y-7">
            @csrf
            @method('PUT')

            <div class="rounded-[1.75rem] border border-slate-100 bg-white p-7 shadow-lg shadow-slate-900/[0.04]">
                <h2 class="font-semibold">Document defaults</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="factureaza_series_id" class="text-sm font-semibold text-slate-700">Facturează series ID</label>
                        <input id="factureaza_series_id" name="factureaza_series_id" list="factureaza-series-options" value="{{ old('factureaza_series_id', $template?->factureaza_series_id) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500" placeholder="Choose a synced series">
                        <datalist id="factureaza-series-options">
                            @foreach ($invoiceSeries as $series)
                                <option value="{{ $series->factureaza_series_id }}">{{ $series->label() }}</option>
                            @endforeach
                        </datalist>
                        <p class="mt-2 text-xs text-slate-400">{{ $invoiceSeries->isEmpty() ? 'Sync from Facturează to download available series, or enter an ID manually.' : 'Choose the preferred series. New invoices use the same prefix for their document year when available.' }}</p>
                    </div>
                    <div>
                        <label for="currency" class="text-sm font-semibold text-slate-700">Currency</label>
                        <input id="currency" name="currency" value="{{ old('currency', $template?->currency ?? 'RON') }}" required maxlength="3" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm uppercase outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="vat_type" class="text-sm font-semibold text-slate-700">VAT mode</label>
                        <select id="vat_type" name="vat_type" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-teal-500">
                            @foreach ([1 => 'Standard VAT', 2 => 'Without VAT', 3 => 'VAT included', 4 => 'Exempt with deduction', 5 => 'Exempt without deduction', 6 => 'Reverse charge', 7 => 'Outside taxable base', 8 => 'Margin · travel', 9 => 'Margin · second-hand', 10 => 'Margin · art', 11 => 'Margin · collectibles'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('vat_type', $template?->vat_type ?? '1') == $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="due_days" class="text-sm font-semibold text-slate-700">Payment due in days</label>
                        <input id="due_days" name="due_days" type="number" min="0" value="{{ old('due_days', $template?->due_days) }}" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500" placeholder="30">
                    </div>
                </div>
            </div>

            <div class="rounded-[1.75rem] border border-slate-100 bg-white p-7 shadow-lg shadow-slate-900/[0.04]">
                <h2 class="font-semibold">Invoice line</h2>
                <p class="mt-1 text-sm text-slate-500">The amount is deliberately not stored in the template.</p>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="description" class="text-sm font-semibold text-slate-700">Description</label>
                        <input id="description" name="description" value="{{ old('description', $template?->description) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500" placeholder="Consulting services">
                    </div>
                    <div>
                        <label for="unit" class="text-sm font-semibold text-slate-700">Unit</label>
                        <input id="unit" name="unit" value="{{ old('unit', $template?->unit ?? 'buc') }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="quantity" class="text-sm font-semibold text-slate-700">Quantity</label>
                        <input id="quantity" name="quantity" type="number" min="0.001" step="0.001" value="{{ old('quantity', $template?->quantity ?? '1') }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="vat_rate" class="text-sm font-semibold text-slate-700">VAT rate (%)</label>
                        <input id="vat_rate" name="vat_rate" type="number" min="0" max="100" step="0.01" value="{{ old('vat_rate', $template?->vat_rate ?? '21') }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="product_code" class="text-sm font-semibold text-slate-700">Product code <span class="font-normal text-slate-400">optional</span></label>
                        <input id="product_code" name="product_code" value="{{ old('product_code', $template?->product_code) }}" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                </div>
            </div>

            <div class="rounded-[1.75rem] border border-slate-100 bg-white p-7 shadow-lg shadow-slate-900/[0.04]">
                <h2 class="font-semibold">Optional notes</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="upper_annotation" class="text-sm font-semibold text-slate-700">Header note</label>
                        <textarea id="upper_annotation" name="upper_annotation" rows="4" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">{{ old('upper_annotation', $template?->upper_annotation) }}</textarea>
                    </div>
                    <div>
                        <label for="lower_annotation" class="text-sm font-semibold text-slate-700">Footer note</label>
                        <textarea id="lower_annotation" name="lower_annotation" rows="4" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">{{ old('lower_annotation', $template?->lower_annotation) }}</textarea>
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <a href="{{ route('companies.index') }}" class="rounded-full px-5 py-3 text-sm font-semibold text-slate-600">Cancel</a>
                <button class="rounded-full bg-slate-950 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-slate-950/10">Save template</button>
            </div>
        </form>
    </section>
</x-layouts.app>
