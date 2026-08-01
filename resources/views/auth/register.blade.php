<x-layouts.app title="Create account — {{ config('app.name') }}">
    <section class="mx-auto flex max-w-6xl justify-center px-6 pb-20 pt-10 lg:px-8 lg:pt-16">
        <div class="w-full max-w-md rounded-[2rem] border border-white bg-white/90 p-7 shadow-2xl shadow-slate-900/10 backdrop-blur sm:p-10">
            <div class="mb-8">
                <p class="text-sm font-semibold text-teal-700">Get started</p>
                <h1 class="mt-2 text-3xl font-semibold tracking-tight text-slate-950">Create your account</h1>
                <p class="mt-3 text-sm leading-6 text-slate-500">It only takes a moment. Your personal workspace will be ready immediately.</p>
            </div>

            <form method="POST" action="{{ route('register') }}" class="space-y-5">
                @csrf
                <div>
                    <label for="name" class="mb-2 block text-sm font-semibold text-slate-700">Full name</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" autocomplete="name" required autofocus class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10" placeholder="Your name">
                    @error('name') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="email" class="mb-2 block text-sm font-semibold text-slate-700">Email address</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" required class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10" placeholder="you@example.com">
                    @error('email') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password" class="mb-2 block text-sm font-semibold text-slate-700">Password</label>
                    <input id="password" name="password" type="password" autocomplete="new-password" required class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10" placeholder="At least 8 characters">
                    @error('password') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="password_confirmation" class="mb-2 block text-sm font-semibold text-slate-700">Confirm password</label>
                    <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="w-full rounded-2xl border border-slate-200 bg-white px-4 py-3 text-slate-950 outline-none transition placeholder:text-slate-400 focus:border-teal-500 focus:ring-4 focus:ring-teal-500/10" placeholder="Repeat your password">
                </div>

                <button class="w-full rounded-full bg-slate-950 px-5 py-3.5 text-sm font-semibold text-white shadow-lg shadow-slate-950/10 transition hover:bg-slate-800">Create account</button>
            </form>

            <p class="mt-7 text-center text-sm text-slate-500">Already registered? <a href="{{ route('login') }}" class="font-semibold text-slate-950 hover:text-teal-700">Log in</a></p>
        </div>
    </section>
</x-layouts.app>
