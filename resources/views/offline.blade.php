<!DOCTYPE html>
<html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#0D9488">
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="alternate icon" type="image/svg+xml" href="/images/icons/favicon.svg">
        <title>Offline — ScholarPulse</title>
        @vite(['resources/css/app.css'])
    </head>
    <body class="flex min-h-screen items-center justify-center bg-slate-50 px-4 py-12 font-sans antialiased text-slate-900">
        <div class="w-full max-w-md rounded-2xl border border-slate-200 bg-white p-8 text-center shadow-lg">
            <div class="mb-5 flex justify-center">
                <x-app-logo />
            </div>
            <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-[#1B365D] text-teal-300 shadow-sm">
                <svg class="h-6 w-6 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.288 15.038a5.25 5.25 0 0 1 7.424 0M5.106 11.856c3.807-3.808 9.98-3.808 13.788 0M1.924 8.674c5.565-5.565 14.587-5.565 20.152 0M12.53 18.22l-.53.53-.53-.53a.75.75 0 0 1 1.06 0Z" />
                </svg>
            </div>
            <span class="mt-4 inline-flex items-center rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800 ring-1 ring-inset ring-amber-400/40">
                Offline Mode
            </span>
            <h1 class="mt-3 text-xl font-extrabold text-[#1B365D]">You&apos;re currently offline</h1>
            <p class="mt-2 text-xs leading-relaxed text-slate-600">
                This page hasn&apos;t been saved on your device yet. Reconnect to campus Wi-Fi or mobile data, or jump back to a page you already opened today.
            </p>

            <div class="mt-6 grid grid-cols-2 gap-2.5 text-xs font-bold">
                <a href="/dashboard" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-[#1B365D] hover:border-teal-300 hover:bg-teal-50">
                    Home
                </a>
                <a href="/timetable" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-[#1B365D] hover:border-teal-300 hover:bg-teal-50">
                    Timetable
                </a>
                <a href="/academics" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-[#1B365D] hover:border-teal-300 hover:bg-teal-50">
                    My Grades
                </a>
                <a href="/study-plans" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 text-[#1B365D] hover:border-teal-300 hover:bg-teal-50">
                    Study Checklist
                </a>
            </div>

            <button
                type="button"
                onclick="window.location.reload()"
                class="mt-5 w-full rounded-xl bg-[#0D9488] px-4 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-teal-700 transition"
            >
                Try Reconnecting
            </button>
        </div>
    </body>
</html>
