<x-app-layout>
    <x-slot name="title">AI Tutor</x-slot>

    <x-slot name="header">
        <h1 class="text-base font-bold text-[#1B365D]">AI Tutor</h1>
    </x-slot>

    <div
        x-data="aiTutorStudio({
            courses: @js($courseCatalog),
            sessions: @js($savedSessions),
            isLiveGemini: @js($isLiveGemini),
            urls: {
                ask: @js(route('ai-tutor.ask')),
                quiz: @js(route('ai-tutor.quiz')),
                diagram: @js(route('ai-tutor.diagram')),
                audio: @js(route('ai-tutor.audio')),
            },
            csrf: @js(csrf_token()),
        })"
        class="mx-auto flex min-h-[calc(100vh-8rem)] max-w-4xl flex-col gap-4"
    >
        <!-- Compact Top Control Bar (Zero Side Clutter) -->
        <div class="flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200/80 bg-white p-3 shadow-sm">
            <select
                x-model="selectedCourseId"
                @change="onCourseChanged()"
                aria-label="Course"
                class="rounded-xl border-slate-200 bg-slate-50 py-1.5 text-xs font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
            >
                <template x-if="courses.length === 0">
                    <option value="">General</option>
                </template>
                <template x-for="course in courses" :key="course.id">
                    <option :value="String(course.id)" x-text="course.code"></option>
                </template>
            </select>

            <input
                type="text"
                x-model="topicTitle"
                placeholder="Topic..."
                aria-label="Topic"
                class="min-w-[140px] flex-1 rounded-xl border-slate-200 bg-slate-50 py-1.5 text-xs text-slate-800 focus:border-[#0D9488] focus:bg-white focus:ring-[#0D9488]"
            >

            <!-- Mode Tabs -->
            <div class="inline-flex rounded-xl bg-slate-100 p-0.5 text-xs font-semibold">
                <button type="button" @click="switchMode('tutor')" :class="mode === 'tutor' ? 'bg-white text-[#1B365D]' : 'text-slate-500'" class="rounded-lg px-2.5 py-1 transition">Tutor</button>
                <button type="button" @click="switchMode('quiz')" :class="mode === 'quiz' ? 'bg-white text-[#1B365D]' : 'text-slate-500'" class="rounded-lg px-2.5 py-1 transition">Quiz</button>
                <button type="button" @click="switchMode('diagram')" :class="mode === 'diagram' ? 'bg-white text-[#1B365D]' : 'text-slate-500'" class="rounded-lg px-2.5 py-1 transition">Map</button>
                <button type="button" @click="switchMode('audio')" :class="mode === 'audio' ? 'bg-white text-[#1B365D]' : 'text-slate-500'" class="rounded-lg px-2.5 py-1 transition">Audio</button>
            </div>

            <!-- Compact History Popover -->
            <div class="relative" @click.away="historyOpen = false">
                <button
                    type="button"
                    @click="historyOpen = !historyOpen"
                    class="rounded-xl border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                >
                    History
                </button>
                <div x-show="historyOpen" x-cloak x-transition class="absolute right-0 z-40 mt-2 w-72 max-h-80 overflow-y-auto rounded-2xl border border-slate-200 bg-white p-2 shadow-lg">
                    <template x-if="sessions.length === 0">
                        <p class="px-3 py-4 text-center text-xs text-slate-400">No history</p>
                    </template>
                    <template x-for="(s, idx) in sessions" :key="s.id">
                        <div class="flex items-center justify-between gap-2 rounded-xl px-2.5 py-2 hover:bg-slate-50">
                            <button type="button" @click="loadSession(s); historyOpen = false" class="min-w-0 flex-1 text-left">
                                <p class="truncate text-xs font-semibold text-[#1B365D]" x-text="s.topic_title"></p>
                                <p class="text-[10px] text-slate-400" x-text="s.course_code + ' · ' + s.mode_label + (s.last_quiz_score !== null ? ' · ' + s.last_quiz_score + '%' : '')"></p>
                            </button>
                            <button type="button" @click="deleteSession(s.id, idx)" class="text-slate-300 hover:text-rose-600">&times;</button>
                        </div>
                    </template>
                </div>
            </div>

            <button type="button" @click="startFreshThread()" class="rounded-xl border border-slate-200 px-2.5 py-1.5 text-xs font-semibold text-[#0D9488] hover:bg-teal-50">
                + New
            </button>
        </div>

        <!-- Missing API Key Banner -->
        <div x-show="!isLiveGemini" x-cloak class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-900">
            AI Tutor requires a configured <code class="rounded bg-amber-100 px-1 font-mono">GEMINI_API_KEY</code> in your environment to run live Gemini 2.5 Flash tutoring and quizzes.
        </div>

        <!-- Unextractable Outline Warning Banner -->
        <div x-show="currentCourse()?.outline_unextractable" x-cloak class="rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-xs font-semibold text-amber-900">
            The course outline uploaded for <span x-text="currentCourse()?.code"></span> contained no extractable text (for example, a scanned image PDF). Upload a text-based PDF/DOCX or paste your syllabus text under <a href="{{ route('resources.index') }}" class="underline text-[#1B365D]">Resources</a> so the AI Tutor does not guess.
        </div>

        <!-- Rate-Limit Cooldown Banner -->
        <div x-show="cooldownSeconds > 0" x-cloak class="flex items-center justify-between gap-3 rounded-xl border border-amber-300 bg-amber-50 px-4 py-2.5 text-xs font-semibold text-amber-900">
            <span x-text="'Slow down — AI Tutor cooldown active. Ready again in ' + cooldownSeconds + 's.'"></span>
            <span class="shrink-0 rounded-full bg-amber-200/70 px-2.5 py-0.5 font-bold" x-text="cooldownSeconds + 's'"></span>
        </div>

        <div x-show="errorMsg && cooldownSeconds === 0" x-cloak class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-semibold text-rose-700" x-text="errorMsg"></div>

        <!-- Syllabus Topic Selector Pill Bar & 1-Tap 5-Question Practice Quiz -->
        <div
            x-show="currentSyllabusTopics().length > 0"
            x-cloak
            class="rounded-2xl border border-teal-200/70 bg-white p-3.5 shadow-sm space-y-2.5"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1 rounded-full bg-teal-50 px-2.5 py-0.5 text-[11px] font-bold text-[#0D9488] ring-1 ring-inset ring-teal-200/80">
                        <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                        </svg>
                        Syllabus Context Active
                    </span>
                    <span class="text-[11px] font-medium text-slate-500">Pick a syllabus topic or quiz yourself directly</span>
                </div>

                <button
                    type="button"
                    @click="launchSyllabusQuiz()"
                    :disabled="loading"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-50 transition"
                >
                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z" />
                    </svg>
                    5-Question Practice Quiz
                </button>
            </div>

            <div class="flex flex-wrap items-center gap-1.5">
                <button
                    type="button"
                    @click="selectSyllabusTopic('All Syllabus Topics')"
                    :class="topicTitle === 'All Syllabus Topics' ? 'bg-[#1B365D] text-white border-[#1B365D]' : 'bg-slate-50 text-slate-600 border-slate-200 hover:border-[#0D9488] hover:text-[#0D9488]'"
                    class="rounded-full border px-2.5 py-1 text-[11px] font-semibold transition"
                >
                    All Syllabus Topics
                </button>
                <template x-for="(sTopic, idx) in currentSyllabusTopics()" :key="'st-' + idx">
                    <button
                        type="button"
                        @click="selectSyllabusTopic(sTopic)"
                        :class="topicTitle === sTopic ? 'bg-[#0D9488] text-white border-[#0D9488]' : 'bg-white text-slate-700 border-slate-200 hover:border-[#0D9488] hover:text-[#0D9488]'"
                        class="rounded-full border px-2.5 py-1 text-[11px] font-medium transition"
                    >
                        <span class="font-bold opacity-75" x-text="'W' + (idx + 1) + ':'"></span>
                        <span x-text="sTopic"></span>
                    </button>
                </template>
            </div>
        </div>

        <!-- MODE 1: FULL-HEIGHT TUTOR CHAT -->
        <section x-show="mode === 'tutor'" class="flex flex-1 flex-col rounded-2xl border border-slate-200/80 bg-white shadow-sm overflow-hidden">
            <div class="flex-1 space-y-4 overflow-y-auto p-6">
                <template x-if="tutorMessages.length === 0">
                    <div class="flex h-full min-h-[260px] flex-col items-center justify-center gap-4 text-center">
                        <p class="text-sm font-bold text-[#1B365D]" x-text="topicTitle || 'Ask a question'"></p>
                        <div class="flex flex-wrap justify-center gap-2">
                            <template x-for="chip in promptChips" :key="chip">
                                <button
                                    type="button"
                                    @click="sendTutorPrompt(chip)"
                                    :disabled="loading"
                                    class="rounded-full border border-slate-200 px-3 py-1.5 text-xs font-medium text-slate-600 hover:border-[#0D9488] hover:text-[#0D9488] transition"
                                    x-text="chip"
                                ></button>
                            </template>
                        </div>
                    </div>
                </template>

                <template x-for="(msg, idx) in tutorMessages" :key="'tm-' + idx">
                    <div :class="msg.role === 'user' ? 'flex justify-end' : 'flex justify-start'">
                        <div
                            :class="msg.role === 'user' ? 'bg-[#1B365D] text-white max-w-lg' : 'bg-slate-50 border border-slate-200/80 text-slate-800 max-w-2xl'"
                            class="rounded-2xl px-4 py-3 text-xs leading-relaxed"
                        >
                            <div class="space-y-1.5" x-html="formatMessage(msg.content, msg.role === 'user')"></div>
                        </div>
                    </div>
                </template>

                <template x-if="loading && mode === 'tutor'">
                    <div class="text-xs font-semibold text-[#0D9488] animate-pulse">Thinking...</div>
                </template>
            </div>

            <form @submit.prevent="sendTutorPrompt(tutorInput)" class="flex gap-2 border-t border-slate-100 p-4">
                <input
                    type="text"
                    x-model="tutorInput"
                    placeholder="Ask anything..."
                    class="flex-1 rounded-xl border-slate-200 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                >
                <button
                    type="submit"
                    :disabled="loading || !tutorInput.trim()"
                    class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-40 transition"
                >
                    Ask
                </button>
            </form>
        </section>

        <!-- MODE 2: INTERACTIVE 5-QUESTION SYLLABUS QUIZ DRILL -->
        <section x-show="mode === 'quiz'" x-cloak class="flex-1 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm space-y-5">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h2 class="text-sm font-bold text-[#1B365D]">
                        5-Question Practice Quiz
                        <span x-show="topicTitle" class="font-medium text-[#0D9488]" x-text="'— ' + topicTitle"></span>
                    </h2>
                    <p class="text-[11px] text-slate-500">Mix of conceptual MCQs &amp; short problem-solving/derivation questions grounded in your course syllabus.</p>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        x-show="quizQuestions.length > 0 && !quizResult"
                        x-cloak
                        @click="revealAllQuizAnswers()"
                        class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-600 hover:border-[#0D9488] hover:text-[#0D9488] transition"
                    >
                        Reveal All
                    </button>
                    <button type="button" @click="generateQuiz(quizVariant + 1)" :disabled="loading" class="rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-40 transition">
                        <span x-text="quizQuestions.length ? 'New 5 Questions' : 'Generate Quiz'"></span>
                    </button>
                </div>
            </div>

            <template x-if="loading && mode === 'quiz'">
                <p class="py-12 text-center text-xs font-semibold text-[#0D9488] animate-pulse">Generating 5 exam-style questions...</p>
            </template>

            <!-- Live Score Summary Banner (shows as soon as student reveals answers or submits) -->
            <template x-if="!loading && quizQuestions.length > 0 && (quizResult || liveQuizStats().revealedCount > 0)">
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-teal-200/80 bg-teal-50/70 px-4 py-3">
                    <div class="flex items-center gap-3">
                        <span
                            class="text-2xl font-extrabold text-[#1B365D]"
                            x-text="quizResult ? (quizResult.correct_count + ' / ' + quizResult.total_questions) : (liveQuizStats().correctCount + ' / ' + quizQuestions.length)"
                        ></span>
                        <div class="text-xs">
                            <p class="font-bold text-[#0D9488]" x-text="quizResult ? ('Saved Score: ' + quizResult.score_percent + '%') : (liveQuizStats().revealedCount + ' of ' + quizQuestions.length + ' checked')"></p>
                            <p class="text-[11px] text-slate-500" x-text="quizSyllabusGrounded ? 'Grounded in your uploaded course outline' : 'Course-aligned exam practice'"></p>
                        </div>
                    </div>
                    <button
                        type="button"
                        x-show="!quizResult && liveQuizStats().answeredCount === quizQuestions.length"
                        @click="submitQuiz()"
                        :disabled="loading"
                        class="rounded-xl bg-[#1B365D] px-4 py-1.5 text-xs font-semibold text-white hover:bg-[#152B4A] transition"
                    >
                        Save Score
                    </button>
                </div>
            </template>

            <template x-if="!loading && quizQuestions.length === 0">
                <div class="py-12 text-center space-y-3">
                    <p class="text-xs text-slate-500">Ready to test yourself with 5 university exam-style questions?</p>
                    <button type="button" @click="generateQuiz(0)" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white hover:bg-teal-700 transition">Start 5-Question Quiz</button>
                </div>
            </template>

            <template x-if="!loading && quizQuestions.length > 0">
                <div class="space-y-4">
                    <template x-for="(q, qIdx) in quizQuestions" :key="'qq-' + qIdx">
                        <div class="rounded-xl border border-slate-200/80 bg-white p-4 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span
                                    :class="(q.type === 'problem') ? 'bg-amber-50 text-amber-800 ring-amber-200' : 'bg-slate-100 text-[#1B365D] ring-slate-200'"
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wide ring-1 ring-inset"
                                    x-text="q.type_label || (q.type === 'problem' ? 'Problem Solving' : 'Conceptual MCQ')"
                                ></span>

                                <button
                                    type="button"
                                    x-show="!isQuestionRevealed(qIdx)"
                                    @click="revealQuestion(qIdx)"
                                    class="text-[11px] font-semibold text-[#0D9488] hover:underline"
                                >
                                    Reveal Answer &rarr;
                                </button>
                                <span
                                    x-show="isQuestionRevealed(qIdx)"
                                    :class="quizAnswers[qIdx] === Number(q.correct_index) ? 'text-emerald-700' : 'text-rose-600'"
                                    class="text-[11px] font-bold"
                                    x-text="quizAnswers[qIdx] === undefined ? 'Answer Revealed' : (quizAnswers[qIdx] === Number(q.correct_index) ? 'Correct ✓' : 'Review Explanation')"
                                ></span>
                            </div>

                            <p class="text-xs font-bold leading-relaxed text-[#1B365D]" x-text="(qIdx + 1) + '. ' + q.question"></p>

                            <div class="grid gap-2 sm:grid-cols-2">
                                <template x-for="(opt, oIdx) in q.options" :key="'opt-' + qIdx + '-' + oIdx">
                                    <button
                                        type="button"
                                        @click="selectQuizOption(qIdx, oIdx)"
                                        :class="quizOptionClass(qIdx, oIdx)"
                                        class="rounded-xl border px-3 py-2 text-left text-xs transition"
                                        x-text="['A','B','C','D'][oIdx] + '. ' + opt"
                                    ></button>
                                </template>
                            </div>

                            <template x-if="isQuestionRevealed(qIdx)">
                                <div class="rounded-lg border border-slate-100 bg-slate-50 px-3.5 py-2.5 text-[11px] leading-relaxed text-slate-700">
                                    <span class="font-bold text-[#1B365D]">Step-by-step explanation:</span>
                                    <span x-text="questionExplanation(qIdx)"></span>
                                </div>
                            </template>
                        </div>
                    </template>
                    <div x-show="!quizResult" class="flex items-center justify-between pt-1">
                        <span class="text-xs text-slate-500" x-text="'Answered ' + liveQuizStats().answeredCount + ' / ' + quizQuestions.length"></span>
                        <button type="button" @click="submitQuiz()" :disabled="loading || Object.keys(quizAnswers).length < quizQuestions.length" class="rounded-xl bg-[#1B365D] px-5 py-2 text-xs font-semibold text-white hover:bg-[#152B4A] disabled:opacity-40 transition">
                            Submit &amp; Score
                        </button>
                    </div>
                </div>
            </template>
        </section>

        <!-- MODE 3: CONCEPT MAP -->
        <section x-show="mode === 'diagram'" x-cloak class="flex-1 rounded-2xl border border-slate-200/80 bg-white p-6 space-y-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <h2 class="text-sm font-bold text-[#1B365D]">Concept Map</h2>
                <div class="flex items-center gap-2">
                    <button type="button" x-show="diagramData" x-cloak @click="copyDiagramSummary()" class="rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold text-[#0D9488]" x-text="copiedSummary ? 'Copied' : 'Copy'"></button>
                    <button type="button" @click="generateDiagram()" :disabled="loading" class="rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white disabled:opacity-40">Build</button>
                </div>
            </div>

            <template x-if="!loading && !diagramData">
                <div class="py-12 text-center">
                    <button type="button" @click="generateDiagram()" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white">Build</button>
                </div>
            </template>

            <template x-if="!loading && diagramData">
                <div class="space-y-4">
                    <div class="rounded-xl bg-[#1B365D] p-4 text-xs font-semibold text-white" x-text="diagramData.core_definition"></div>
                    <div class="grid gap-3 sm:grid-cols-3">
                        <template x-for="(comp, cIdx) in (diagramData.key_components || [])" :key="'c-' + cIdx">
                            <div class="rounded-xl border border-slate-200/80 p-3.5">
                                <p class="text-xs font-bold text-[#1B365D]" x-text="comp.title"></p>
                                <p class="mt-1 text-xs text-slate-600" x-text="comp.detail"></p>
                            </div>
                        </template>
                    </div>
                    <ol class="list-decimal pl-5 space-y-1.5 text-xs text-slate-700">
                        <template x-for="(step, sIdx) in (diagramData.step_by_step_process || [])" :key="'s-' + sIdx">
                            <li x-text="step"></li>
                        </template>
                    </ol>
                </div>
            </template>
        </section>

        <!-- MODE 4: AUDIO RECAP -->
        <section x-show="mode === 'audio'" x-cloak class="flex-1 rounded-2xl border border-slate-200/80 bg-white p-6 space-y-5">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <h2 class="text-sm font-bold text-[#1B365D]">Audio Recap</h2>
                <button type="button" @click="generateAudio()" :disabled="loading" class="rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white disabled:opacity-40">Create</button>
            </div>

            <template x-if="!loading && !audioData">
                <div class="py-12 text-center">
                    <button type="button" @click="generateAudio()" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white">Create</button>
                </div>
            </template>

            <template x-if="!loading && audioData">
                <div class="space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-[#1B365D] p-4 text-white">
                        <div class="flex items-center gap-2">
                            <button type="button" @click="playAudio()" class="rounded-lg bg-white px-3.5 py-1.5 text-xs font-bold text-[#1B365D]" x-text="audioPaused ? 'Resume' : 'Play'"></button>
                            <button type="button" @click="pauseAudio()" :disabled="!audioSpeaking || audioPaused" class="rounded-lg bg-white/15 px-3 py-1.5 text-xs font-semibold disabled:opacity-40">Pause</button>
                            <button type="button" @click="stopAudio()" :disabled="!audioSpeaking" class="rounded-lg bg-white/15 px-3 py-1.5 text-xs font-semibold disabled:opacity-40">Stop</button>
                        </div>
                        <div class="flex items-center gap-1 text-xs">
                            <template x-for="spd in [0.85, 1.0, 1.25]" :key="'spd-' + spd">
                                <button type="button" @click="setAudioSpeed(spd)" :class="audioRate === spd ? 'bg-white text-[#1B365D]' : 'text-white/75'" class="rounded-lg px-2 py-1 font-bold" x-text="spd + 'x'"></button>
                            </template>
                        </div>
                    </div>
                    <div class="space-y-2.5">
                        <template x-for="(sec, idx) in (audioData.sections || [])" :key="'as-' + idx">
                            <div class="rounded-xl border border-slate-200/80 p-3.5">
                                <p class="text-xs font-bold text-[#0D9488]" x-text="sec.label"></p>
                                <p class="mt-1 text-xs text-slate-700 leading-relaxed" x-text="sec.text"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </section>
    </div>

    <script>
        function aiTutorStudio(config) {
            const firstCourse = config.courses && config.courses.length ? config.courses[0] : null;
            const firstTopic = firstCourse && firstCourse.extracted_topics && firstCourse.extracted_topics.length
                ? firstCourse.extracted_topics[0]
                : (firstCourse && firstCourse.topics && firstCourse.topics.length
                    ? firstCourse.topics[0].topic_title
                    : (firstCourse ? firstCourse.title : ''));

            return {
                courses: config.courses || [],
                sessions: config.sessions || [],
                isLiveGemini: Boolean(config.isLiveGemini),
                selectedCourseId: firstCourse ? String(firstCourse.id) : '',
                topicTitle: firstTopic,
                mode: 'tutor',
                historyOpen: false,
                loading: false,
                errorMsg: '',
                cooldownSeconds: 0,
                cooldownTimer: null,
                activeSessionId: null,
                tutorMessages: [],
                tutorInput: '',
                promptChips: ['Explain from scratch', 'Solved exam question', '3 memory tricks', 'Common exam traps'],
                quizSessionId: null,
                quizQuestions: [],
                quizAnswers: {},
                quizRevealed: {},
                quizSyllabusGrounded: false,
                quizResult: null,
                quizVariant: 0,
                diagramData: null,
                copiedSummary: false,
                audioData: null,
                audioRate: 1.0,
                audioSpeaking: false,
                audioPaused: false,

                currentCourse() {
                    return this.courses.find((i) => String(i.id) === String(this.selectedCourseId)) || null;
                },

                currentSyllabusTopics() {
                    const c = this.currentCourse();
                    return c && Array.isArray(c.extracted_topics) ? c.extracted_topics : [];
                },

                selectSyllabusTopic(topic) {
                    this.topicTitle = topic;
                },

                launchSyllabusQuiz() {
                    this.switchMode('quiz');
                    if (!this.topicTitle || !this.topicTitle.trim()) {
                        this.topicTitle = 'All Syllabus Topics';
                    }
                    this.generateQuiz(0);
                },

                formatMessage(text, isUser = false) {
                    const safe = String(text || '')
                        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                    const strongClass = isUser ? 'font-semibold text-white' : 'font-semibold text-slate-900';
                    const headingClass = isUser ? 'text-sm font-bold text-white mt-2 mb-1' : 'text-sm font-bold text-slate-900 mt-2 mb-1';
                    const codeClass = isUser ? 'rounded bg-white/15 px-1 font-mono text-[11px]' : 'rounded bg-slate-200/70 px-1 font-mono text-[11px] text-[#1B365D]';
                    const inline = (l) => l
                        .replace(/`([^`]+)`/g, `<code class="${codeClass}">$1</code>`)
                        .replace(/\*\*([^*]+)\*\*/g, `<strong class="${strongClass}">$1</strong>`)
                        .replace(/(^|[^*])\*([^*]+)\*(?!\*)/g, '$1<em class="italic">$2</em>');
                    const html = [];
                    let list = null;
                    const close = () => { if (list) { html.push(`</${list}>`); list = null; } };
                    for (const raw of safe.split(/\r?\n/)) {
                        const t = raw.trim();
                        if (!t) { close(); continue; }
                        const hm = t.match(/^#{1,4}\s+(.+)$/);
                        if (hm) { close(); html.push(`<h3 class="${headingClass}">${inline(hm[1])}</h3>`); continue; }
                        const om = t.match(/^\d+\.\s+(.+)$/);
                        if (om) { if (list !== 'ol') { close(); html.push('<ol class="list-decimal pl-5 space-y-1 my-1.5">'); list = 'ol'; } html.push(`<li>${inline(om[1])}</li>`); continue; }
                        const bm = t.match(/^[-•*]\s+(.+)$/);
                        if (bm) { if (list !== 'ul') { close(); html.push('<ul class="list-disc pl-5 space-y-1 my-1.5">'); list = 'ul'; } html.push(`<li>${inline(bm[1])}</li>`); continue; }
                        close();
                        html.push(`<p class="my-1">${inline(t)}</p>`);
                    }
                    close();
                    return html.join('');
                },

                onCourseChanged() {
                    const c = this.currentCourse();
                    if (c && Array.isArray(c.extracted_topics) && c.extracted_topics.length > 0) {
                        this.topicTitle = c.extracted_topics[0];
                    } else if (c && c.topics && c.topics.length) {
                        this.topicTitle = c.topics[0].topic_title;
                    } else {
                        this.topicTitle = c ? c.title : '';
                    }
                    this.startFreshThread();
                },

                switchMode(m) { this.stopAudio(); this.mode = m; this.errorMsg = ''; },

                startFreshThread() {
                    this.stopAudio();
                    this.activeSessionId = null; this.tutorMessages = [];
                    this.quizSessionId = null; this.quizQuestions = []; this.quizAnswers = {}; this.quizRevealed = {}; this.quizResult = null;
                    this.diagramData = null; this.audioData = null; this.errorMsg = '';
                },

                upsertSession(session) {
                    if (!session) return;
                    this.activeSessionId = session.id;
                    const idx = this.sessions.findIndex((s) => s.id === session.id);
                    if (idx >= 0) this.sessions.splice(idx, 1);
                    this.sessions.unshift(session);
                },

                startCooldown(seconds) {
                    const secs = Math.max(1, Number(seconds) || 30);
                    this.cooldownSeconds = secs;
                    if (this.cooldownTimer) clearInterval(this.cooldownTimer);
                    this.cooldownTimer = setInterval(() => {
                        if (this.cooldownSeconds > 1) {
                            this.cooldownSeconds--;
                        } else {
                            this.cooldownSeconds = 0;
                            clearInterval(this.cooldownTimer);
                            this.cooldownTimer = null;
                        }
                    }, 1000);
                },

                async parseAiResponse(res) {
                    let data = {};
                    try { data = await res.json(); } catch (_) {}
                    if (!res.ok) {
                        if (res.status === 429) {
                            this.startCooldown(data.retry_after || res.headers.get('Retry-After') || 30);
                        }
                        throw new Error(data.message || 'AI Tutor request failed. Please try again.');
                    }
                    return data;
                },

                async sendTutorPrompt(text) {
                    const prompt = String(text || '').trim();
                    const topic = String(this.topicTitle || '').trim() || prompt;
                    if (!prompt || this.loading || this.cooldownSeconds > 0) return;
                    this.mode = 'tutor'; this.loading = true; this.errorMsg = ''; this.tutorInput = '';
                    try {
                        const res = await fetch(config.urls.ask, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                            body: JSON.stringify({ course_id: this.selectedCourseId ? Number(this.selectedCourseId) : null, topic_title: topic, prompt, session_id: this.activeSessionId }),
                        });
                        const data = await this.parseAiResponse(res);
                        this.tutorMessages = data.session.messages_json || [];
                        this.upsertSession(data.session);
                    } catch (e) { this.errorMsg = e.message; } finally { this.loading = false; }
                },

                async generateQuiz(variant = 0) {
                    if (this.loading || this.cooldownSeconds > 0) return;
                    this.loading = true; this.errorMsg = ''; this.quizVariant = variant; this.quizResult = null; this.quizAnswers = {}; this.quizRevealed = {};
                    try {
                        const res = await fetch(config.urls.quiz, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                            body: JSON.stringify({ course_id: this.selectedCourseId ? Number(this.selectedCourseId) : null, topic_title: this.topicTitle || 'All Syllabus Topics', variant }),
                        });
                        const data = await this.parseAiResponse(res);
                        this.quizQuestions = data.questions || [];
                        this.quizSyllabusGrounded = Boolean(data.syllabus_grounded);
                        this.quizSessionId = data.session.id;
                        this.upsertSession(data.session);
                    } catch (e) { this.errorMsg = e.message; } finally { this.loading = false; }
                },

                selectQuizOption(qIdx, oIdx) {
                    if (this.quizResult || this.quizRevealed[qIdx]) return;
                    this.quizAnswers[qIdx] = oIdx;
                    this.quizRevealed[qIdx] = true;
                },

                revealQuestion(qIdx) {
                    this.quizRevealed[qIdx] = true;
                },

                revealAllQuizAnswers() {
                    this.quizQuestions.forEach((_, idx) => { this.quizRevealed[idx] = true; });
                },

                isQuestionRevealed(qIdx) {
                    return Boolean(this.quizResult || this.quizRevealed[qIdx]);
                },

                questionExplanation(qIdx) {
                    if (this.quizResult && this.quizResult.review && this.quizResult.review[qIdx]) {
                        return this.quizResult.review[qIdx].explanation || '';
                    }
                    return this.quizQuestions[qIdx]?.explanation || '';
                },

                liveQuizStats() {
                    let answeredCount = 0;
                    let revealedCount = 0;
                    let correctCount = 0;
                    this.quizQuestions.forEach((q, idx) => {
                        if (this.quizAnswers[idx] !== undefined) answeredCount++;
                        if (this.isQuestionRevealed(idx)) {
                            revealedCount++;
                            if (this.quizAnswers[idx] !== undefined && Number(this.quizAnswers[idx]) === Number(q.correct_index)) {
                                correctCount++;
                            }
                        }
                    });
                    return { answeredCount, revealedCount, correctCount };
                },

                async submitQuiz() {
                    if (!this.quizSessionId || this.loading) return;
                    this.loading = true;
                    try {
                        const answers = this.quizQuestions.map((_, i) => this.quizAnswers[i] !== undefined ? Number(this.quizAnswers[i]) : -1);
                        const res = await fetch(`/ai-tutor/quiz/${this.quizSessionId}/submit`, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                            body: JSON.stringify({ answers }),
                        });
                        if (!res.ok) throw new Error('Submit failed');
                        const data = await res.json();
                        this.quizResult = data; this.upsertSession(data.session);
                    } catch (e) { this.errorMsg = e.message; } finally { this.loading = false; }
                },

                quizOptionClass(qIdx, oIdx) {
                    if (this.isQuestionRevealed(qIdx)) {
                        const correctIdx = this.quizResult?.review?.[qIdx]?.correct_index ?? Number(this.quizQuestions[qIdx]?.correct_index ?? -1);
                        const chosenIdx = this.quizResult?.review?.[qIdx]?.chosen_index ?? (this.quizAnswers[qIdx] !== undefined ? Number(this.quizAnswers[qIdx]) : -1);
                        if (oIdx === correctIdx) return 'border-emerald-400 bg-emerald-50 text-emerald-900 font-semibold';
                        if (oIdx === chosenIdx && oIdx !== correctIdx) return 'border-rose-400 bg-rose-50 text-rose-800';
                        return 'border-slate-200 text-slate-400';
                    }
                    return this.quizAnswers[qIdx] === oIdx ? 'border-[#0D9488] bg-teal-50 text-[#1B365D]' : 'border-slate-200 hover:border-slate-300';
                },

                async generateDiagram() {
                    if (this.loading || this.cooldownSeconds > 0) return;
                    this.loading = true; this.errorMsg = ''; this.copiedSummary = false;
                    try {
                        const res = await fetch(config.urls.diagram, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                            body: JSON.stringify({ course_id: this.selectedCourseId ? Number(this.selectedCourseId) : null, topic_title: this.topicTitle || 'Concept' }),
                        });
                        const data = await this.parseAiResponse(res);
                        this.diagramData = data.diagram; this.upsertSession(data.session);
                    } catch (e) { this.errorMsg = e.message; } finally { this.loading = false; }
                },

                async copyDiagramSummary() {
                    if (!this.diagramData?.summary_text) return;
                    await navigator.clipboard.writeText(this.diagramData.summary_text).catch(() => {});
                    this.copiedSummary = true;
                    setTimeout(() => { this.copiedSummary = false; }, 1800);
                },

                async generateAudio() {
                    if (this.loading || this.cooldownSeconds > 0) return;
                    this.stopAudio(); this.loading = true; this.errorMsg = '';
                    try {
                        const res = await fetch(config.urls.audio, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf },
                            body: JSON.stringify({ course_id: this.selectedCourseId ? Number(this.selectedCourseId) : null, topic_title: this.topicTitle || 'Recap' }),
                        });
                        const data = await this.parseAiResponse(res);
                        this.audioData = data.audio; this.upsertSession(data.session);
                    } catch (e) { this.errorMsg = e.message; } finally { this.loading = false; }
                },

                playAudio() {
                    if (!this.audioData?.full_script || !('speechSynthesis' in window)) return;
                    if (this.audioPaused) { window.speechSynthesis.resume(); this.audioPaused = false; this.audioSpeaking = true; return; }
                    window.speechSynthesis.cancel();
                    const u = new SpeechSynthesisUtterance(this.audioData.full_script);
                    u.rate = this.audioRate;
                    u.onend = () => { this.audioSpeaking = false; this.audioPaused = false; };
                    this.audioSpeaking = true; this.audioPaused = false;
                    window.speechSynthesis.speak(u);
                },
                pauseAudio() { if ('speechSynthesis' in window && this.audioSpeaking) { window.speechSynthesis.pause(); this.audioPaused = true; } },
                stopAudio() { if ('speechSynthesis' in window) window.speechSynthesis.cancel(); this.audioSpeaking = false; this.audioPaused = false; },
                setAudioSpeed(s) { this.audioRate = s; if (this.audioSpeaking) { this.stopAudio(); this.playAudio(); } },

                loadSession(s) {
                    this.stopAudio(); this.activeSessionId = s.id;
                    if (s.course_id) this.selectedCourseId = String(s.course_id);
                    this.topicTitle = s.topic_title; this.mode = s.mode;
                    if (s.mode === 'tutor') this.tutorMessages = Array.isArray(s.messages_json) ? s.messages_json : [];
                    if (s.mode === 'quiz') { this.quizSessionId = s.id; this.quizQuestions = s.messages_json?.questions || []; this.quizAnswers = s.messages_json?.answers || {}; this.quizResult = null; }
                    if (s.mode === 'diagram') this.diagramData = s.messages_json || null;
                    if (s.mode === 'audio') this.audioData = s.messages_json || null;
                },

                async deleteSession(id, idx) {
                    const res = await fetch(`/ai-tutor/sessions/${id}`, { method: 'DELETE', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf } });
                    if (res.ok) { this.sessions.splice(idx, 1); if (this.activeSessionId === id) this.startFreshThread(); }
                },
            };
        }
    </script>
</x-app-layout>
