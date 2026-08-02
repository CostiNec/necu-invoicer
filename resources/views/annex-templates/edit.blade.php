<x-layouts.app title="Annex template — {{ $company->name }}">
    @php($template = $company->annexTemplate)
    <section class="mx-auto max-w-4xl px-6 pb-24 pt-10 lg:px-8 lg:pt-16">
        <a href="{{ route('companies.index') }}" class="text-sm font-semibold text-slate-500 transition hover:text-slate-900">← Back to companies</a>
        <div class="mt-7">
            <p class="text-sm font-semibold text-amber-700">Company annex template</p>
            <h1 class="mt-2 text-4xl font-semibold tracking-tight">{{ $company->name }}</h1>
            <p class="mt-3 max-w-2xl text-slate-500">These defaults are copied onto each new invoice. Older annexes keep their original snapshot when this template changes.</p>
        </div>

        @if ($errors->any())
            <div class="mt-7 rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm text-rose-800">
                <ul class="list-disc space-y-1 pl-5">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('companies.annex-template.update', $company) }}" class="mt-9 space-y-7">
            @csrf
            @method('PUT')

            <div class="rounded-[1.75rem] border border-slate-100 bg-white p-7 shadow-lg shadow-slate-900/[0.04]">
                <h2 class="font-semibold">Annex identity</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="number_prefix" class="text-sm font-semibold text-slate-700">Annex number prefix</label>
                        <input id="number_prefix" name="number_prefix" value="{{ old('number_prefix', $template?->number_prefix ?? config('annex.default_number_prefix')) }}" required maxlength="30" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm uppercase outline-none focus:border-amber-500" placeholder="PYN">
                        <p class="mt-2 text-xs text-slate-400">New annexes are suggested as PREFIX-1/YEAR and remain editable.</p>
                    </div>
                    <div>
                        <label for="contract_number" class="text-sm font-semibold text-slate-700">Contract number <span class="font-normal text-slate-400">optional</span></label>
                        <input id="contract_number" name="contract_number" value="{{ old('contract_number', $template?->contract_number) }}" maxlength="100" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-amber-500" placeholder="6">
                    </div>
                    <div>
                        <label for="contract_date" class="text-sm font-semibold text-slate-700">Contract date <span class="font-normal text-slate-400">optional</span></label>
                        <input id="contract_date" name="contract_date" type="date" value="{{ old('contract_date', $template?->contract_date?->format('Y-m-d')) }}" class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label for="payment_terms_days" class="text-sm font-semibold text-slate-700">Payment term (days)</label>
                        <input id="payment_terms_days" name="payment_terms_days" type="number" min="0" max="3650" value="{{ old('payment_terms_days', $template?->payment_terms_days ?? config('annex.default_payment_days')) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label for="copies" class="text-sm font-semibold text-slate-700">Number of copies</label>
                        <input id="copies" name="copies" type="number" min="1" max="20" value="{{ old('copies', $template?->copies ?? config('annex.default_copies')) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-amber-500">
                    </div>
                </div>
            </div>

            <div class="rounded-[1.75rem] border border-slate-100 bg-white p-7 shadow-lg shadow-slate-900/[0.04]">
                <h2 class="font-semibold">Parties</h2>
                <div class="mt-6 grid gap-5 sm:grid-cols-2">
                    <div>
                        <label for="provider_name" class="text-sm font-semibold text-slate-700">Provider</label>
                        <input id="provider_name" name="provider_name" value="{{ old('provider_name', $template?->provider_name ?? config('annex.provider_name')) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-amber-500">
                    </div>
                    <div>
                        <label for="beneficiary_name" class="text-sm font-semibold text-slate-700">Beneficiary</label>
                        <input id="beneficiary_name" name="beneficiary_name" value="{{ old('beneficiary_name', $template?->beneficiary_name ?? $company->name) }}" required class="mt-2 w-full rounded-xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-amber-500">
                    </div>
                </div>
            </div>

            <div class="flex justify-end gap-3">
                <a href="{{ route('companies.index') }}" class="rounded-full px-5 py-3 text-sm font-semibold text-slate-600">Cancel</a>
                <button class="rounded-full bg-slate-950 px-6 py-3 text-sm font-semibold text-white shadow-lg shadow-slate-950/10">Save annex template</button>
            </div>
        </form>
    </section>

</x-layouts.app>
