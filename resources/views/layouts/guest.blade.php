<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ config('app.name', 'ScholarPulse') }}</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="alternate icon" type="image/svg+xml" href="/images/icons/favicon.svg">
        <link rel="apple-touch-icon" href="/images/icons/icon-192.png">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-slate-900 antialiased bg-slate-50">
        <div class="min-h-screen flex flex-col sm:justify-center items-center px-4 py-10 bg-gradient-to-br from-slate-50 via-white to-teal-50/40">
            <div class="flex flex-col items-center">
                <a href="/" class="flex items-center">
                    <x-app-logo />
                </a>
            </div>

            <div class="w-full sm:max-w-md mt-7 px-6 py-7 bg-white border border-slate-200/80 shadow-sm rounded-2xl">
                {{ $slot }}
            </div>

            <p class="mt-6 text-xs text-slate-500">
                Built for university students — CGPA (4.0) &amp; CWA (%) Tracking
            </p>
        </div>
    </body>
</html>
