<x-app-layout>
    <x-slot name="title">Study Plans</x-slot>

    <x-slot name="header">
        <div>
            <h1 class="text-lg font-bold text-[#1B365D]">Study Plans</h1>
            <p class="hidden sm:block text-xs text-slate-500">Structured semester roadmaps and weekly study milestones.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl">
        <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-2xs sm:p-10">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-3 py-1 text-xs font-bold text-[#0D9488] ring-1 ring-inset ring-teal-600/20">
                Sprint 2 Roadmap
            </span>
            <h2 class="mt-4 text-2xl font-extrabold text-[#1B365D]">
                Coming in Sprint 2: Upload PDF/DOCX Study Plans &amp; Track Weekly Milestones
            </h2>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">
                Turn your course outlines and syllabi into actionable weekly checklists. Upload PDF or DOCX study guides, link milestones directly to your active semester courses, and monitor your exam-readiness velocity.
            </p>

            <div class="mt-8 grid gap-4 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#0D9488]">01 • Upload</p>
                    <p class="mt-1 text-sm font-bold text-[#1B365D]">PDF / DOCX Parsing</p>
                    <p class="mt-1 text-xs text-slate-500">Import lecture outlines and extract weekly topics automatically.</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#0D9488]">02 • Track</p>
                    <p class="mt-1 text-sm font-bold text-[#1B365D]">Weekly Milestones</p>
                    <p class="mt-1 text-xs text-slate-500">Check off topics, assignments, and quiz prep week-by-week.</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <p class="text-xs font-bold uppercase tracking-wider text-[#0D9488]">03 • Sync</p>
                    <p class="mt-1 text-sm font-bold text-[#1B365D]">Exam Countdown</p>
                    <p class="mt-1 text-xs text-slate-500">Align study targets with your CA exam score helpers.</p>
                </div>
            </div>

            <div class="mt-8">
                <a href="{{ route('academics.index') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#1B365D] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[#152B4A] transition">
                    Return to Academic Records &amp; Simulator
                </a>
            </div>
        </div>
    </div>
</x-app-layout>
