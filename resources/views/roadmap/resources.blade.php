<x-app-layout>
    <x-slot name="title">Course Resources</x-slot>

    <x-slot name="header">
        <div>
            <h1 class="text-lg font-bold text-[#1B365D]">Course Resources</h1>
            <p class="hidden sm:block text-xs text-slate-500">Curated lecture notes, recommended textbooks, and video walkthroughs.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl">
        <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-2xs sm:p-10">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-3 py-1 text-xs font-bold text-[#0D9488] ring-1 ring-inset ring-teal-600/20">
                Sprint 3 Roadmap
            </span>
            <h2 class="mt-4 text-2xl font-extrabold text-[#1B365D]">
                Coming in Sprint 3: Automated Semester Lecture Notes, Textbooks &amp; Video Finder
            </h2>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">
                Every course in your active semester will automatically pull together recommended open textbooks, structured lecture handouts, and high-signal tutorial videos organized by course code.
            </p>

            <div class="mt-8 grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <p class="text-sm font-bold text-[#1B365D]">Lecture Notes Library</p>
                    <p class="mt-1 text-xs text-slate-500">Tag and organize slides, PDFs, and personal summaries per course.</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <p class="text-sm font-bold text-[#1B365D]">Textbook Recommendations</p>
                    <p class="mt-1 text-xs text-slate-500">Curated reference books matched to your program and level.</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <p class="text-sm font-bold text-[#1B365D]">Concept Video Finder</p>
                    <p class="mt-1 text-xs text-slate-500">Instant walkthrough playlists for tough topics before mid-sems.</p>
                </div>
            </div>

            <div class="mt-8">
                <a href="{{ route('dashboard') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#1B365D] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#152B4A] transition">
                    Back to Dashboard
                </a>
            </div>
        </div>
    </div>
</x-app-layout>
