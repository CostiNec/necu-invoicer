<x-layouts.app title="Invoices — {{ config('app.name') }}">
    <section class="mx-auto max-w-6xl px-6 pb-24 pt-10 lg:px-8 lg:pt-16">
        <div class="flex flex-col justify-between gap-6 sm:flex-row sm:items-end">
            <div>
                <p class="text-sm font-semibold text-teal-700">Invoice workspace</p>
                <h1 class="mt-2 text-4xl font-semibold tracking-tight text-slate-950">Invoices</h1>
                <p class="mt-3 max-w-2xl text-slate-500">Review local and Facturează drafts, emit invoices, and track SPV submission requests.</p>
            </div>
            <a href="{{ route('companies.index') }}" class="w-fit rounded-full bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white shadow-lg shadow-slate-950/10 transition hover:bg-slate-800">Choose company for new invoice</a>
        </div>

        <div class="mt-10 flex items-center justify-between">
            <div>
                <h2 class="text-xl font-semibold tracking-tight">All invoices</h2>
                <p class="mt-1 text-sm text-slate-500">Draft first, then explicitly emit and submit to SPV.</p>
            </div>
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600">{{ $invoices->count() }}</span>
        </div>

        <div class="mt-5 overflow-hidden rounded-[1.75rem] border border-slate-100 bg-white shadow-lg shadow-slate-900/[0.04]">
            @forelse ($invoices as $invoice)
                <div class="group relative grid gap-3 border-b border-slate-100 px-6 py-5 transition last:border-b-0 hover:bg-slate-50/80 focus-within:bg-slate-50/80 sm:grid-cols-[1fr_auto_auto_auto] sm:items-center">
                    <a href="{{ route('invoices.edit', $invoice) }}" class="absolute inset-0 z-0 focus:outline-none" aria-label="Open invoice for {{ $invoice->company->name }}"></a>
                    <div class="pointer-events-none relative z-[1]">
                        <p class="font-semibold text-slate-900">{{ $invoice->company->name }}</p>
                        <p class="mt-1 text-xs text-slate-500">{{ $invoice->description }} · {{ $invoice->document_date->format('d M Y') }}</p>
                        @if ($invoice->factureaza_invoice_id)
                            <p class="mt-1 text-xs text-slate-400">Facturează ID · {{ $invoice->factureaza_invoice_id }}</p>
                        @endif
                        @if ($invoice->annex_enabled)
                            <p class="mt-1 text-xs font-medium text-amber-700">Annex {{ $invoice->annex_number }} · {{ count($invoice->annex_tasks ?? []) }} {{ Str::plural('task', count($invoice->annex_tasks ?? [])) }}</p>
                        @endif
                    </div>
                    <p class="pointer-events-none relative z-[1] text-sm font-semibold text-slate-900">{{ number_format((float) $invoice->amount, 2) }} {{ $invoice->currency }}</p>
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
                            'emitted', 'factureaza_draft' => 'bg-amber-50 text-amber-700',
                            'failed' => 'bg-rose-50 text-rose-700',
                            default => 'bg-slate-100 text-slate-600',
                        };
                    @endphp
                    <span class="pointer-events-none relative z-[1] w-fit rounded-full px-2.5 py-1 text-xs font-semibold {{ $statusClass }}">{{ $statusLabel }}</span>
                    @if ($invoice->status === 'factureaza_draft')
                        <a href="{{ route('invoices.edit', $invoice) }}" class="relative z-10 rounded-full bg-amber-500 px-4 py-2 text-center text-xs font-semibold text-amber-950 transition hover:bg-amber-400">Edit invoice & annex</a>
                    @elseif ($invoice->status === 'emitted')
                        <form method="POST" action="{{ route('invoices.emit', $invoice) }}" class="relative z-10">
                            @csrf
                            <button class="rounded-full bg-teal-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-teal-700">Retry SPV submission</button>
                        </form>
                    @else
                        <span></span>
                    @endif
                    @if ($invoice->submission_error)
                        <p class="pointer-events-none relative z-[1] text-xs text-rose-600 sm:col-span-4">{{ $invoice->submission_error }}</p>
                    @endif
                </div>
            @empty
                <div class="px-6 py-14 text-center">
                    <p class="font-semibold text-slate-800">No invoices yet</p>
                    <p class="mt-2 text-sm text-slate-500">Choose a company to create your first invoice.</p>
                    <a href="{{ route('companies.index') }}" class="mt-5 inline-flex rounded-full bg-teal-600 px-5 py-2.5 text-sm font-semibold text-white">Go to companies</a>
                </div>
            @endforelse
        </div>
    </section>
</x-layouts.app>
