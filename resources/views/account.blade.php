<x-layouts.app title="Invoices — {{ config('app.name') }}">
    <section class="mx-auto max-w-6xl px-6 pb-24 pt-10 lg:px-8 lg:pt-16">
        <div class="flex flex-col justify-between gap-6 sm:flex-row sm:items-end">
            <div>
                <p class="text-sm font-semibold text-teal-700">Invoice workspace</p>
                <h1 class="mt-2 text-4xl font-semibold tracking-tight text-slate-950">Good to see you, {{ auth()->user()->name }}.</h1>
                <p class="mt-3 max-w-2xl text-slate-500">Choose a company, start from its template, and add only this invoice's amount.</p>
                <p class="mt-1 text-xs text-slate-400">{{ auth()->user()->email }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <span class="inline-flex w-fit items-center gap-2 rounded-full border px-4 py-2 text-sm font-semibold {{ config('services.factureaza.api_key') ? 'border-emerald-200 bg-emerald-50 text-emerald-700' : 'border-amber-200 bg-amber-50 text-amber-800' }}">
                    <span class="size-2 rounded-full {{ config('services.factureaza.api_key') ? 'bg-emerald-500' : 'bg-amber-500' }}"></span>
                    {{ config('services.factureaza.api_key') ? 'Facturează configured' : 'Set FACTUREAZA_API_KEY' }}
                </span>
                <form method="POST" action="{{ route('factureaza.sync') }}">
                    @csrf
                    <button class="rounded-full bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-slate-950/10 transition hover:bg-slate-800">↻ Sync from Facturează</button>
                </form>
            </div>
        </div>

        @if ($errors->any())
            <div class="mt-8 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm text-rose-800">
                <p class="font-semibold">Please fix the following:</p>
                <ul class="mt-2 list-disc space-y-1 pl-5">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="mt-10 grid gap-7 lg:grid-cols-[1fr_340px]">
            <div>
                <div class="mb-5 flex items-center justify-between">
                    <div>
                        <h2 class="text-xl font-semibold tracking-tight">Companies</h2>
                        <p class="mt-1 text-sm text-slate-500">Clients from Facturează, plus any companies you add manually.</p>
                        @if ($lastSyncedAt)
                            <p class="mt-1 text-xs text-slate-400">Last sync {{ \Illuminate\Support\Carbon::parse($lastSyncedAt)->diffForHumans() }} · {{ $invoiceSeriesCount }} {{ Str::plural('series', $invoiceSeriesCount) }}</p>
                        @endif
                    </div>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ $companies->count() }}</span>
                </div>

                <div class="space-y-4">
                    @forelse ($companies as $company)
                        <article class="rounded-[1.75rem] border border-slate-100 bg-white p-6 shadow-lg shadow-slate-900/[0.04]">
                            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                                <div class="flex min-w-0 items-center gap-4">
                                    <span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-slate-950 text-sm font-bold text-white">{{ strtoupper(substr($company->name, 0, 1)) }}</span>
                                    <div class="min-w-0">
                                        <h3 class="truncate font-semibold text-slate-950">{{ $company->name }}</h3>
                                        <p class="mt-1 text-xs text-slate-500">Facturează client ID · {{ $company->factureaza_client_id }}</p>
                                        @if ($company->email || $company->uid)
                                            <p class="mt-1 truncate text-xs text-slate-400">{{ collect([$company->uid, $company->email])->filter()->implode(' · ') }}</p>
                                        @endif
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($company->invoiceTemplate)
                                        <a href="{{ route('companies.invoices.create', $company) }}" class="rounded-full bg-teal-600 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-teal-700">New invoice</a>
                                        <a href="{{ route('companies.template.edit', $company) }}" class="rounded-full border border-slate-200 px-4 py-2.5 text-sm font-semibold text-slate-700 transition hover:border-slate-300">Edit template</a>
                                    @else
                                        <a href="{{ route('companies.template.edit', $company) }}" class="rounded-full bg-slate-950 px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800">Create template</a>
                                    @endif
                                    <form method="POST" action="{{ route('companies.destroy', $company) }}" onsubmit="return confirm('Delete this company and all of its local invoice records?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="rounded-full px-3 py-2.5 text-sm font-semibold text-slate-400 transition hover:bg-rose-50 hover:text-rose-600" aria-label="Delete {{ $company->name }}">Delete</button>
                                    </form>
                                </div>
                            </div>
                            <div class="mt-5 flex flex-wrap items-center gap-3 border-t border-slate-100 pt-4 text-xs text-slate-500">
                                <span class="rounded-full px-2.5 py-1 font-semibold {{ $company->invoiceTemplate ? 'bg-emerald-50 text-emerald-700' : 'bg-amber-50 text-amber-700' }}">{{ $company->invoiceTemplate ? 'Template ready' : 'Template needed' }}</span>
                                <span>{{ $company->invoices_count }} local {{ Str::plural('invoice', $company->invoices_count) }}</span>
                                @if ($company->synced_at)
                                    <span>Synced from Facturează</span>
                                @endif
                                @if ($company->invoiceTemplate)
                                    <span>{{ $company->invoiceTemplate->currency }} · {{ $company->invoiceTemplate->description }}</span>
                                @endif
                            </div>
                        </article>
                    @empty
                        <div class="rounded-[1.75rem] border border-dashed border-slate-300 bg-white/60 px-6 py-14 text-center">
                            <p class="font-semibold text-slate-800">No companies yet</p>
                            <p class="mt-2 text-sm text-slate-500">Add your first Facturează client using the form.</p>
                        </div>
                    @endforelse
                </div>
            </div>

            <aside class="h-fit rounded-[1.75rem] bg-slate-950 p-6 text-white shadow-xl shadow-slate-950/10 lg:sticky lg:top-6">
                <p class="text-sm font-semibold">Add a company</p>
                <p class="mt-2 text-xs leading-5 text-slate-400">Use the client ID from Facturează. It links invoices to the correct recipient.</p>
                <form method="POST" action="{{ route('companies.store') }}" class="mt-6 space-y-4">
                    @csrf
                    <div>
                        <label for="name" class="text-xs font-semibold text-slate-300">Company name</label>
                        <input id="name" name="name" value="{{ old('name') }}" required class="mt-2 w-full rounded-xl border border-white/10 bg-white/10 px-4 py-3 text-sm text-white outline-none transition placeholder:text-slate-500 focus:border-teal-400" placeholder="Acme SRL">
                    </div>
                    <div>
                        <label for="factureaza_client_id" class="text-xs font-semibold text-slate-300">Facturează client ID</label>
                        <input id="factureaza_client_id" name="factureaza_client_id" value="{{ old('factureaza_client_id') }}" required class="mt-2 w-full rounded-xl border border-white/10 bg-white/10 px-4 py-3 text-sm text-white outline-none transition placeholder:text-slate-500 focus:border-teal-400" placeholder="1064116438">
                    </div>
                    <button class="w-full rounded-xl bg-white px-4 py-3 text-sm font-semibold text-slate-950 transition hover:bg-teal-50">Add company</button>
                </form>
            </aside>
        </div>

        <div class="mt-14">
            <div class="mb-5">
                <h2 class="text-xl font-semibold tracking-tight">Recent invoices</h2>
                <p class="mt-1 text-sm text-slate-500">Create drafts first, then explicitly emit and request SPV submission.</p>
            </div>
            <div class="overflow-hidden rounded-[1.75rem] border border-slate-100 bg-white shadow-lg shadow-slate-900/[0.04]">
                @forelse ($invoices as $invoice)
                    <div class="grid gap-3 border-b border-slate-100 px-6 py-5 last:border-b-0 sm:grid-cols-[1fr_auto_auto_auto] sm:items-center">
                        <div>
                            <p class="font-semibold text-slate-900">{{ $invoice->company->name }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $invoice->description }} · {{ $invoice->document_date->format('d M Y') }}</p>
                        </div>
                        <p class="text-sm font-semibold text-slate-900">{{ number_format((float) $invoice->amount, 2) }} {{ $invoice->currency }}</p>
                        @php
                            $statusLabel = match ($invoice->status) {
                                'factureaza_draft' => 'Facturează draft',
                                'emitted' => 'Emitted · SPV retry needed',
                                'spv_submitted' => 'Submitted to SPV',
                                'submitted' => 'Submitted (legacy)',
                                default => ucfirst($invoice->status),
                            };
                            $statusClass = match ($invoice->status) {
                                'spv_submitted', 'submitted' => 'bg-emerald-50 text-emerald-700',
                                'emitted' => 'bg-amber-50 text-amber-700',
                                'failed' => 'bg-rose-50 text-rose-700',
                                'factureaza_draft' => 'bg-amber-50 text-amber-700',
                                default => 'bg-slate-100 text-slate-600',
                            };
                        @endphp
                        <span class="w-fit rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                        @if (in_array($invoice->status, ['factureaza_draft', 'emitted'], true))
                            <form method="POST" action="{{ route('invoices.emit', $invoice) }}" @if ($invoice->status === 'factureaza_draft') onsubmit="return confirm('Emit this invoice and submit it to SPV? Issuing the invoice cannot be undone here.')" @endif>
                                @csrf
                                <button class="rounded-full bg-teal-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-teal-700">{{ $invoice->status === 'factureaza_draft' ? 'Emit + send to SPV' : 'Retry SPV submission' }}</button>
                            </form>
                        @else
                            <span></span>
                        @endif
                        @if ($invoice->submission_error)
                            <p class="text-xs text-rose-600 sm:col-span-4">{{ $invoice->submission_error }}</p>
                        @endif
                    </div>
                @empty
                    <p class="px-6 py-10 text-center text-sm text-slate-500">No invoices created yet.</p>
                @endforelse
            </div>
        </div>
    </section>
</x-layouts.app>
