<x-app-layout>
    <x-slot name="title">Dashboard</x-slot>

    <x-slot name="header">
        <h1 class="text-base font-bold text-[#1B365D]">Dashboard</h1>
    </x-slot>

    @php
        $preset = $summary['preset'];
        $isCwa = $summary['grading_system'] === 'cwa';
        $primaryScore = $summary['primary_score'];
        $weightedLabel = $summary['weighted_metric_label'];
        $scaleMax = $summary['scale_max'];
        $topTasks = array_slice($weeklyChecklist, 0, 4);
        $liveClass = $todayTimetable['active_class'] ?? $todayTimetable['next_class'] ?? $todayTimetable['next_day_class'] ?? null;
    @endphp

    <div class="mx-auto max-w-6xl space-y-5">
        @if($nextExam)
            @php
                $examModel = $nextExam['exam'];
                $daysLeft = (int) $nextExam['days_remaining'];
                $countdownText = $daysLeft === 0 ? 'Today' : ($daysLeft === 1 ? 'Tomorrow' : "In {$daysLeft} Days");
            @endphp
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-teal-200/80 bg-teal-50/50 px-5 py-3">
                <div class="flex flex-wrap items-center gap-2.5 text-xs font-bold text-[#1B365D]">
                    <span class="inline-flex h-2 w-2 rounded-full bg-[#0D9488]"></span>
                    <span>
                        {{ $examModel->course->code }} {{ $examModel->exam_type_label }}
                        &bull; {{ $countdownText }}
                        @if($examModel->venue)
                            &bull; {{ $examModel->venue }}
                        @endif
                    </span>
                </div>
                <a href="{{ route('academics.index') }}" class="text-xs font-semibold text-[#0D9488] hover:underline">
                    + Exam Date
                </a>
            </div>
        @endif

        <div class="grid gap-6 md:grid-cols-3">
            <!-- CARD 1: CGPA / CWA -->
            <section class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">
                            {{ $isCwa ? 'CWA' : 'CGPA' }}
                        </span>
                        <span class="text-[11px] font-semibold text-slate-400">
                            {{ $weightedLabel ? $preset['badge'] : $preset['short_name'] }}
                        </span>
                    </div>

                    <div class="mt-4 flex items-baseline gap-1.5">
                        <span class="text-5xl font-extrabold tracking-tight text-[#1B365D]">
                            @if($primaryScore !== null)
                                {{ number_format($primaryScore, 2) }}{{ $isCwa ? '%' : '' }}
                            @else
                                —
                            @endif
                        </span>
                        @if($primaryScore !== null)
                            <span class="text-xs font-medium text-slate-400">
                                / {{ $isCwa ? '100%' : number_format($scaleMax, 2) }}
                            </span>
                        @endif
                    </div>

                    <div class="mt-4">
                        <x-classification-badge :classification="$summary['classification']" size="sm" />
                    </div>
                </div>

                <div class="mt-6 flex items-center justify-between border-t border-slate-100 pt-4 text-xs">
                    <span class="text-slate-400">{{ $summary['total_credits_earned'] }} cr</span>
                    <a href="{{ route('academics.index') }}" class="font-bold text-[#0D9488] hover:underline">
                        What-If →
                    </a>
                </div>
            </section>

            <!-- CARD 2: Today's Next Class -->
            <section class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">
                            Today's Next Class
                        </span>
                        @if($todayTimetable['status'] === 'happening_now')
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[10px] font-bold text-emerald-700">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                Live
                            </span>
                        @endif
                    </div>

                    @if($liveClass)
                        <div class="mt-5 space-y-2">
                            <p class="text-2xl font-extrabold tracking-tight text-[#1B365D]">
                                {{ $liveClass->course->code }}
                            </p>
                            <p class="text-sm font-semibold text-slate-700">
                                {{ $liveClass->formatted_time_window }}
                            </p>
                            <div class="flex flex-wrap items-center gap-2 pt-1 text-xs text-slate-500">
                                @if($liveClass->venue)
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1 font-semibold text-[#1B365D]">{{ $liveClass->venue }}</span>
                                @endif
                                @if($todayTimetable['next_day_class'] && !$todayTimetable['active_class'] && !$todayTimetable['next_class'])
                                    <span>{{ $liveClass->day_of_week }}</span>
                                @endif
                            </div>
                        </div>
                    @elseif($nextExam)
                        <div class="mt-5 space-y-2">
                            <p class="text-2xl font-extrabold tracking-tight text-[#1B365D]">
                                {{ $nextExam['exam']->course->code }}
                            </p>
                            <p class="text-sm font-semibold text-[#0D9488]">
                                {{ $nextExam['days_remaining'] }}d {{ $nextExam['hours_remaining'] }}h
                            </p>
                            @if($nextExam['exam']->venue)
                                <span class="inline-block rounded-lg bg-slate-100 px-2.5 py-1 text-xs font-semibold text-[#1B365D]">{{ $nextExam['exam']->venue }}</span>
                            @endif
                        </div>
                    @else
                        <div class="mt-8">
                            <p class="text-sm font-semibold text-slate-400">No classes scheduled</p>
                        </div>
                    @endif
                </div>

                <div class="mt-6 flex items-center justify-between border-t border-slate-100 pt-4 text-xs">
                    @if($nextExam)
                        <span class="truncate text-slate-400">Exam: {{ $nextExam['exam']->course->code }} ({{ $nextExam['days_remaining'] }}d){{ $nextExam['exam']->venue ? ' · ' . $nextExam['exam']->venue : '' }}</span>
                    @else
                        <span class="text-slate-400">Schedule</span>
                    @endif
                    <a href="{{ route('timetable.index') }}" class="shrink-0 font-bold text-[#0D9488] hover:underline">
                        Timetable →
                    </a>
                </div>
            </section>

            <!-- CARD 3: This Week's Tasks (Top 4 Checkboxes Only) -->
            <section
                x-data="{
                    items: @js($topTasks),
                    csrf: @js(csrf_token()),
                    saved: false,
                    timer: null,
                    async toggle(item) {
                        const prev = item.is_completed;
                        item.is_completed = !prev;
                        try {
                            const res = await fetch(item.toggle_url, {
                                method: 'PATCH',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'Accept': 'application/json',
                                    'X-CSRF-TOKEN': this.csrf
                                },
                                body: JSON.stringify({ is_completed: item.is_completed })
                            });
                            if (!res.ok) throw new Error();
                            if (item.is_completed) window.dispatchEvent(new CustomEvent('milestone-completed'));
                            this.saved = true;
                            clearTimeout(this.timer);
                            this.timer = setTimeout(() => { this.saved = false; }, 1800);
                        } catch (e) {
                            item.is_completed = prev;
                        }
                    }
                }"
                class="flex flex-col justify-between rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm"
            >
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">
                            This Week's Tasks
                        </span>
                        <span x-show="saved" x-cloak class="text-[11px] font-bold text-[#0D9488]">Saved ✓</span>
                    </div>

                    @if(empty($topTasks))
                        <div class="mt-8">
                            <p class="text-sm font-semibold text-slate-400">No tasks yet</p>
                        </div>
                    @else
                        <div class="mt-4 space-y-2.5">
                            <template x-for="item in items" :key="item.id">
                                <label class="flex cursor-pointer items-start gap-2.5 rounded-xl px-2 py-1.5 hover:bg-slate-50 transition">
                                    <input
                                        type="checkbox"
                                        :checked="item.is_completed"
                                        @change="toggle(item)"
                                        class="mt-0.5 h-4 w-4 shrink-0 cursor-pointer rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                    <div class="min-w-0 flex-1">
                                        <p
                                            :class="item.is_completed ? 'line-through text-slate-400' : 'text-slate-800'"
                                            class="truncate text-xs font-semibold"
                                            x-text="item.topic_title"
                                        ></p>
                                        <span class="text-[10px] font-semibold text-slate-400" x-text="item.course_code"></span>
                                    </div>
                                </label>
                            </template>
                        </div>
                    @endif
                </div>

                <div class="mt-6 flex items-center justify-between border-t border-slate-100 pt-4 text-xs">
                    <span class="text-slate-400">{{ $activeStudyPlans->count() }} plans</span>
                    <a href="{{ route('study-plans.index') }}" class="font-bold text-[#0D9488] hover:underline">
                        Study Plan →
                    </a>
                </div>
            </section>
        </div>
    </div>
</x-app-layout>
