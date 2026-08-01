<x-layouts.app title="Log in — {{ config('app.name') }}">
    <section class="mx-auto flex max-w-6xl justify-center px-6 pb-20 pt-12 lg:px-8 lg:pt-20">
        <div class="w-full max-w-md rounded-[2rem] border border-white bg-white/90 p-7 shadow-2xl shadow-slate-900/10 backdrop-blur sm:p-10">
            <div class="mb-8">
                <p class="text-sm font-semibold text-teal-700">Welcome back</p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight text-slate-950">Log in to your account</h1>
                <p class="mt-3 text-sm leading-6 text-slate-500">Enter your details to continue to your private workspace.</p>
            </div>

            <form method="POST" action="{{ route('login') }}" class="space-y-5">
                @csrf
                <div>
                    <label for="email" class="mb-2 block text-sm font-semibold text-slate-700">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required autofocus class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10" placeholder="you@example.com">
                    @error('email') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password" class="mb-2 block text-sm font-semibold text-slate-700">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10" placeholder="Your password">
                    @error('password') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <label class="flex items-center gap-3 text-sm text-slate-600">
                    <input name="remember" type="checkbox" class="size-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500">
                    Keep me logged in
                </label>

                <button class="w-full rounded-full bg-slate-950 px-5 py-3.5 text-sm font-semibold text-white shadow-lg shadow-slate-950/10 transition hover:bg-slate-800">Log in</button>
            </form>

            <p class="mt-7 text-center text-sm text-slate-500">New here? <a href="{{ route('register') }}" class="font-semibold text-slate-950 hover:text-teal-700">Create an account</a></p>
        </div>
    </section>
</x-layouts.app>
