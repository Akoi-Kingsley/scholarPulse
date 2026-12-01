<x-guest-layout>
    <div class="mb-5 text-center">
        <h1 class="text-lg font-extrabold text-[#1B365D]">Create Your Student Account</h1>
        <p class="mt-1 text-xs text-slate-500">Track CGPA/CWA, study plans, and exam countdowns from Level 100 to graduation.</p>
    </div>

    <x-google-auth-button divider-text="or create an account with email" />

    <form method="POST" action="{{ route('register') }}" class="space-y-4">
        @csrf

        <!-- Full Name -->
        <div>
            <x-input-label for="name" :value="__('Full Name')" />
            <x-text-input id="name" class="block mt-1 w-full rounded-xl" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" placeholder="e.g., Kwame Asante" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>

        <!-- Email Address -->
        <div>
            <x-input-label for="email" :value="__('Email Address')" />
            <x-text-input id="email" class="block mt-1 w-full rounded-xl" type="email" name="email" :value="old('email')" required autocomplete="username" placeholder="student@university.edu.gh" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <!-- Password -->
        <div>
            <x-input-label for="password" :value="__('Password')" />
            <x-text-input id="password" class="block mt-1 w-full rounded-xl"
                            type="password"
                            name="password"
                            required autocomplete="new-password"
                            placeholder="Minimum 8 characters" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <!-- Confirm Password -->
        <div>
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <x-text-input id="password_confirmation" class="block mt-1 w-full rounded-xl"
                            type="password"
                            name="password_confirmation" required autocomplete="new-password"
                            placeholder="Re-enter your password" />
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>

        <div class="pt-1">
            <button type="submit" class="flex w-full items-center justify-center rounded-xl bg-[#1B365D] px-4 py-2.5 text-sm font-semibold text-white shadow-xs hover:bg-[#152B4A] focus:outline-none focus:ring-2 focus:ring-[#0D9488] focus:ring-offset-2 transition">
                Create Student Account
            </button>
        </div>
    </form>

    <div class="mt-6 border-t border-slate-100 pt-4 text-center text-sm text-slate-600">
        Already have an account?
        <a href="{{ route('login') }}" class="font-semibold text-[#0D9488] hover:text-teal-700 hover:underline">
            Sign in
        </a>
    </div>
</x-guest-layout>
