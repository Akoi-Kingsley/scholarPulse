<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>ScholarPulse</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="alternate icon" type="image/svg+xml" href="/images/icons/favicon.svg">
        <link rel="apple-touch-icon" href="/images/icons/icon-192.png">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="flex min-h-screen flex-col bg-slate-50 font-sans antialiased text-slate-900">
        <header class="mx-auto flex h-16 w-full max-w-5xl items-center justify-between px-6">
            <a href="/" class="flex items-center">
                <x-app-logo />
            </a>
            <a href="{{ route('login') }}" class="text-sm font-semibold text-slate-600 hover:text-[#1B365D] transition">
                Sign in
            </a>
        </header>

        <main class="flex flex-1 items-center justify-center px-6 pb-16">
            <div class="mx-auto max-w-xl text-center">
                <div class="mx-auto mb-6 flex justify-center">
                    <x-app-logo :compact="true" class="scale-125" />
                </div>

                <h1 class="text-4xl font-extrabold tracking-tight text-[#1B365D] sm:text-5xl">
                    Your grades, study plan, and resources.
                </h1>

                <div class="mt-8 flex flex-wrap items-center justify-center gap-3">
                    <a
                        href="{{ route('register') }}"
                        class="rounded-xl bg-[#1B365D] px-6 py-3 text-sm font-semibold text-white hover:bg-[#152B4A] transition"
                    >
                        Get Started
                    </a>
                    <a
                        href="{{ route('demo.login') }}"
                        class="rounded-xl border border-slate-200 bg-white px-6 py-3 text-sm font-semibold text-[#0D9488] hover:border-[#0D9488] hover:bg-teal-50/40 transition"
                    >
                        Try Live Demo
                    </a>
                </div>
            </div>
        </main>
    </body>
</html>
