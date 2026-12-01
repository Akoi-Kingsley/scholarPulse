<x-app-layout>
    <x-slot name="title">{{ $studyPlan->title }}</x-slot>

    <x-slot name="header">
        <div class="flex items-center gap-2.5 min-w-0">
            <a href="{{ route('study-plans.index') }}" class="text-xs font-semibold text-slate-400 hover:text-[#1B365D]">←</a>
            <h1 class="truncate text-base font-bold text-[#1B365D]">{{ $studyPlan->course->code }}</h1>
        </div>
    </x-slot>

    @php
        $milestonesPayload = $studyPlan->milestones->map(fn ($m) => [
            'id' => $m->id,
            'week_number' => $m->week_number,
            'topic_title' => $m->topic_title,
            'notes' => $m->notes ?? '',
            'is_completed' => $m->is_completed,
            'is_catchup' => (bool) $m->is_catchup,
            'catchup_target_date' => $m->catchup_target_date?->toDateString() ?? '',
            'catchup_date_label' => $m->catchup_target_date?->format('D, M j') ?? '',
            'minutes_logged' => $m->minutes_logged,
            'resources' => $m->resources->map(fn ($r) => [
                'id' => $r->id,
                'title' => $r->title,
                'type' => $r->resource_type,
                'url' => $r->url,
            ])->values()->all(),
            'toggle_url' => route('study-milestones.toggle', $m),
            'catchup_url' => route('study-milestones.catchup', $m),
            'update_url' => route('study-milestones.update', $m),
            'delete_url' => route('study-milestones.destroy', $m),
            'editingTitle' => false,
            'showNotes' => false,
            'saving' => false,
        ])->values()->all();
    @endphp

    <div
        x-data="fastStudyChecklist({
            progressPercent: @js($studyPlan->progress_percent),
            risk: @js($risk),
            milestones: @js($milestonesPayload),
            storeUrl: @js(route('study-milestones.store', $studyPlan)),
            csrf: @js(csrf_token()),
        })"
        @study-session-logged.window="onSessionLogged($event.detail)"
        class="mx-auto max-w-7xl space-y-6"
    >
        <!-- HEADER CARD: Course Code & Title, Progress Bar, Completed Count & Download Syllabus -->
        <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
            <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-lg bg-[#1B365D] px-2.5 py-1 text-xs font-extrabold text-white">
                            {{ $studyPlan->course->code }}
                        </span>
                        <span class="rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700">
                            {{ $studyPlan->course->credit_hours }} Credits
                        </span>
                        <span class="text-xs font-bold text-[#0D9488]" x-text="completedCount() + ' / ' + milestones.length + ' Weeks Done'"></span>
                    </div>

                    <h2 class="text-xl font-extrabold text-[#1B365D]">
                        {{ $studyPlan->course->title }}
                    </h2>

                    <div x-show="risk.is_behind" x-cloak class="inline-flex items-center gap-1.5 rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-xs font-bold text-amber-800">
                        ⚠ <span x-text="risk.label"></span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @php
                        $shareLines = ["*{$studyPlan->course->code} — {$studyPlan->course->title}* (Study Checklist)"];
                        foreach ($studyPlan->milestones as $m) {
                            $shareLines[] = ($m->is_completed ? '✅' : '⬜') . " Wk {$m->week_number}: {$m->topic_title}";
                        }
                        $planWaUrl = 'https://wa.me/?text=' . rawurlencode(implode("\n", $shareLines));
                    @endphp
                    <a
                        href="{{ $planWaUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-200 bg-emerald-50/70 px-3 py-2 text-xs font-semibold text-emerald-700 hover:bg-emerald-600 hover:text-white transition"
                    >
                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z" />
                        </svg>
                        WhatsApp Share
                    </a>
                    @if($studyPlan->file_path)
                        <a
                            href="{{ route('study-plans.download', $studyPlan) }}"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-teal-50 px-3.5 py-2 text-xs font-bold text-[#0D9488] ring-1 ring-inset ring-teal-600/20 hover:bg-teal-100 transition"
                        >
                            ⬇ Download Syllabus
                        </a>
                        @if($studyPlan->file_url)
                            <a
                                href="{{ $studyPlan->file_url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex items-center rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-[#1B365D] hover:bg-slate-50 transition"
                            >
                                View Outline ↗
                            </a>
                        @endif
                    @endif

                    <form method="POST" action="{{ route('study-plans.destroy', $studyPlan) }}" onsubmit="return confirm('Delete this study plan?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-xl border border-rose-200 bg-white px-3 py-2 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition">
                            Delete Plan
                        </button>
                    </form>
                </div>
            </div>

            <!-- Snappy Linear Progress Bar -->
            <div class="mt-5">
                <div class="flex items-center justify-between text-xs font-bold mb-1.5">
                    <span class="text-slate-500">Completion Progress</span>
                    <span class="text-[#1B365D]" x-text="progressPercent + '%'"></span>
                </div>
                <div class="h-3 w-full overflow-hidden rounded-full bg-slate-100">
                    <div
                        class="h-full rounded-full transition-all duration-300"
                        :class="risk.is_behind ? 'bg-amber-500' : 'bg-[#0D9488]'"
                        :style="'width: ' + progressPercent + '%'"
                    ></div>
                </div>
            </div>
        </div>

        <!-- MAIN WORKSPACE: Uncluttered Weekly Checklist (8 cols) + Compact Collapsible Pomodoro Side Card (4 cols) -->
        <div class="grid gap-6 lg:grid-cols-12">
            <!-- Weekly Checklist -->
            <div class="space-y-3 lg:col-span-8">
                <div class="flex items-center justify-between px-1">
                    <div class="flex items-center gap-2.5">
                        <h3 class="text-sm font-bold text-[#1B365D]">Weekly Study Checklist</h3>
                        <span
                            x-show="saveStatus === 'saving'"
                            x-cloak
                            class="inline-flex items-center rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-500"
                        >
                            Saving...
                        </span>
                        <span
                            x-show="saveStatus === 'saved'"
                            x-cloak
                            x-transition
                            class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 ring-1 ring-inset ring-emerald-600/20"
                        >
                            Saved ✓
                        </span>
                    </div>
                    <span class="text-xs text-slate-400">Auto-saves on every change</span>
                </div>

                <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
                    <template x-if="milestones.length === 0">
                        <div class="p-8 text-center text-xs text-slate-500">
                            No weekly topics yet. Add your first topic below.
                        </div>
                    </template>

                    <template x-for="(m, index) in milestones" :key="m.id">
                        <div
                            :class="m.is_completed ? 'bg-teal-50/30' : 'bg-white hover:bg-slate-50/60'"
                            class="px-5 py-3.5 transition"
                        >
                            <div class="flex items-start gap-3.5">
                                <!-- Large Clickable Checkbox -->
                                <input
                                    type="checkbox"
                                    :checked="m.is_completed"
                                    @change="toggleMilestone(m)"
                                    class="mt-0.5 h-5 w-5 cursor-pointer rounded-md border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                                >

                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex flex-1 items-center gap-2.5 min-w-0">
                                            <span class="shrink-0 rounded-md bg-[#1B365D]/10 px-2 py-0.5 text-[11px] font-bold text-[#1B365D]" x-text="'Week ' + m.week_number"></span>

                                            <!-- Click-to-Edit Inline Topic Title -->
                                            <template x-if="!m.editingTitle">
                                                <button
                                                    type="button"
                                                    @click="m.editingTitle = true; $nextTick(() => $refs['titleInput-' + m.id]?.focus())"
                                                    :class="m.is_completed ? 'line-through text-slate-400' : 'text-slate-900'"
                                                    class="truncate text-left text-sm font-semibold hover:text-[#0D9488] transition"
                                                    title="Click to edit topic inline"
                                                    x-text="m.topic_title"
                                                ></button>
                                            </template>

                                            <template x-if="m.editingTitle">
                                                <input
                                                    type="text"
                                                    :x-ref="'titleInput-' + m.id"
                                                    x-model="m.topic_title"
                                                    @input.debounce.600ms="saveInlineMilestone(m, false)"
                                                    @keydown.enter.prevent="saveInlineMilestone(m, true)"
                                                    @keydown.escape="m.editingTitle = false"
                                                    @blur="saveInlineMilestone(m, true)"
                                                    class="flex-1 rounded-lg border-[#0D9488] py-1 text-sm font-semibold text-[#1B365D] focus:ring-[#0D9488]"
                                                >
                                            </template>
                                        </div>

                                        <div class="flex shrink-0 items-center gap-2">
                                            <template x-if="!m.is_completed">
                                                <button
                                                    type="button"
                                                    @click="toggleCatchup(m)"
                                                    :class="m.is_catchup ? 'bg-amber-100 text-amber-800 ring-1 ring-amber-400/40' : 'text-slate-400 hover:bg-amber-50 hover:text-amber-700'"
                                                    class="rounded-lg px-2 py-0.5 text-[11px] font-bold transition"
                                                    :title="m.is_catchup ? 'In Weekend Catch-Up Queue (click to remove)' : 'Move missed topic to Weekend Catch-Up Queue'"
                                                    x-text="m.is_catchup ? ('Catch-Up' + (m.catchup_date_label ? ' • ' + m.catchup_date_label : '')) : 'Move to Catch-Up'"
                                                ></button>
                                            </template>

                                            <span
                                                x-show="m.minutes_logged > 0"
                                                class="rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-bold text-[#0D9488]"
                                                x-text="m.minutes_logged + 'm'"
                                            ></span>

                                            <button
                                                type="button"
                                                @click="m.showNotes = !m.showNotes"
                                                class="text-[11px] font-semibold text-slate-400 hover:text-[#0D9488]"
                                                x-text="m.notes ? 'Notes' : '+ Note'"
                                            ></button>

                                            <button
                                                type="button"
                                                @click="deleteMilestone(m, index)"
                                                class="rounded-md p-1 text-slate-300 hover:bg-rose-50 hover:text-rose-600 transition"
                                                title="Delete week"
                                                aria-label="Delete week"
                                            >
                                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                </svg>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- Linked Textbooks & YouTube Lectures -->
                                    <div x-show="m.resources && m.resources.length > 0" class="mt-2 flex flex-wrap gap-1.5">
                                        <template x-for="res in m.resources" :key="'mr-' + m.id + '-' + res.id">
                                            <a
                                                :href="res.url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1 rounded-lg bg-navy-50 px-2 py-0.5 text-[11px] font-semibold text-[#1B365D] hover:bg-teal-50 hover:text-[#0D9488] transition"
                                            >
                                                <span x-text="res.type === 'video' ? '▶' : '📚'"></span>
                                                <span class="max-w-[200px] truncate" x-text="res.title"></span>
                                                <span>↗</span>
                                            </a>
                                        </template>
                                    </div>

                                    <!-- Weekend Catch-Up Target Date Picker (when in Catch-Up Queue) -->
                                    <div x-show="m.is_catchup && !m.is_completed" x-cloak class="mt-2 flex flex-wrap items-center gap-2 rounded-lg bg-amber-50/70 px-3 py-1.5 text-[11px] text-amber-900">
                                        <span class="font-semibold">Weekend Catch-Up Target:</span>
                                        <input
                                            type="date"
                                            x-model="m.catchup_target_date"
                                            @change="updateCatchupDate(m)"
                                            class="rounded-md border-amber-300 bg-white py-0.5 text-[11px] font-semibold text-amber-900 focus:border-[#0D9488] focus:ring-[#0D9488]"
                                        >
                                    </div>

                                    <!-- Compact Expandable Notes (Silent Auto-Save on 800ms debounce) -->
                                    <div x-show="m.showNotes" x-cloak class="mt-2.5 flex items-center gap-2">
                                        <input
                                            type="text"
                                            x-model="m.notes"
                                            @input.debounce.800ms="saveInlineMilestone(m, false)"
                                            @blur="saveInlineMilestone(m, false)"
                                            @keydown.enter.prevent="saveInlineMilestone(m, false); m.showNotes = false"
                                            placeholder="Quick revision note (auto-saves as you type)..."
                                            class="flex-1 rounded-lg border-slate-200 py-1 text-xs text-slate-700 focus:border-[#0D9488] focus:ring-[#0D9488]"
                                        >
                                        <span class="shrink-0 text-[10px] font-semibold text-slate-400">Auto-saves</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>

                    <!-- Inline "+ Add Topic / Week" Footer Row -->
                    <div class="bg-slate-50/70 px-5 py-4">
                        <div x-show="!addingTopic" class="flex items-center justify-between">
                            <button
                                type="button"
                                @click="openAddTopic()"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-[#0D9488] hover:text-teal-700"
                            >
                                + Add Topic / Week
                            </button>
                            <span class="text-[11px] text-slate-400">Saves instantaneously via AJAX</span>
                        </div>

                        <form x-show="addingTopic" x-cloak @submit.prevent="submitNewTopic()" class="flex flex-col gap-2 sm:flex-row">
                            <input
                                type="number"
                                min="1"
                                max="20"
                                x-model.number="newWeek"
                                required
                                class="w-20 rounded-xl border-slate-300 py-1.5 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                title="Week Number"
                            >
                            <input
                                type="text"
                                x-model="newTitle"
                                required
                                placeholder="Enter topic title (e.g., Graph Algorithms & Dijkstra)"
                                class="flex-1 rounded-xl border-slate-300 py-1.5 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                            >
                            <div class="flex items-center gap-1.5">
                                <button type="submit" :disabled="submittingNew" class="rounded-xl bg-[#0D9488] px-4 py-1.5 text-xs font-bold text-white hover:bg-teal-700 disabled:opacity-50">
                                    Add
                                </button>
                                <button type="button" @click="addingTopic = false" class="rounded-xl px-3 py-1.5 text-xs font-semibold text-slate-500 hover:bg-slate-200/70">
                                    Cancel
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Compact Collapsible Pomodoro Side Card + Course Exams -->
            <div class="space-y-4 lg:col-span-4">
                <div x-data="{ timerExpanded: false }" class="space-y-3">
                    <button
                        type="button"
                        @click="timerExpanded = !timerExpanded"
                        class="flex w-full items-center justify-between rounded-2xl border border-slate-200 bg-white px-5 py-4 text-left shadow-2xs hover:border-teal-300 transition"
                    >
                        <div class="flex items-center gap-3">
                            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-[#1B365D] text-sm text-white">⏱</span>
                            <div>
                                <span class="block text-sm font-bold text-[#1B365D]">Focus Timer</span>
                                <span class="block text-xs text-slate-500">Pomodoro linked to {{ $studyPlan->course->code }}</span>
                            </div>
                        </div>
                        <span class="rounded-lg bg-teal-50 px-2.5 py-1 text-xs font-bold text-[#0D9488]" x-text="timerExpanded ? 'Collapse' : 'Open'"></span>
                    </button>

                    <div x-show="timerExpanded" x-cloak x-transition>
                        <x-pomodoro-timer
                            :courses="$pomodoroCourses"
                            :defaultCourseId="$studyPlan->course_id"
                        />
                    </div>
                </div>

                @if($courseExams->isNotEmpty())
                    <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs">
                        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Upcoming {{ $studyPlan->course->code }} Exams</h3>
                        <div class="mt-3 space-y-2">
                            @foreach($courseExams as $entry)
                                <div class="flex items-center justify-between rounded-xl border border-slate-100 bg-slate-50/70 px-3 py-2.5 text-xs">
                                    <div>
                                        <span class="font-bold text-[#1B365D]">{{ $entry['exam']->exam_type_label }}</span>
                                        <p class="text-[11px] text-slate-500">{{ $entry['exam']->exam_date->format('M j, g:i A') }}</p>
                                    </div>
                                    <span class="rounded-md bg-teal-100 px-2 py-0.5 text-[11px] font-bold text-teal-800">
                                        {{ $entry['days_remaining'] }}d {{ $entry['hours_remaining'] }}h
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>

    <script>
        function fastStudyChecklist(config) {
            return {
                progressPercent: config.progressPercent || 0,
                risk: config.risk || { is_behind: false, label: '' },
                milestones: config.milestones || [],
                addingTopic: false,
                submittingNew: false,
                saveStatus: '',
                saveTimer: null,
                newWeek: 1,
                newTitle: '',

                markSaved() {
                    this.saveStatus = 'saved';
                    clearTimeout(this.saveTimer);
                    this.saveTimer = setTimeout(() => { this.saveStatus = ''; }, 2400);
                },

                completedCount() {
                    return this.milestones.filter((m) => m.is_completed).length;
                },

                openAddTopic() {
                    const maxWeek = this.milestones.reduce((max, m) => Math.max(max, Number(m.week_number) || 0), 0);
                    this.newWeek = Math.min(20, maxWeek + 1);
                    this.newTitle = '';
                    this.addingTopic = true;
                },

                async toggleMilestone(milestone) {
                    const prev = milestone.is_completed;
                    milestone.is_completed = !prev;
                    this.saveStatus = 'saving';

                    try {
                        const res = await fetch(milestone.toggle_url, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({ is_completed: milestone.is_completed }),
                        });
                        if (!res.ok) throw new Error('Toggle failed');
                        const data = await res.json();
                        this.progressPercent = data.progress_percent;
                        if (data.risk) this.risk = data.risk;
                        if (milestone.is_completed) {
                            milestone.is_catchup = false;
                            window.dispatchEvent(new CustomEvent('milestone-completed'));
                        }
                        this.markSaved();
                    } catch (e) {
                        milestone.is_completed = prev;
                        this.saveStatus = '';
                    }
                },

                async toggleCatchup(milestone) {
                    const nextVal = !milestone.is_catchup;
                    this.saveStatus = 'saving';
                    try {
                        const res = await fetch(milestone.catchup_url, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({ is_catchup: nextVal }),
                        });
                        if (res.ok) {
                            const data = await res.json();
                            milestone.is_catchup = data.milestone.is_catchup;
                            milestone.catchup_target_date = data.milestone.catchup_target_date || '';
                            milestone.catchup_date_label = data.milestone.catchup_date_label || '';
                            this.markSaved();
                        }
                    } catch (e) {
                        this.saveStatus = '';
                    }
                },

                async updateCatchupDate(milestone) {
                    this.saveStatus = 'saving';
                    try {
                        const res = await fetch(milestone.catchup_url, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({
                                is_catchup: true,
                                catchup_target_date: milestone.catchup_target_date || null,
                            }),
                        });
                        if (res.ok) {
                            const data = await res.json();
                            milestone.catchup_date_label = data.milestone.catchup_date_label || '';
                            this.markSaved();
                        }
                    } catch (e) {
                        this.saveStatus = '';
                    }
                },

                async saveInlineMilestone(milestone, closeEditing = true) {
                    if (!milestone.topic_title.trim()) return;
                    if (closeEditing) milestone.editingTitle = false;
                    this.saveStatus = 'saving';
                    try {
                        const res = await fetch(milestone.update_url, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({
                                week_number: milestone.week_number,
                                topic_title: milestone.topic_title.trim(),
                                notes: milestone.notes,
                            }),
                        });
                        if (res.ok) this.markSaved();
                    } catch (e) {
                        this.saveStatus = '';
                    }
                },

                async submitNewTopic() {
                    if (!this.newTitle.trim() || this.submittingNew) return;
                    this.submittingNew = true;
                    try {
                        const res = await fetch(config.storeUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({
                                week_number: this.newWeek,
                                topic_title: this.newTitle.trim(),
                            }),
                        });
                        if (res.ok) {
                            const data = await res.json();
                            const m = data.milestone;
                            this.milestones.push({
                                id: m.id,
                                week_number: m.week_number,
                                topic_title: m.topic_title,
                                notes: m.notes || '',
                                is_completed: false,
                                is_catchup: false,
                                catchup_target_date: '',
                                catchup_date_label: '',
                                minutes_logged: 0,
                                resources: [],
                                toggle_url: `/study-milestones/${m.id}/toggle`,
                                catchup_url: `/study-milestones/${m.id}/catchup`,
                                update_url: `/study-milestones/${m.id}`,
                                delete_url: `/study-milestones/${m.id}`,
                                editingTitle: false,
                                showNotes: false,
                                saving: false,
                            });
                            this.progressPercent = data.progress_percent;
                            this.addingTopic = false;
                            this.newTitle = '';
                        }
                    } finally {
                        this.submittingNew = false;
                    }
                },

                async deleteMilestone(milestone, index) {
                    const res = await fetch(milestone.delete_url, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': config.csrf,
                        },
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.milestones.splice(index, 1);
                        this.progressPercent = data.progress_percent;
                        if (data.risk) this.risk = data.risk;
                    }
                },

                onSessionLogged(detail) {
                    const milestoneId = detail?.session?.study_milestone_id;
                    if (milestoneId && detail.milestone_minutes_logged !== undefined) {
                        const target = this.milestones.find((m) => Number(m.id) === Number(milestoneId));
                        if (target) target.minutes_logged = detail.milestone_minutes_logged;
                    }
                },
            };
        }
    </script>
</x-app-layout>
