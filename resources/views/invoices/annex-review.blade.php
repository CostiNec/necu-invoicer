<x-layouts.app title="Review annex — {{ $invoice->company->name }}">
    @php
        $snapshot = $invoice->annex_template_snapshot ?? [];
        $tasks = old('annex_tasks', $invoice->annex_tasks ?? []);
        $editable = in_array($invoice->status, ['draft', 'failed', 'factureaza_draft'], true);
        $contractDate = old('contract_date', $snapshot['contract_date'] ?? null);
        $tariff = number_format($invoice->annexSubtotal(), 2, ',', '.');
        $tariffCurrency = $invoice->currency === 'RON' ? 'lei' : $invoice->currency;
        $signatureVerified = $invoice->annex_signature_status === 'verified';
        $signatureRequiredMissing = $invoice->annex_enabled && config('annex.signature.required') && ! $signatureVerified;
    @endphp

    <style>
        @media print {
            body * { visibility: hidden !important; }
            #annex-preview, #annex-preview * { visibility: visible !important; }
            #annex-preview { position: absolute; inset: 0; width: 100%; min-height: 0; border: 0; box-shadow: none; }
            @page { size: A4 portrait; margin: 22mm 24mm; }
        }
    </style>

    <section class="mx-auto max-w-7xl px-6 pb-24 pt-10 lg:px-8 lg:pt-16">
        <a href="{{ route('invoices.index') }}" class="text-sm font-semibold text-slate-500 transition hover:text-slate-900">← Back to invoices</a>

        <div class="mt-7 flex flex-col justify-between gap-5 sm:flex-row sm:items-end">
            <div>
                <p class="text-sm font-semibold text-amber-700">Final review</p>
                <h1 class="mt-2 text-4xl font-semibold tracking-tight">Invoice & annex</h1>
                <p class="mt-3 text-slate-500">{{ $invoice->company->name }} · {{ number_format((float) $invoice->amount, 2) }} {{ $invoice->currency }} · {{ $invoice->document_date->format('d M Y') }}</p>
            </div>
            <span class="w-fit rounded-full bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-700">{{ $invoice->status === 'factureaza_draft' ? 'Facturează draft — not issued' : ucfirst(str_replace('_', ' ', $invoice->status)) }}</span>
        </div>

        @if ($errors->any())
            <div class="mt-7 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm text-rose-800">
                <ul class="list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="mt-9 grid gap-8 xl:grid-cols-[420px_minmax(0,1fr)] xl:items-start">
            <div class="space-y-6 xl:sticky xl:top-6">
                <div class="rounded-[1.75rem] border border-slate-100 bg-white p-6 shadow-lg shadow-slate-900/[0.04]">
                    <p class="text-xs font-semibold uppercase tracking-[0.16em] text-slate-400">Invoice source</p>
                    <dl class="mt-5 space-y-4 text-sm">
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Facturează ID</dt><dd class="text-right font-semibold">{{ $invoice->factureaza_invoice_id ?? 'Local only' }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Description</dt><dd class="text-right font-semibold">{{ $invoice->description }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Quantity</dt><dd class="text-right font-semibold">{{ $invoice->quantity }}</dd></div>
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Tariff in annex</dt><dd class="text-right font-semibold">{{ $tariff }} {{ $tariffCurrency }}{{ (float) $invoice->vat_rate > 0 ? ' + TVA' : '' }}</dd></div>
                    </dl>
                </div>

                @if ($invoice->annex_enabled)
                    @if ($editable)
                        <form method="POST" action="{{ route('invoices.annex.update', $invoice) }}" @if ($signatureVerified) onsubmit="return confirm('Changing the annex will invalidate and remove the currently verified signed PDF. Continue?')" @endif class="rounded-[1.75rem] border border-amber-200 bg-amber-50/70 p-6">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="annex_enabled" value="1">

                            <div class="flex items-center justify-between gap-3">
                                <div>
                                    <h2 class="font-semibold text-amber-950">Edit this annex</h2>
                                    <p class="mt-1 text-xs leading-5 text-amber-700">Changes apply only to this invoice.</p>
                                </div>
                                <button id="add-review-task" type="button" class="shrink-0 rounded-full bg-white px-3 py-2 text-xs font-semibold text-amber-900 shadow-sm">+ Task</button>
                            </div>

                            <div class="mt-5 grid gap-4 sm:grid-cols-2 xl:grid-cols-1">
                                <div>
                                    <label for="annex_number" class="text-xs font-semibold text-amber-900">Annex number</label>
                                    <input id="annex_number" name="annex_number" value="{{ old('annex_number', $invoice->annex_number) }}" required class="annex-live-field mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                </div>
                                <div>
                                    <label for="annex_date" class="text-xs font-semibold text-amber-900">Annex date</label>
                                    <input id="annex_date" name="annex_date" type="date" value="{{ old('annex_date', $invoice->annex_date?->format('Y-m-d')) }}" required class="annex-live-field mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                </div>
                                <div>
                                    <label for="contract_number" class="text-xs font-semibold text-amber-900">Contract number</label>
                                    <input id="contract_number" name="contract_number" value="{{ old('contract_number', $snapshot['contract_number'] ?? null) }}" class="annex-live-field mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                </div>
                                <div>
                                    <label for="contract_date" class="text-xs font-semibold text-amber-900">Contract date</label>
                                    <input id="contract_date" name="contract_date" type="date" value="{{ $contractDate }}" class="annex-live-field mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                </div>
                                <div class="sm:col-span-2 xl:col-span-1">
                                    <label for="provider_name" class="text-xs font-semibold text-amber-900">Provider</label>
                                    <input id="provider_name" name="provider_name" value="{{ old('provider_name', $snapshot['provider_name'] ?? config('annex.provider_name')) }}" required class="annex-live-field mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                </div>
                                <div class="sm:col-span-2 xl:col-span-1">
                                    <label for="beneficiary_name" class="text-xs font-semibold text-amber-900">Beneficiary</label>
                                    <input id="beneficiary_name" name="beneficiary_name" value="{{ old('beneficiary_name', $snapshot['beneficiary_name'] ?? $invoice->company->name) }}" required class="annex-live-field mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                </div>
                                <div>
                                    <label for="payment_terms_days" class="text-xs font-semibold text-amber-900">Payment days</label>
                                    <input id="payment_terms_days" name="payment_terms_days" type="number" min="0" value="{{ old('payment_terms_days', $snapshot['payment_terms_days'] ?? config('annex.default_payment_days')) }}" required class="annex-live-field mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                </div>
                                <div>
                                    <label for="copies" class="text-xs font-semibold text-amber-900">Copies</label>
                                    <input id="copies" name="copies" type="number" min="1" max="20" value="{{ old('copies', $snapshot['copies'] ?? config('annex.default_copies')) }}" required class="annex-live-field mt-2 w-full rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                </div>
                            </div>

                            <div id="review-task-list" class="mt-5 space-y-3">
                                @foreach ($tasks as $task)
                                    <div class="review-task-row flex items-center gap-2">
                                        <input name="annex_tasks[]" value="{{ $task }}" required maxlength="500" class="annex-task-input min-w-0 flex-1 rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500">
                                        <button type="button" class="remove-review-task rounded-full px-2 py-2 text-xs font-semibold text-amber-700">×</button>
                                    </div>
                                @endforeach
                            </div>

                            <button class="mt-5 w-full rounded-xl bg-white px-4 py-3 text-sm font-semibold text-amber-950 shadow-sm">Save annex changes</button>
                        </form>
                    @endif
                @else
                    <div class="rounded-[1.75rem] border border-slate-200 bg-slate-50 p-6">
                        <p class="font-semibold text-slate-800">No generated annex</p>
                        <p class="mt-2 text-sm leading-6 text-slate-500">This invoice was created without a company annex template.</p>
                    </div>
                @endif

                @if ($invoice->annex_enabled)
                    <div class="rounded-[1.75rem] border {{ $signatureVerified ? 'border-emerald-200 bg-emerald-50' : 'border-sky-200 bg-sky-50' }} p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-xs font-semibold uppercase tracking-[0.16em] {{ $signatureVerified ? 'text-emerald-600' : 'text-sky-600' }}">Qualified signature</p>
                                <h2 class="mt-2 font-semibold {{ $signatureVerified ? 'text-emerald-950' : 'text-sky-950' }}">DigiSign USB/eToken</h2>
                            </div>
                            <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold {{ $signatureVerified ? 'text-emerald-700' : 'text-sky-700' }} shadow-sm">{{ $signatureVerified ? 'Verified' : 'Required' }}</span>
                        </div>

                        @if ($signatureVerified)
                            <dl class="mt-5 space-y-3 text-xs text-emerald-900">
                                <div><dt class="text-emerald-600">Signer</dt><dd class="mt-1 font-semibold">{{ $invoice->annex_signer_name }}</dd></div>
                                <div><dt class="text-emerald-600">Certificate issuer</dt><dd class="mt-1 break-words font-semibold">{{ $invoice->annex_certificate_issuer }}</dd></div>
                                <div><dt class="text-emerald-600">Certificate valid until</dt><dd class="mt-1 font-semibold">{{ $invoice->annex_certificate_valid_to?->format('d M Y H:i') }}</dd></div>
                            </dl>
                            <a href="{{ route('invoices.annex.signature.download', $invoice) }}" class="mt-5 block w-full rounded-xl bg-white px-4 py-3 text-center text-sm font-semibold text-emerald-900 shadow-sm">Download verified signed PDF</a>
                        @else
                            <ol class="mt-5 space-y-4 text-sm leading-6 text-sky-900">
                                <li><strong>1.</strong> Download the exact annex PDF generated by this invoice.</li>
                                <li><strong>2.</strong> Sign it using DigiSigner ONE, or Adobe Certificate Signing with your DigiSign USB token. Do not print or edit the PDF.</li>
                                <li><strong>3.</strong> Upload the resulting PDF here. Its embedded signature and DigiSign issuer will be verified.</li>
                            </ol>

                            <a href="{{ route('invoices.annex.pdf', $invoice) }}" class="mt-5 block w-full rounded-xl bg-sky-600 px-4 py-3 text-center text-sm font-semibold text-white shadow-sm">Download PDF for DigiSign</a>

                            @if ($editable)
                                <form method="POST" enctype="multipart/form-data" action="{{ route('invoices.annex.signature.store', $invoice) }}" class="mt-4 rounded-2xl bg-white/80 p-4">
                                    @csrf
                                    <label for="signed_annex" class="text-xs font-semibold text-sky-900">DigiSign-signed PDF</label>
                                    <input id="signed_annex" name="signed_annex" type="file" accept="application/pdf,.pdf" required class="mt-3 block w-full text-xs text-sky-900 file:mr-3 file:rounded-full file:border-0 file:bg-sky-100 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-sky-900">
                                    <button class="mt-4 w-full rounded-xl bg-slate-950 px-4 py-3 text-sm font-semibold text-white">Upload & verify signature</button>
                                </form>
                            @endif

                            @if ($invoice->annex_signature_error)
                                <p class="mt-4 rounded-xl bg-rose-50 px-4 py-3 text-xs leading-5 text-rose-700">{{ $invoice->annex_signature_error }}</p>
                            @endif
                        @endif
                    </div>
                @endif

                <button type="button" onclick="window.print()" class="w-full rounded-full border border-slate-200 bg-white px-5 py-3 text-sm font-semibold text-slate-700">Print / save annex as PDF</button>

                @if ($invoice->status === 'factureaza_draft')
                    <form method="POST" action="{{ route('invoices.emit', $invoice) }}" onsubmit="return confirm('Issue this invoice and submit it to SPV? This cannot be undone here.')" class="rounded-[1.75rem] bg-slate-950 p-6 text-white shadow-xl shadow-slate-950/10">
                        @csrf
                        @if ($invoice->annex_enabled)
                            <label class="flex cursor-pointer items-start gap-3">
                                <input name="confirm_annex" value="1" type="checkbox" required class="mt-1 size-4 rounded border-slate-600 text-amber-400">
                                <span class="text-sm leading-6 text-slate-300">I reviewed the annex preview, including its date, tasks, parties, and invoice tariff.</span>
                            </label>
                        @endif
                        <button @disabled($signatureRequiredMissing) class="mt-5 w-full rounded-xl px-5 py-3 text-sm font-semibold transition {{ $signatureRequiredMissing ? 'cursor-not-allowed bg-slate-700 text-slate-400' : 'bg-teal-500 text-slate-950 hover:bg-teal-400' }}">Emit + send to SPV</button>
                        <p class="mt-3 text-center text-xs leading-5 text-slate-400">{{ $signatureRequiredMissing ? 'Verify the DigiSign-signed PDF to unlock issuing.' : 'The invoice is currently only a Facturează draft.' }}</p>
                    </form>
                @endif
            </div>

            <div>
                <div class="mb-4 flex items-center justify-between">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Annex preview</p>
                        <p class="mt-1 text-xs text-slate-400">A4 layout based on the supplied PYN annex.</p>
                    </div>
                    <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-slate-500 shadow-sm">Live preview</span>
                </div>

                @if ($invoice->annex_enabled)
                    <article id="annex-preview" class="mx-auto aspect-[210/297] min-h-[900px] w-full max-w-[794px] bg-white px-[9%] py-[10%] font-serif text-[15px] leading-[1.45] text-black shadow-2xl shadow-slate-900/10 sm:text-[16px]">
                        <h2 class="text-center text-xl font-bold sm:text-2xl">ANEXA Nr. <span id="preview-annex-number">{{ $invoice->annex_number }}</span> din <span id="preview-annex-date">{{ $invoice->annex_date?->format('d.m.Y') }}</span></h2>

                        <p id="preview-contract-line" class="mt-7 text-center text-lg font-bold {{ blank($snapshot['contract_number'] ?? null) && blank($snapshot['contract_date'] ?? null) ? 'hidden' : '' }}">
                            Parte integrantă a contractului nr. <span id="preview-contract-number">{{ $snapshot['contract_number'] ?? '' }}</span><span id="preview-contract-separator">{{ ! blank($snapshot['contract_number'] ?? null) && ! blank($snapshot['contract_date'] ?? null) ? '/' : '' }}</span><span id="preview-contract-date">{{ ! blank($snapshot['contract_date'] ?? null) ? \Illuminate\Support\Carbon::parse($snapshot['contract_date'])->format('d.m.Y') : '' }}</span>
                        </p>

                        <h3 class="mt-8 text-center text-lg font-bold">1. Prestatorul se obligă să presteze Beneficiarului<br>următoarele servicii:</h3>
                        <ul id="preview-task-list" class="mt-7 list-disc space-y-1 pl-9 font-sans text-[15px] sm:text-[16px]">
                            @foreach ($tasks as $task)
                                <li>{{ $task }}</li>
                            @endforeach
                        </ul>

                        <p class="mt-8 text-lg font-bold">2. Tariful serviciilor prestate este de {{ $tariff }} {{ $tariffCurrency }}{{ (float) $invoice->vat_rate > 0 ? ' + TVA' : '' }}</p>

                        <p class="mt-7 text-lg font-bold">3. Plata serviciilor se va efectua după cum urmează:</p>
                        <p class="mt-5 pl-16 text-base font-bold">• se va achita în termen de max <span id="preview-payment-days">{{ $snapshot['payment_terms_days'] ?? config('annex.default_payment_days') }}</span> zile de la data primirii facturii</p>

                        <p class="mt-8 text-center text-lg font-bold">4. Prezenta anexă a fost încheiată azi <span id="preview-closing-date">{{ $invoice->annex_date?->format('d/m/Y') }}</span> în <span id="preview-copies">{{ $snapshot['copies'] ?? config('annex.default_copies') }}</span> exemplare, câte unul pentru fiecare parte.</p>

                        <div class="mt-12 grid grid-cols-2 gap-12 text-base">
                            <div>
                                <p>Prestator,</p>
                                <p id="preview-provider" class="mt-1 font-bold">{{ $snapshot['provider_name'] ?? config('annex.provider_name') }}</p>
                            </div>
                            <div>
                                <p>Beneficiar,</p>
                                <p id="preview-beneficiary" class="mt-1 font-bold">{{ $snapshot['beneficiary_name'] ?? $invoice->company->name }}</p>
                            </div>
                        </div>
                    </article>
                @else
                    <div class="grid min-h-[600px] place-items-center rounded-[1.75rem] border border-dashed border-slate-300 bg-white/50 p-10 text-center">
                        <div><p class="font-semibold text-slate-800">No annex to preview</p><p class="mt-2 text-sm text-slate-500">The invoice itself remains ready for review and issuing.</p></div>
                    </div>
                @endif
            </div>
        </div>
    </section>

    @if ($invoice->annex_enabled && $editable)
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const list = document.getElementById('review-task-list');
                const previewList = document.getElementById('preview-task-list');
                const formatDate = (value, separator = '.') => {
                    if (!value) return '';
                    const [year, month, day] = value.split('-');
                    return [day, month, year].join(separator);
                };
                const value = (id) => document.getElementById(id)?.value ?? '';
                const setText = (id, text) => {
                    const element = document.getElementById(id);
                    if (element) element.textContent = text;
                };

                const refreshPreview = () => {
                    setText('preview-annex-number', value('annex_number'));
                    setText('preview-annex-date', formatDate(value('annex_date')));
                    setText('preview-closing-date', formatDate(value('annex_date'), '/'));
                    setText('preview-contract-number', value('contract_number'));
                    setText('preview-contract-date', formatDate(value('contract_date')));
                    setText('preview-contract-separator', value('contract_number') && value('contract_date') ? '/' : '');
                    setText('preview-provider', value('provider_name'));
                    setText('preview-beneficiary', value('beneficiary_name'));
                    setText('preview-payment-days', value('payment_terms_days'));
                    setText('preview-copies', value('copies'));

                    document.getElementById('preview-contract-line').classList.toggle('hidden', !value('contract_number') && !value('contract_date'));
                    previewList.innerHTML = '';
                    list.querySelectorAll('.annex-task-input').forEach((input) => {
                        if (input.value.trim()) {
                            const item = document.createElement('li');
                            item.textContent = input.value.trim();
                            previewList.appendChild(item);
                        }
                    });
                };

                const bindRows = () => {
                    list.querySelectorAll('.annex-task-input').forEach((input) => input.oninput = refreshPreview);
                    list.querySelectorAll('.remove-review-task').forEach((button) => {
                        button.onclick = () => {
                            if (list.querySelectorAll('.review-task-row').length > 1) {
                                button.closest('.review-task-row').remove();
                                refreshPreview();
                            }
                        };
                    });
                };

                document.getElementById('add-review-task').addEventListener('click', () => {
                    const row = document.createElement('div');
                    row.className = 'review-task-row flex items-center gap-2';
                    row.innerHTML = '<input name="annex_tasks[]" required maxlength="500" class="annex-task-input min-w-0 flex-1 rounded-xl border border-amber-200 bg-white px-4 py-3 text-sm outline-none focus:border-amber-500"><button type="button" class="remove-review-task rounded-full px-2 py-2 text-xs font-semibold text-amber-700">×</button>';
                    list.appendChild(row);
                    row.querySelector('input').focus();
                    bindRows();
                    refreshPreview();
                });

                document.querySelectorAll('.annex-live-field').forEach((input) => input.addEventListener('input', refreshPreview));
                bindRows();
                refreshPreview();
            });
        </script>
    @endif
</x-layouts.app>
