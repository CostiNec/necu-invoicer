<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <meta name="description" content="A focused workspace for recurring invoices through Facturează.ro.">

        <title>{{ $title ?? config('app.name') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen bg-stone-50 text-slate-950 antialiased">
        <div class="relative isolate min-h-screen overflow-hidden">
            <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[34rem] bg-[radial-gradient(circle_at_80%_0%,rgba(45,212,191,0.16),transparent_38%),radial-gradient(circle_at_10%_10%,rgba(251,191,36,0.12),transparent_34%)]"></div>

            <header class="mx-auto flex max-w-6xl items-center justify-between px-6 py-6 lg:px-8">
                <a href="{{ route('home') }}" class="group flex items-center gap-3" aria-label="{{ config('app.name') }} home">
                    <span class="grid size-10 place-items-center rounded-2xl bg-slate-950 text-sm font-bold text-white shadow-lg shadow-slate-950/10 transition group-hover:-translate-y-0.5">N</span>
                    <span class="hidden text-sm font-semibold tracking-tight sm:inline">{{ config('app.name') }}</span>
                </a>

                <nav class="flex items-center gap-3" aria-label="Primary navigation">
                    @auth
                        <a href="{{ route('companies.index') }}" class="whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold transition {{ request()->routeIs('companies.*') ? 'bg-white text-slate-950 shadow-sm' : 'text-slate-700 hover:bg-white hover:text-slate-950' }}">Companies</a>
                        <a href="{{ route('invoices.index') }}" class="whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold transition {{ request()->routeIs('invoices.*') ? 'bg-white text-slate-950 shadow-sm' : 'text-slate-700 hover:bg-white hover:text-slate-950' }}">Invoices</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button class="whitespace-nowrap rounded-full bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-800">Log out</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-white hover:text-slate-950">Log in</a>
                        <a href="{{ route('register') }}" class="whitespace-nowrap rounded-full bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-slate-800">Create account</a>
                    @endauth
                </nav>
            </header>

            <main>
                @if (session('success'))
                    <div class="mx-auto mb-2 max-w-6xl px-6 lg:px-8">
                        <div class="rounded-2xl border border-emerald-200 bg-emerald-50 px-5 py-4 text-sm font-medium text-emerald-800">{{ session('success') }}</div>
                    </div>
                @endif

                @if (session('error'))
                    <div class="mx-auto mb-2 max-w-6xl px-6 lg:px-8">
                        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-sm font-medium text-rose-800">{{ session('error') }}</div>
                    </div>
                @endif

                {{ $slot }}
            </main>
        </div>
    </body>
</html>
