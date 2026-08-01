<x-layouts.app title="{{ config('app.name') }} — Your account, simply connected">
    <section class="mx-auto grid max-w-6xl items-center gap-14 px-6 pb-20 pt-14 lg:grid-cols-[1.08fr_.92fr] lg:px-8 lg:pb-28 lg:pt-24">
        <div>
            <div class="mb-7 inline-flex items-center gap-2 rounded-full border border-teal-200/80 bg-teal-50 px-3 py-1.5 text-xs font-semibold text-teal-800">
                <span class="size-1.5 rounded-full bg-teal-500"></span>
                Facturează integration ready
            </div>
            <h1 class="max-w-3xl text-5xl font-semibold leading-[1.04] tracking-[-0.045em] text-slate-950 sm:text-6xl lg:text-7xl">
                Recurring invoices,<br>without the repetition.
            </h1>
            <p class="mt-7 max-w-xl text-lg leading-8 text-slate-600">
                Keep each client and its invoice template together. When it is time to bill, add the amount, review, and create the invoice in Facturează.
            </p>
            <div class="mt-9 flex flex-wrap items-center gap-4">
                @auth
                    <a href="{{ route('companies.index') }}" class="rounded-full bg-slate-950 px-6 py-3.5 text-sm font-semibold text-white shadow-xl shadow-slate-950/10 transition hover:-translate-y-0.5 hover:bg-slate-800">Open my account</a>
                @else
                    <a href="{{ route('register') }}" class="rounded-full bg-slate-950 px-6 py-3.5 text-sm font-semibold text-white shadow-xl shadow-slate-950/10 transition hover:-translate-y-0.5 hover:bg-slate-800">Create your account</a>
                    <a href="{{ route('login') }}" class="rounded-full border border-slate-200 bg-white px-6 py-3.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-slate-300 hover:text-slate-950">I already have an account</a>
                @endauth
            </div>
            <div class="mt-10 flex flex-wrap gap-x-7 gap-y-3 text-sm text-slate-500">
                <span class="flex items-center gap-2"><span class="text-teal-600">✓</span> Company templates</span>
                <span class="flex items-center gap-2"><span class="text-teal-600">✓</span> Editable invoices</span>
                <span class="flex items-center gap-2"><span class="text-teal-600">✓</span> Facturează GraphQL</span>
            </div>
        </div>

        <div class="relative mx-auto w-full max-w-lg">
            <div class="absolute -inset-5 -z-10 rotate-2 rounded-[2.5rem] bg-amber-100/70"></div>
            <div class="rounded-[2rem] border border-white/80 bg-white/90 p-6 shadow-2xl shadow-slate-900/10 backdrop-blur sm:p-8">
                <div class="flex items-center justify-between border-b border-slate-100 pb-6">
                    <div class="flex items-center gap-3">
                        <span class="grid size-11 place-items-center rounded-full bg-teal-100 font-semibold text-teal-800">F</span>
                        <div>
                            <p class="text-sm font-semibold text-slate-950">Invoice workspace</p>
                            <p class="text-xs text-slate-500">Facturează connected</p>
                        </div>
                    </div>
                    <span class="rounded-full bg-emerald-50 px-2.5 py-1 text-xs font-semibold text-emerald-700">Connected</span>
                </div>
                <div class="grid gap-4 py-6 sm:grid-cols-2">
                    <div class="rounded-2xl bg-slate-950 p-5 text-white sm:col-span-2">
                        <p class="text-xs font-medium text-slate-400">Next invoice</p>
                        <p class="mt-8 text-xl font-semibold">Template ready.<br>Just add the amount.</p>
                    </div>
                    <div class="rounded-2xl border border-slate-100 bg-stone-50 p-5">
                        <p class="text-xs font-medium text-slate-500">Companies</p>
                        <p class="mt-7 text-sm font-semibold">Organized</p>
                    </div>
                    <div class="rounded-2xl border border-slate-100 bg-stone-50 p-5">
                        <p class="text-xs font-medium text-slate-500">API</p>
                        <p class="mt-7 text-sm font-semibold">Connected</p>
                    </div>
                </div>
                <div class="h-2 overflow-hidden rounded-full bg-slate-100">
                    <div class="h-full w-3/4 rounded-full bg-teal-400"></div>
                </div>
            </div>
        </div>
    </section>
</x-layouts.app>
