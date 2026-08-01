<x-layouts.app title="New invoice — {{ $company->name }}">
    @php($template = $company->invoiceTemplate)
    <section class="mx-auto max-w-4xl px-6 pb-24 pt-10 lg:px-8 lg:pt-16">
        <a href="{{ route('companies.index') }}" class="text-sm font-semibold text-slate-500 transition hover:text-slate-900">← Back to companies</a>
        <div class="mt-7 flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
            <div>
                <p class="text-sm font-semibold text-teal-700">New invoice</p>
                <h1 class="mt-2 text-4xl font-semibold tracking-tight">{{ $company->name }}</h1>
                <p class="mt-3 text-slate-500">Template applied. Add the amount, review anything you want, then submit.</p>
            </div>
            <span class="w-fit rounded-full bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600">Client ID {{ $company->factureaza_client_id }}</span>
        </div>

        @if ($errors->any())
            <div class="mt-7 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm text-rose-800">
                <ul class="list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" enctype="multipart/form-data" action="{{ route('companies.invoices.store', $company) }}" class="mt-9 space-y-7">
            @csrf
            <div class="rounded-[1.75rem] border-2 border-teal-200 bg-teal-50/60 p-7 shadow-lg shadow-teal-900/[0.04]">
                <label for="amount" class="text-sm font-semibold text-teal-900">Amount / unit price</label>
                <div class="mt-3 flex items-center gap-3">
                    <input id="amount" name="amount" type="number" min="0" step="0.01" value="{{ old('amount') }}" required autofocus class="min-w-0 flex-1 rounded-2xl border border-teal-200 bg-white px-5 py-4 text-2xl font-semibold outline-none focus:border-teal-500" placeholder="0.00">
                    <span class="text-lg font-semibold text-teal-900">{{ old('currency', $template->currency) }}</span>
                </div>
                <p class="mt-3 text-xs text-teal-700">With quantity {{ old('quantity', $template->quantity) }}, this is the price sent for the single invoice line.</p>
            </div>

            <div class="rounded-[1.75rem] border border-slate-100 bg-white p-7 shadow-lg shadow-slate-900/[0.04]">
                <div class="flex items-center justify-between">
                    <h2 class="font-semibold">Invoice details</h2>
                    <span class="text-xs font-medium text-slate-400">Everything is editable</span>
                </div>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="document_date" class="text-sm font-semibold text-slate-700">Invoice date</label>
                        <input id="document_date" name="document_date" type="date" value="{{ old('document_date', $documentDate) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="factureaza_series_id" class="text-sm font-semibold text-slate-700">Invoice series</label>
                        @if ($invoiceSeries->isNotEmpty())
                            <select id="factureaza_series_id" name="factureaza_series_id" required class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-teal-500">
                                <option value="" disabled @selected(blank(old('factureaza_series_id', $defaultSeriesId)))>Choose a series for the invoice year</option>
                                @foreach ($invoiceSeries as $series)
                                    <option value="{{ $series->factureaza_series_id }}" data-year="{{ $series->year }}" data-prefix="{{ $series->prefix }}" @selected(old('factureaza_series_id', $defaultSeriesId) === $series->factureaza_series_id)>{{ $series->label() }}</option>
                                @endforeach
                            </select>
                            <p id="series-year-help" class="mt-2 text-xs text-slate-400">Only series matching the invoice year are available.</p>
                        @else
                            <input id="factureaza_series_id" name="factureaza_series_id" value="{{ old('factureaza_series_id', $template->factureaza_series_id) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                            <p class="mt-2 text-xs text-amber-600">Sync from Facturează to validate the series year automatically.</p>
                        @endif
                    </div>
                    <div>
                        <label for="currency" class="text-sm font-semibold text-slate-700">Currency</label>
                        <input id="currency" name="currency" value="{{ old('currency', $template->currency) }}" maxlength="3" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm uppercase outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="due_days" class="text-sm font-semibold text-slate-700">Payment due in days</label>
                        <input id="due_days" name="due_days" type="number" min="0" value="{{ old('due_days', $template->due_days) }}" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="vat_type" class="text-sm font-semibold text-slate-700">VAT mode</label>
                        <select id="vat_type" name="vat_type" class="mt-2 w-full rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm outline-none focus:border-teal-500">
                            @foreach ([1 => 'Without VAT', 2 => 'Standard VAT', 3 => 'VAT included', 4 => 'Exempt with deduction', 5 => 'Exempt without deduction', 6 => 'Reverse charge', 7 => 'Outside taxable base', 8 => 'Margin · travel', 9 => 'Margin · second-hand', 10 => 'Margin · art', 11 => 'Margin · collectibles'] as $value => $label)
                                <option value="{{ $value }}" @selected(old('vat_type', $template->vat_type) == $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="vat_rate" class="text-sm font-semibold text-slate-700">VAT rate (%)</label>
                        <input id="vat_rate" name="vat_rate" type="number" min="0" max="100" step="0.01" value="{{ old('vat_rate', $template->vat_rate) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                </div>
            </div>

            <div class="rounded-[1.75rem] border border-slate-100 bg-white p-7 shadow-lg shadow-slate-900/[0.04]">
                <h2 class="font-semibold">Invoice line</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="description" class="text-sm font-semibold text-slate-700">Description</label>
                        <input id="description" name="description" value="{{ old('description', $template->description) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="unit" class="text-sm font-semibold text-slate-700">Unit</label>
                        <input id="unit" name="unit" value="{{ old('unit', $template->unit) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                    <div>
                        <label for="quantity" class="text-sm font-semibold text-slate-700">Quantity</label>
                        <input id="quantity" name="quantity" type="number" min="0.001" step="0.001" value="{{ old('quantity', $template->quantity) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="product_code" class="text-sm font-semibold text-slate-700">Product code <span class="font-normal text-slate-400">optional</span></label>
                        <input id="product_code" name="product_code" value="{{ old('product_code', $template->product_code) }}" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">
                    </div>
                </div>
            </div>

            <div class="rounded-[1.75rem] border border-slate-100 bg-white p-7 shadow-lg shadow-slate-900/[0.04]">
                <h2 class="font-semibold">Notes</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div><label for="upper_annotation" class="text-sm font-semibold text-slate-700">Header note</label><textarea id="upper_annotation" name="upper_annotation" rows="4" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">{{ old('upper_annotation', $template->upper_annotation) }}</textarea></div>
                    <div><label for="lower_annotation" class="text-sm font-semibold text-slate-700">Footer note</label><textarea id="lower_annotation" name="lower_annotation" rows="4" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-teal-500">{{ old('lower_annotation', $template->lower_annotation) }}</textarea></div>
                </div>
            </div>

            <div class="rounded-[1.75rem] border border-amber-200 bg-amber-50/70 p-7">
                <div class="grid gap-6 sm:grid-cols-2">
                    <div>
                        <label for="annex" class="text-sm font-semibold text-amber-950">Annex <span class="font-normal text-amber-700">optional</span></label>
                        <input id="annex" name="annex" type="file" accept=".pdf,.doc,.docx,.xls,.xlsx" class="mt-3 block w-full text-sm text-amber-900 file:mr-4 file:rounded-full file:border-0 file:bg-white file:px-4 file:py-2 file:text-xs file:font-semibold">
                        <p class="mt-2 text-xs leading-5 text-amber-700">Stored privately with the local invoice. Facturează attachment delivery will be added in the annex phase.</p>
                    </div>
                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl bg-white/70 p-4">
                        <input name="send_email_requested" value="1" type="checkbox" @checked(old('send_email_requested')) class="mt-1 size-4 rounded border-amber-300 text-teal-600">
                        <span><span class="block text-sm font-semibold text-amber-950">Send invoice by email</span><span class="mt-1 block text-xs leading-5 text-amber-700">The preference is saved now. Actual email delivery will be enabled in the email phase.</span></span>
                    </label>
                </div>
            </div>

            <div class="flex flex-col-reverse justify-end gap-3 sm:flex-row">
                <button name="action" value="draft" class="rounded-full border border-slate-200 bg-white px-6 py-3 text-sm font-semibold text-slate-700">Save local draft</button>
                <button name="action" value="submit" class="rounded-full bg-slate-950 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-slate-950/10">Create draft in Facturează</button>
            </div>
        </form>
    </section>

    @if ($invoiceSeries->isNotEmpty())
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const dateInput = document.getElementById('document_date');
                const seriesSelect = document.getElementById('factureaza_series_id');
                const help = document.getElementById('series-year-help');

                const alignSeriesWithDate = () => {
                    const year = dateInput.value.slice(0, 4);
                    const current = seriesSelect.options[seriesSelect.selectedIndex];
                    const currentPrefix = current?.dataset.prefix;
                    const options = Array.from(seriesSelect.options).filter(option => option.value);

                    options.forEach(option => {
                        option.disabled = Boolean(year && option.dataset.year && option.dataset.year !== year);
                    });

                    if (current?.value && current.dataset.year && current.dataset.year !== year) {
                        const replacement = options.find(option => option.dataset.year === year && option.dataset.prefix === currentPrefix);
                        seriesSelect.value = replacement?.value ?? '';
                    }

                    help.textContent = year
                        ? `Showing invoice series for ${year}. Changing the date keeps the same series prefix when available.`
                        : 'Choose an invoice date to filter available series.';
                };

                dateInput.addEventListener('change', alignSeriesWithDate);
                alignSeriesWithDate();
            });
        </script>
    @endif
</x-layouts.app>
