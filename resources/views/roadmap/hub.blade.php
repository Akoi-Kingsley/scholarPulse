<x-app-layout>
    <x-slot name="title">Student Hub</x-slot>

    <x-slot name="header">
        <div>
            <h1 class="text-lg font-bold text-[#1B365D]">Student Hub</h1>
            <p class="hidden sm:block text-xs text-slate-500">Peer course Q&amp;A and verified past examination archive.</p>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl">
        <div class="rounded-2xl border border-slate-200 bg-white p-8 shadow-2xs sm:p-10">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 px-3 py-1 text-xs font-bold text-[#0D9488] ring-1 ring-inset ring-teal-600/20">
                Sprint 3 Roadmap
            </span>
            <h2 class="mt-4 text-2xl font-extrabold text-[#1B365D]">
                Coming in Sprint 3: Course Q&amp;A Discussions &amp; Past Questions Vault
            </h2>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">
                Collaborate with course mates across departments, post worked solutions, upvote top explanations, and browse a searchable archive of past examination papers organized by institution and course code.
            </p>

            <div class="mt-8 grid gap-4 sm:grid-cols-2">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-5">
                    <p class="text-sm font-bold text-[#1B365D]">Course Q&amp;A Discussions</p>
                    <p class="mt-1 text-xs text-slate-500">Ask targeted questions tagged by course code and get peer-verified answers quickly.</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-5">
                    <p class="text-sm font-bold text-[#1B365D]">Past Questions Vault</p>
                    <p class="mt-1 text-xs text-slate-500">Filter past mid-sem and end-of-semester papers by university, level, and year.</p>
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
