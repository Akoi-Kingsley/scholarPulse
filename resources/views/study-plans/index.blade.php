<x-app-layout>
    <x-slot name="title">Study Plan</x-slot>

    <x-slot name="header">
        <h1 class="text-base font-bold text-[#1B365D]">Study Plan</h1>
    </x-slot>

    <div
        x-data="studyPlansWorkspace({
            stats: @js($studyStats),
            courses: @js($courses->map(fn($c) => ['id' => $c->id, 'code' => $c->code, 'title' => $c->title, 'term' => $c->academicTerm->full_label])->values()),
            catchup: @js($catchupMilestones->map(fn($m) => [
                'id' => $m->id,
                'plan_id' => $m->study_plan_id,
                'course_code' => $m->studyPlan->course->code,
                'plan_url' => route('study-plans.show', $m->studyPlan),
                'week_number' => $m->week_number,
                'topic_title' => $m->topic_title,
                'target_label' => $m->catchup_target_date?->format('D, M j') ?? 'Weekend',
                'clear_url' => route('study-milestones.clear-catchup', $m),
            ])->values()),
            csrf: @js(csrf_token()),
        })"
        @study-session-logged.window="onSessionLogged($event.detail)"
        class="mx-auto max-w-5xl space-y-6"
    >
        <!-- Compact Top Tabs: Checklist | Catch-Up | Timer | Exams -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="inline-flex rounded-xl border border-slate-200/80 bg-white p-1">
                <button
                    type="button"
                    @click="activeTab = 'checklist'"
                    :class="activeTab === 'checklist' ? 'bg-[#1B365D] text-white' : 'text-slate-600 hover:text-[#1B365D]'"
                    class="rounded-lg px-3.5 py-1.5 text-xs font-semibold transition"
                >
                    Checklists
                </button>
                <button
                    type="button"
                    @click="activeTab = 'catchup'"
                    :class="activeTab === 'catchup' ? 'bg-[#1B365D] text-white' : 'text-slate-600 hover:text-[#1B365D]'"
                    class="inline-flex items-center gap-1.5 rounded-lg px-3.5 py-1.5 text-xs font-semibold transition"
                >
                    Catch-Up
                    <span x-show="catchupQueue.length > 0" class="rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-bold text-amber-800" x-text="catchupQueue.length"></span>
                </button>
                <button
                    type="button"
                    @click="activeTab = 'timer'"
                    :class="activeTab === 'timer' ? 'bg-[#1B365D] text-white' : 'text-slate-600 hover:text-[#1B365D]'"
                    class="rounded-lg px-3.5 py-1.5 text-xs font-semibold transition"
                >
                    Timer
                </button>
                <button
                    type="button"
                    @click="activeTab = 'exams'"
                    :class="activeTab === 'exams' ? 'bg-[#1B365D] text-white' : 'text-slate-600 hover:text-[#1B365D]'"
                    class="rounded-lg px-3.5 py-1.5 text-xs font-semibold transition"
                >
                    Exams ({{ $upcomingExams->count() }})
                </button>
            </div>

            <div class="flex items-center gap-2">
                <button
                    type="button"
                    x-show="activeTab === 'exams'"
                    x-cloak
                    @click="examModalOpen = true"
                    :disabled="courses.length === 0"
                    class="rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-50 transition"
                >
                    + Exam
                </button>
                <button
                    type="button"
                    x-show="activeTab !== 'exams'"
                    @click="openCreatorModal()"
                    :disabled="courses.length === 0"
                    class="rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-50 transition"
                >
                    + Add
                </button>
            </div>
        </div>

        <!-- TAB 1: PURE CHECKLIST PLANS -->
        <section x-show="activeTab === 'checklist'" class="space-y-4">
            @if($courses->isEmpty())
                <div class="rounded-2xl border border-slate-200/80 bg-white p-12 text-center">
                    <p class="text-sm font-bold text-[#1B365D]">No courses yet</p>
                    <a href="{{ route('academics.index') }}" class="mt-3 inline-flex rounded-xl bg-[#1B365D] px-4 py-2 text-xs font-semibold text-white">Add</a>
                </div>
            @elseif($studyPlans->isEmpty())
                <div class="rounded-2xl border border-slate-200/80 bg-white p-12 text-center">
                    <p class="text-sm font-bold text-[#1B365D]">No checklists yet</p>
                    <button type="button" @click="openCreatorModal()" class="mt-3 inline-flex rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white">Add</button>
                </div>
            @else
                <div class="grid gap-4 sm:grid-cols-2">
                    @foreach($studyPlans as $item)
                        @php
                            $plan = $item['plan'];
                            $waLines = ["*{$plan->course->code} — {$plan->title}* ({$plan->progress_percent}% done)"];
                            foreach ($plan->milestones->take(10) as $m) {
                                $waLines[] = ($m->is_completed ? '✅' : '⬜') . " Wk {$m->week_number}: {$m->topic_title}";
                            }
                            $waUrl = 'https://wa.me/?text=' . rawurlencode(implode("\n", $waLines));
                        @endphp
                        <div class="group flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm hover:border-[#0D9488] transition">
                            <a href="{{ route('study-plans.show', $plan) }}" class="block">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="rounded-md bg-[#1B365D] px-2 py-0.5 text-[11px] font-bold text-white">{{ $plan->course->code }}</span>
                                    <span id="plan-progress-{{ $plan->id }}" class="text-base font-extrabold text-[#1B365D]">{{ $plan->progress_percent }}%</span>
                                </div>
                                <h2 class="mt-3 truncate text-sm font-bold text-[#1B365D] group-hover:text-[#0D9488] transition">{{ $plan->title }}</h2>
                                <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-slate-100">
                                    <div id="plan-bar-{{ $plan->id }}" class="h-full rounded-full bg-[#0D9488]" style="width: {{ $plan->progress_percent }}%"></div>
                                </div>
                            </a>
                            <div class="mt-4 flex items-center justify-between gap-2 text-xs text-slate-400">
                                <span>{{ $item['completed_count'] }}/{{ $item['total_count'] }} Weeks Done</span>
                                <div class="flex items-center gap-3">
                                    <a
                                        href="{{ $waUrl }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        title="Share checklist on WhatsApp"
                                        aria-label="Share {{ $plan->course->code }} checklist on WhatsApp"
                                        class="inline-flex items-center gap-1 font-semibold text-emerald-700 hover:underline"
                                    >
                                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z" />
                                        </svg>
                                        Share
                                    </a>
                                    <a href="{{ route('study-plans.show', $plan) }}" class="font-semibold text-[#0D9488] hover:underline">Open →</a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <!-- TAB 2: WEEKEND CATCH-UP QUEUE -->
        <section x-show="activeTab === 'catchup'" x-cloak class="rounded-2xl border border-slate-200/80 bg-white p-6">
            <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                <h2 class="text-sm font-bold text-[#1B365D]">Weekend Catch-Up Queue</h2>
                <span x-show="clearStatus" x-cloak class="text-xs font-bold text-[#0D9488]" x-text="clearStatus"></span>
            </div>

            <template x-if="catchupQueue.length === 0">
                <p class="py-10 text-center text-xs text-slate-400">Queue empty</p>
            </template>

            <div x-show="catchupQueue.length > 0" class="mt-4 divide-y divide-slate-100">
                <template x-for="(item, idx) in catchupQueue" :key="item.id">
                    <div class="flex items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <div class="flex items-center gap-2">
                                <span class="rounded bg-[#1B365D] px-1.5 py-0.5 text-[10px] font-bold text-white" x-text="item.course_code"></span>
                                <span class="text-[11px] text-slate-400" x-text="'W' + item.week_number + ' · ' + item.target_label"></span>
                            </div>
                            <a :href="item.plan_url" class="mt-1 block truncate text-sm font-semibold text-slate-800 hover:text-[#0D9488]" x-text="item.topic_title"></a>
                        </div>
                        <button
                            type="button"
                            @click="markCleared(item, idx)"
                            class="shrink-0 rounded-xl bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700 transition"
                        >
                            Clear
                        </button>
                    </div>
                </template>
            </div>
        </section>

        <!-- TAB 3: POMODORO FOCUS TIMER -->
        <section x-show="activeTab === 'timer'" x-cloak class="mx-auto max-w-lg">
            <x-pomodoro-timer :courses="$pomodoroCourses" />
        </section>

        <!-- TAB 4: UPCOMING EXAMS -->
        <section x-show="activeTab === 'exams'" x-cloak class="rounded-2xl border border-slate-200/80 bg-white p-6">
            @if($upcomingExams->isEmpty())
                <div class="py-10 text-center">
                    <p class="text-sm font-bold text-[#1B365D]">No exams scheduled</p>
                    <button type="button" @click="examModalOpen = true" :disabled="courses.length === 0" class="mt-3 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white">Add</button>
                </div>
            @else
                <div class="divide-y divide-slate-100">
                    @foreach($upcomingExams as $entry)
                        @php $exam = $entry['exam']; @endphp
                        <div class="flex items-center justify-between gap-4 py-3.5">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2">
                                    <span class="rounded bg-[#1B365D] px-2 py-0.5 text-[10px] font-bold text-white">{{ $exam->course->code }}</span>
                                    <span class="text-xs font-bold text-slate-800">{{ $exam->exam_type_label }}</span>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $exam->exam_date->format('D, M j · g:i A') }}
                                    @if($exam->venue) · {{ $exam->venue }} @endif
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="text-base font-extrabold text-[#0D9488]">{{ $entry['days_remaining'] }}d {{ $entry['hours_remaining'] }}h</span>
                                <form method="POST" action="{{ route('exam-schedules.destroy', $exam) }}" onsubmit="return confirm('Delete exam?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="text-slate-400 hover:text-rose-600">&times;</button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <!-- MODAL: New Study Plan -->
        <div x-show="creatorOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="creatorOpen = false" class="flex max-h-[90vh] w-full max-w-lg flex-col rounded-2xl bg-white overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-sm font-bold text-[#1B365D]">New Study Plan</h3>
                    <button type="button" @click="creatorOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
                </div>

                <form method="POST" action="{{ route('study-plans.store') }}" enctype="multipart/form-data" class="flex-1 overflow-y-auto p-6 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700">Course</label>
                            <select name="course_id" x-model.number="selectedCourseId" @change="syncDefaultTitle()" required class="mt-1 block w-full rounded-xl border-slate-200 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <template x-for="course in courses" :key="course.id">
                                    <option :value="course.id" x-text="course.code + ' — ' + course.title"></option>
                                </template>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Hrs / Week</label>
                            <input type="number" name="target_weekly_hours" step="0.5" min="0.5" max="60" value="4.0" class="mt-1 block w-full rounded-xl border-slate-200 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Title</label>
                        <input type="text" name="title" x-model="planTitle" required class="mt-1 block w-full rounded-xl border-slate-200 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <label :class="templateWeeks === 12 ? 'border-[#0D9488] bg-teal-50/50' : 'border-slate-200'" class="cursor-pointer rounded-xl border px-3.5 py-2.5 text-xs font-bold text-[#1B365D]">
                            <input type="radio" name="template_weeks" value="12" x-model.number="templateWeeks" class="mr-2 text-[#0D9488]">12 Weeks
                        </label>
                        <label :class="templateWeeks === 14 ? 'border-[#0D9488] bg-teal-50/50' : 'border-slate-200'" class="cursor-pointer rounded-xl border px-3.5 py-2.5 text-xs font-bold text-[#1B365D]">
                            <input type="radio" name="template_weeks" value="14" x-model.number="templateWeeks" class="mr-2 text-[#0D9488]">14 Weeks
                        </label>
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-semibold text-slate-700">Syllabus File (Optional)</label>
                            <button type="button" x-show="selectedFileName" x-cloak @click="clearOutlineFile()" class="text-[11px] font-semibold text-rose-600">Clear</button>
                        </div>
                        <input type="file" name="syllabus_file" x-ref="syllabusFileInput" accept=".pdf,.doc,.docx,.txt,.jpg,.jpeg,.png" @change="validateOutlineFile($event)" class="mt-1.5 block w-full text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-[#1B365D] file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white">
                        <p x-show="fileSizeError" x-cloak class="mt-1.5 text-xs font-semibold text-rose-600" x-text="fileSizeError"></p>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Topics (Optional, 1 per line)</label>
                        <textarea name="raw_text" rows="3" class="mt-1 block w-full rounded-xl border-slate-200 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="creatorOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-500">Cancel</button>
                        <button type="submit" :disabled="Boolean(fileSizeError)" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-40">Save</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Add Exam -->
        <div x-show="examModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="examModalOpen = false" class="w-full max-w-md rounded-2xl bg-white overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-sm font-bold text-[#1B365D]">Add Exam</h3>
                    <button type="button" @click="examModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
                </div>
                <form method="POST" action="{{ route('exam-schedules.store') }}" class="p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Course</label>
                        <select name="course_id" required class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                            @foreach($courses as $c)
                                <option value="{{ $c->id }}">{{ $c->code }} — {{ $c->title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Type</label>
                        <select name="exam_type" required class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                            <option value="quiz">Quiz</option>
                            <option value="midsem" selected>Mid-Semester</option>
                            <option value="final">Final</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Date &amp; Time</label>
                        <input type="datetime-local" name="exam_date" required value="{{ now()->addDays(7)->format('Y-m-d\T09:00') }}" class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Venue</label>
                        <input type="text" name="venue" placeholder="NLT 6" class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="examModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-500">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function studyPlansWorkspace(config) {
            return {
                activeTab: 'checklist',
                stats: config.stats,
                courses: config.courses || [],
                catchupQueue: config.catchup || [],
                clearStatus: '',
                creatorOpen: false,
                examModalOpen: false,
                selectedCourseId: config.courses && config.courses.length ? config.courses[0].id : '',
                planTitle: '',
                templateWeeks: 12,
                selectedFileName: '',
                fileSizeError: '',

                openCreatorModal() {
                    this.syncDefaultTitle();
                    this.fileSizeError = '';
                    this.creatorOpen = true;
                },

                validateOutlineFile(event) {
                    const file = event.target.files[0];
                    if (!file) { this.selectedFileName = ''; this.fileSizeError = ''; return; }
                    this.selectedFileName = file.name;
                    this.fileSizeError = file.size > 20 * 1024 * 1024 ? 'Max 20MB file size.' : '';
                },

                clearOutlineFile() {
                    this.selectedFileName = '';
                    this.fileSizeError = '';
                    if (this.$refs.syllabusFileInput) this.$refs.syllabusFileInput.value = '';
                },

                syncDefaultTitle() {
                    const c = this.courses.find((item) => Number(item.id) === Number(this.selectedCourseId));
                    if (c) this.planTitle = `${c.code} Study Plan`;
                },

                async markCleared(item, idx) {
                    const res = await fetch(item.clear_url, {
                        method: 'PATCH',
                        headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': config.csrf }
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.catchupQueue.splice(idx, 1);
                        const pctEl = document.getElementById('plan-progress-' + data.plan_id);
                        if (pctEl) pctEl.textContent = data.progress_percent + '%';
                        const barEl = document.getElementById('plan-bar-' + data.plan_id);
                        if (barEl) barEl.style.width = data.progress_percent + '%';
                        this.clearStatus = 'Cleared ✓';
                        window.dispatchEvent(new CustomEvent('milestone-completed'));
                        setTimeout(() => { this.clearStatus = ''; }, 2000);
                    }
                },

                onSessionLogged(detail) {
                    if (detail?.study_stats) this.stats = detail.study_stats;
                },
            };
        }
    </script>
</x-app-layout>
