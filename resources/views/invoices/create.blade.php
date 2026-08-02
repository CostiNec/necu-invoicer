<x-layouts.app title="New invoice — {{ $company->name }}">
    @php
        $template = $company->invoiceTemplate;
        $annexTemplate = $company->annexTemplate;
        $annexTasks = old('annex_tasks', ['']);
    @endphp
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
                            @foreach ([1 => 'Standard VAT', 2 => 'Without VAT', 3 => 'VAT included', 4 => 'Exempt with deduction', 5 => 'Exempt without deduction', 6 => 'Reverse charge', 7 => 'Outside taxable base', 8 => 'Margin · travel', 9 => 'Margin · second-hand', 10 => 'Margin · art', 11 => 'Margin · collectibles'] as $value => $label)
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
                @if ($annexTemplate)
                    <label class="flex cursor-pointer items-start gap-3 rounded-2xl bg-white/75 p-4">
                        <input id="annex_enabled" name="annex_enabled" value="1" type="checkbox" @checked(old('annex_enabled', true)) class="mt-1 size-4 rounded border-amber-300 text-amber-600">
                        <span>
                            <span class="block text-sm font-semibold text-amber-950">Include the generated annex</span>
                            <span class="mt-1 block text-xs leading-5 text-amber-700">The {{ $company->name }} annex template is applied now. You will preview it before issuing the invoice.</span>
                        </span>
                    </label>

                    <div id="annex-fields" class="mt-6">
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="annex_number" class="text-sm font-semibold text-amber-950">Annex number</label>
                                <input id="annex_number" name="annex_number" value="{{ old('annex_number', $defaultAnnexNumber) }}" class="mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                            </div>
                            <div>
                                <label for="annex_date" class="text-sm font-semibold text-amber-950">Annex date</label>
                                <input id="annex_date" name="annex_date" type="date" value="{{ old('annex_date', $documentDate) }}" class="mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                            </div>
                        </div>

                        <div class="mt-6 flex items-center justify-between gap-4">
                            <div>
                                <p class="text-sm font-semibold text-amber-950">Tasks completed</p>
                                <p class="mt-1 text-xs text-amber-700">Add the tasks completed for this invoice. They are not saved to the company template.</p>
                            </div>
                            <div class="flex shrink-0 gap-2">
                                <input id="annex-task-import-file" type="file" accept=".json,.csv,.xls,.xlsx" class="hidden">
                                <button id="paste-annex-tasks" type="button" class="rounded-full border border-amber-200 bg-white px-4 py-2 text-xs font-semibold text-amber-900 shadow-sm">Paste JSON</button>
                                <button id="import-annex-tasks" type="button" class="rounded-full border border-amber-200 bg-white px-4 py-2 text-xs font-semibold text-amber-900 shadow-sm">Import file</button>
                                <button id="add-annex-task" type="button" class="rounded-full bg-white px-4 py-2 text-xs font-semibold text-amber-900 shadow-sm">+ Add task</button>
                            </div>
                        </div>
                        <p id="annex-task-import-status" class="mt-3 hidden rounded-xl px-4 py-3 text-xs"></p>
                        <div id="annex-task-json-panel" class="mt-4 hidden rounded-2xl border border-amber-200 bg-white/80 p-4">
                            <label for="annex-task-json" class="text-xs font-semibold text-amber-950">Paste task JSON</label>
                            <textarea id="annex-task-json" rows="7" spellcheck="false" class="mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 font-mono text-xs leading-5 outline-none focus:border-amber-500" placeholder='["First completed task", "Second completed task"]'></textarea>
                            <div class="mt-3 flex justify-end gap-2">
                                <button id="cancel-annex-task-json" type="button" class="rounded-full px-4 py-2 text-xs font-semibold text-amber-800">Cancel</button>
                                <button id="submit-annex-task-json" type="button" class="rounded-full bg-amber-900 px-4 py-2 text-xs font-semibold text-white">Import JSON</button>
                            </div>
                        </div>
                        <p class="mt-3 text-xs leading-5 text-amber-700">JSON array or a CSV/Excel sheet with one task per row. Headers such as task, description, or activitate are optional.</p>
                        <div id="annex-task-list" class="mt-4 space-y-3">
                            @foreach ($annexTasks as $task)
                                <div class="annex-task-row flex items-center gap-3">
                                    <input name="annex_tasks[]" value="{{ $task }}" maxlength="500" class="min-w-0 flex-1 rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500" placeholder="Describe a completed task">
                                    <button type="button" class="remove-annex-task rounded-full px-3 py-2 text-sm font-semibold text-amber-700 hover:bg-white">Remove</button>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @else
                    <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                        <div>
                            <p class="text-sm font-semibold text-amber-950">No annex template yet</p>
                            <p class="mt-1 text-xs leading-5 text-amber-700">Create a company annex template to prefill contract data, payment terms, and signing parties.</p>
                        </div>
                        <a href="{{ route('companies.annex-template.edit', $company) }}" class="w-fit shrink-0 rounded-full bg-white px-4 py-2 text-xs font-semibold text-amber-900 shadow-sm">Create annex template</a>
                    </div>
                @endif

                <div class="mt-6 grid gap-5 border-t border-amber-200 pt-6 sm:grid-cols-2">
                    <div>
                        <label for="annex" class="text-sm font-semibold text-amber-950">Additional attachment <span class="font-normal text-amber-700">optional</span></label>
                        <input id="annex" name="annex" type="file" accept=".pdf,.doc,.docx,.xls,.xlsx" class="mt-3 block w-full text-sm text-amber-900 file:mr-4 file:rounded-full file:border-0 file:bg-white file:px-4 file:py-2 file:text-xs file:font-semibold">
                        <p class="mt-2 text-xs leading-5 text-amber-700">Stored privately alongside the generated annex.</p>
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

    @if ($annexTemplate)
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const enabled = document.getElementById('annex_enabled');
                const fields = document.getElementById('annex-fields');
                const list = document.getElementById('annex-task-list');
                const invoiceDate = document.getElementById('document_date');
                const annexDate = document.getElementById('annex_date');
                const annexNumber = document.getElementById('annex_number');
                const importButton = document.getElementById('import-annex-tasks');
                const importFile = document.getElementById('annex-task-import-file');
                const importStatus = document.getElementById('annex-task-import-status');
                const pasteButton = document.getElementById('paste-annex-tasks');
                const jsonPanel = document.getElementById('annex-task-json-panel');
                const jsonInput = document.getElementById('annex-task-json');
                const jsonSubmit = document.getElementById('submit-annex-task-json');
                const jsonCancel = document.getElementById('cancel-annex-task-json');

                const appendTask = (task = '') => {
                    const row = document.createElement('div');
                    const input = document.createElement('input');
                    const remove = document.createElement('button');

                    row.className = 'annex-task-row flex items-center gap-3';
                    input.name = 'annex_tasks[]';
                    input.required = enabled.checked;
                    input.maxLength = 500;
                    input.value = task;
                    input.className = 'min-w-0 flex-1 rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500';
                    input.placeholder = 'Describe a completed task';
                    remove.type = 'button';
                    remove.className = 'remove-annex-task rounded-full px-3 py-2 text-sm font-semibold text-amber-700 hover:bg-white';
                    remove.textContent = 'Remove';
                    row.append(input, remove);
                    list.appendChild(row);
                    bindRemoveButtons();

                    return input;
                };

                const showImportStatus = (message, error = false) => {
                    importStatus.textContent = message;
                    importStatus.className = `mt-3 rounded-xl px-4 py-3 text-xs ${error ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'}`;
                };

                const applyImportedTasks = (result) => {
                    list.replaceChildren();
                    result.tasks.forEach((task) => appendTask(task));
                    showImportStatus(`${result.count} ${result.count === 1 ? 'task' : 'tasks'} imported. Review them before creating the invoice.`);
                };

                const importTasks = async (body) => {
                    const response = await fetch(@js(route('companies.annex-tasks.import', $company)), {
                        method: 'POST',
                        headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token())},
                        body,
                    });
                    const result = await response.json();

                    if (!response.ok) {
                        throw new Error(result.errors?.tasks_file?.[0] ?? result.errors?.tasks_json?.[0] ?? result.message ?? 'The tasks could not be imported.');
                    }

                    applyImportedTasks(result);
                };

                const refreshEnabledState = () => {
                    fields.classList.toggle('hidden', !enabled.checked);
                    fields.querySelectorAll('input[name]').forEach((input) => input.required = enabled.checked);
                };

                const bindRemoveButtons = () => {
                    list.querySelectorAll('.remove-annex-task').forEach((button) => {
                        button.onclick = () => {
                            if (list.querySelectorAll('.annex-task-row').length > 1) {
                                button.closest('.annex-task-row').remove();
                            }
                        };
                    });
                };

                document.getElementById('add-annex-task').addEventListener('click', () => {
                    appendTask().focus();
                });

                importButton.addEventListener('click', () => importFile.click());
                importFile.addEventListener('change', async () => {
                    const file = importFile.files[0];
                    if (!file) return;

                    importButton.disabled = true;
                    importButton.textContent = 'Importing…';
                    const body = new FormData();
                    body.append('tasks_file', file);

                    try {
                        await importTasks(body);
                    } catch (error) {
                        showImportStatus(error.message || 'The tasks could not be imported.', true);
                    } finally {
                        importButton.disabled = false;
                        importButton.textContent = 'Import file';
                        importFile.value = '';
                    }
                });

                pasteButton.addEventListener('click', () => {
                    jsonPanel.classList.remove('hidden');
                    jsonInput.focus();
                });
                jsonCancel.addEventListener('click', () => {
                    jsonPanel.classList.add('hidden');
                    jsonInput.value = '';
                });
                jsonSubmit.addEventListener('click', async () => {
                    if (!jsonInput.value.trim()) {
                        showImportStatus('Paste a JSON array before importing.', true);
                        jsonInput.focus();
                        return;
                    }

                    jsonSubmit.disabled = true;
                    jsonSubmit.textContent = 'Importing…';
                    const body = new FormData();
                    body.append('tasks_json', jsonInput.value);

                    try {
                        await importTasks(body);
                        jsonPanel.classList.add('hidden');
                        jsonInput.value = '';
                    } catch (error) {
                        showImportStatus(error.message || 'The JSON tasks could not be imported.', true);
                    } finally {
                        jsonSubmit.disabled = false;
                        jsonSubmit.textContent = 'Import JSON';
                    }
                });

                enabled.addEventListener('change', refreshEnabledState);
                invoiceDate.addEventListener('change', () => {
                    const previousYear = annexDate.value.slice(0, 4);
                    annexDate.value = invoiceDate.value;
                    const nextYear = invoiceDate.value.slice(0, 4);
                    if (previousYear && nextYear && annexNumber.value.endsWith(`/${previousYear}`)) {
                        annexNumber.value = annexNumber.value.replace(new RegExp(`/${previousYear}$`), `/${nextYear}`);
                    }
                });

                bindRemoveButtons();
                refreshEnabledState();
            });
        </script>
    @endif
</x-layouts.app>
