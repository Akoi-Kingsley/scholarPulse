<x-guest-layout>
    <div class="mb-5 text-center">
        <h1 class="text-lg font-extrabold text-[#1B365D]">Sign In to ScholarPulse</h1>
        <p class="mt-1 text-xs text-slate-500">Welcome back! Continue tracking your academic performance.</p>
    </div>

    <!-- Session Status -->
    <x-auth-session-status class="mb-4" :status="session('status')" />

    @if (session('error'))
        <div class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-medium text-rose-700">
            {{ session('error') }}
        </div>
    @endif

    <x-google-auth-button divider-text="or continue with email" />

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email Address')" />
            <x-text-input id="email" class="block mt-1 w-full rounded-xl" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div>
            <div class="flex items-center justify-between">
                <x-input-label for="password" :value="__('Password')" />
                @if (Route::has('password.request'))
                    <a class="text-xs font-medium text-[#0D9488] hover:text-teal-700 hover:underline" href="{{ route('password.request') }}">
                        {{ __('Forgot your password?') }}
                    </a>
                @endif
            </div>

            <x-text-input id="password" class="block mt-1 w-full rounded-xl"
                            type="password"
                            name="password"
                            required autocomplete="current-password" />

            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Remember Me -->
        <div class="block">
            <label for="remember_me" class="inline-flex items-center">
                <input id="remember_me" type="checkbox" class="rounded border-slate-300 text-[#0D9488] shadow-sm focus:ring-[#0D9488]" name="remember">
                <span class="ms-2 text-sm text-slate-600">{{ __('Remember me') }}</span>
            </label>
        </div>

        <div class="pt-1">
            <button type="submit" class="flex w-full items-center justify-center rounded-xl bg-[#1B365D] px-4 py-2.5 text-sm font-semibold text-white shadow-xs hover:bg-[#152B4A] focus:outline-none focus:ring-2 focus:ring-[#0D9488] focus:ring-offset-2 transition">
                {{ __('Log in') }}
            </button>
        </div>
    </form>

    <div class="mt-5 space-y-3 border-t border-slate-100 pt-4 text-center">
        <a
            href="{{ route('demo.login') }}"
            class="flex w-full items-center justify-center gap-2 rounded-xl border border-teal-200 bg-teal-50/80 px-4 py-2.5 text-sm font-bold text-[#0D9488] hover:bg-teal-100 transition"
        >
            ⚡ Try Live Demo (No Sign-Up)
        </a>

        <p class="text-sm text-slate-600">
            Don't have an account?
            <a href="{{ route('register') }}" class="font-semibold text-[#0D9488] hover:text-teal-700 hover:underline">
                Create a Student Account
            </a>
        </p>
    </div>
</x-guest-layout>
