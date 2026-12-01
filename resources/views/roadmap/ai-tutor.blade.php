<x-app-layout>
    <x-slot name="title">AI Tutor Studio</x-slot>

    <x-slot name="header">
        <div>
            <h1 class="text-lg font-bold text-[#1B365D]">AI Tutor Studio</h1>
            <p class="hidden sm:block text-xs text-slate-500">Interactive study companion for deep mastery and exam drills.</p>
        </div>
    </x-slot>

    <div
        x-data="{ activeTab: 'tutor' }"
        class="mx-auto max-w-5xl space-y-6"
    >
        <div class="rounded-2xl border border-slate-200 bg-white overflow-hidden shadow-2xs">
            <div class="bg-gradient-to-r from-[#1B365D] to-[#244A7B] px-6 py-7 text-white sm:px-8">
                <span class="inline-flex items-center rounded-full bg-teal-500/20 px-3 py-1 text-xs font-bold text-teal-200 ring-1 ring-inset ring-teal-400/30">
                    Sprint 4 / Phase 2 Preview
                </span>
                <h2 class="mt-3 text-2xl font-extrabold">AI Tutor Studio</h2>
                <p class="mt-1.5 max-w-2xl text-sm text-slate-200">
                    Explore the four specialized AI learning workspaces arriving in Phase 2 — deeply grounded in your courses, lecture slides, and upcoming exam targets.
                </p>

                <!-- Future Feature Tabs -->
                <div class="mt-6 flex flex-wrap gap-2">
                    <button
                        type="button"
                        @click="activeTab = 'tutor'"
                        :class="activeTab === 'tutor' ? 'bg-[#0D9488] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20'"
                        class="rounded-xl px-4 py-2 text-xs font-semibold transition"
                    >
                        Step-by-Step Tutor
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'quiz'"
                        :class="activeTab === 'quiz' ? 'bg-[#0D9488] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20'"
                        class="rounded-xl px-4 py-2 text-xs font-semibold transition"
                    >
                        Quiz Drill
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'diagrams'"
                        :class="activeTab === 'diagrams' ? 'bg-[#0D9488] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20'"
                        class="rounded-xl px-4 py-2 text-xs font-semibold transition"
                    >
                        Concept Diagrams
                    </button>
                    <button
                        type="button"
                        @click="activeTab = 'audio'"
                        :class="activeTab === 'audio' ? 'bg-[#0D9488] text-white' : 'bg-white/10 text-slate-200 hover:bg-white/20'"
                        class="rounded-xl px-4 py-2 text-xs font-semibold transition"
                    >
                        Audio Recaps
                    </button>
                </div>
            </div>

            <div class="p-6 sm:p-8">
                <div x-show="activeTab === 'tutor'" class="space-y-2">
                    <h3 class="text-lg font-bold text-[#1B365D]">Step-by-Step Socratic Tutor</h3>
                    <p class="text-sm text-slate-600">
                        Break down complex proofs, algorithms, and derivations step-by-step with guided hints instead of blind answers — calibrated to your university syllabus.
                    </p>
                </div>

                <div x-show="activeTab === 'quiz'" x-cloak class="space-y-2">
                    <h3 class="text-lg font-bold text-[#1B365D]">Adaptive Quiz Drill</h3>
                    <p class="text-sm text-slate-600">
                        Generate timed MCQ and structured exam drills directly from your lecture notes, with instant grading rubrics and weak-topic diagnostics.
                    </p>
                </div>

                <div x-show="activeTab === 'diagrams'" x-cloak class="space-y-2">
                    <h3 class="text-lg font-bold text-[#1B365D]">Visual Concept Diagrams</h3>
                    <p class="text-sm text-slate-600">
                        Convert dense textbook chapters into crisp flowcharts, memory maps, and architecture diagrams for rapid pre-exam recall.
                    </p>
                </div>

                <div x-show="activeTab === 'audio'" x-cloak class="space-y-2">
                    <h3 class="text-lg font-bold text-[#1B365D]">Commute-Ready Audio Recaps</h3>
                    <p class="text-sm text-slate-600">
                        Listen to 5-minute spoken study recaps synthesized from your course outlines while walking across campus.
                    </p>
                </div>

                <div class="mt-6 flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-4 py-3 text-xs text-slate-600">
                    <span>Sprint 1 focus: Master your CGPA/CWA &amp; exam targets first.</span>
                    <a href="{{ route('academics.index') }}" class="font-semibold text-[#0D9488] hover:underline">
                        Open Simulator →
                    </a>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
