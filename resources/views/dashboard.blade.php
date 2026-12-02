<x-app-layout>
    <x-slot name="title">Dashboard</x-slot>

    <x-slot name="header">
        <h1 class="truncate text-base font-bold text-[#1B365D]">Dashboard</h1>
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

        <div class="grid gap-4 sm:gap-6 md:grid-cols-3">
            <!-- CARD 1: CGPA / CWA -->
            <section class="flex min-w-0 flex-col justify-between overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-sm">
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">
                            {{ $isCwa ? 'CWA' : 'CGPA' }}
                        </span>
                        <span class="truncate text-[11px] font-semibold text-slate-400">
                            {{ $weightedLabel ? $preset['badge'] : $preset['short_name'] }}
                        </span>
                    </div>

                    <div class="mt-4 flex flex-wrap items-baseline gap-1.5">
                        <span class="text-4xl sm:text-5xl font-extrabold tracking-tight text-[#1B365D]">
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
            <section class="flex min-w-0 flex-col justify-between overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-sm">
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
                class="flex min-w-0 flex-col justify-between overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-5 sm:p-6 shadow-sm"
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

        <!-- INTERACTIVE UNIVERSITY GRADE-SCALE TARGET & GPA/CWA PREDICTOR -->
        <section
            x-data="dashboardGradePredictor(@js($predictorPayload))"
            class="min-w-0 overflow-hidden rounded-2xl border border-slate-200/80 bg-white p-4 sm:p-6 shadow-sm space-y-5"
        >
            <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-100 pb-4">
                <div class="min-w-0">
                    <h2 class="text-sm sm:text-base font-bold text-[#1B365D]">
                        Grade &amp; Target Predictor
                    </h2>
                    <p class="mt-0.5 text-xs text-slate-500">
                        Enter your Continuous Assessment (CA) scores to preview your live cumulative GPA/CWA and exact exam score needed per course.
                    </p>
                </div>

                <!-- University Grading Scale Switcher (UCC 4.0 GPA vs KNUST CWA %) -->
                <div class="flex flex-wrap items-center gap-2">
                    <div class="inline-flex rounded-xl border border-slate-200 bg-slate-50 p-1 text-xs font-semibold">
                        <button
                            type="button"
                            @click="switchScale('ucc')"
                            :class="scale === 'ucc' ? 'bg-[#1B365D] text-white shadow-xs' : 'text-slate-600 hover:text-[#1B365D]'"
                            class="rounded-lg px-3 py-1 transition"
                        >
                            UCC 4.0 GPA
                        </button>
                        <button
                            type="button"
                            @click="switchScale('knust')"
                            :class="scale === 'knust' ? 'bg-[#0D9488] text-white shadow-xs' : 'text-slate-600 hover:text-[#1B365D]'"
                            class="rounded-lg px-3 py-1 transition"
                        >
                            KNUST CWA (%)
                        </button>
                    </div>
                </div>
            </div>

            <!-- Live Cumulative Summary + Target Class Strip -->
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4">
                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400" x-text="scale === 'knust' ? 'Predicted Cumulative CWA' : 'Predicted Cumulative GPA'"></span>
                    <div class="mt-1.5 flex items-baseline gap-1.5">
                        <span class="text-2xl sm:text-3xl font-extrabold text-[#1B365D]" x-text="formatMetric(predictedCumulative())"></span>
                        <span class="text-xs font-semibold text-slate-400" x-text="scale === 'knust' ? '/ 100%' : '/ 4.00'"></span>
                    </div>
                    <span
                        class="mt-2 inline-flex rounded-full bg-teal-50 px-2.5 py-0.5 text-[11px] font-bold text-[#0D9488] ring-1 ring-inset ring-teal-200/80"
                        x-text="classify(predictedCumulative())"
                    ></span>
                </div>

                <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4">
                    <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Honours Benchmarks</span>
                    <div class="mt-2 space-y-1.5 text-xs">
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-600">First Class</span>
                            <span class="font-bold text-[#0D9488]" x-text="scale === 'knust' ? '≥ 70.00% (A)' : '≥ 3.60 (A: 80%+)'"></span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="font-semibold text-slate-600">2nd Class Upper</span>
                            <span class="font-bold text-[#1B365D]" x-text="scale === 'knust' ? '≥ 60.00% (B)' : '≥ 3.00 (B: 70%+)'"></span>
                        </div>
                        <div class="flex items-center justify-between gap-2 text-[11px] text-slate-400">
                            <span>Fail Grade</span>
                            <span x-text="scale === 'knust' ? 'F (< 40%)' : 'E = 0.00 (< 50%)'"></span>
                        </div>
                    </div>
                </div>

                <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4 flex flex-col justify-between gap-2">
                    <div>
                        <span class="block text-[10px] font-bold uppercase tracking-wider text-slate-400">Target Standing</span>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            <button
                                type="button"
                                @click="targetTier = 'first'"
                                :class="targetTier === 'first' ? 'bg-[#0D9488] text-white' : 'bg-white text-slate-600 border border-slate-200'"
                                class="rounded-lg px-2.5 py-1 text-[11px] font-semibold transition"
                            >
                                First Class
                            </button>
                            <button
                                type="button"
                                @click="targetTier = 'upper'"
                                :class="targetTier === 'upper' ? 'bg-[#1B365D] text-white' : 'bg-white text-slate-600 border border-slate-200'"
                                class="rounded-lg px-2.5 py-1 text-[11px] font-semibold transition"
                            >
                                2nd Class Upper
                            </button>
                        </div>
                    </div>
                    <p class="text-[11px] font-semibold text-slate-600" x-text="targetGapSummary()"></p>
                </div>
            </div>

            <!-- Per-Course CA & Required Exam Predictor Rows -->
            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Course CA &amp; Required Exam Score</span>
                    <button
                        type="button"
                        @click="addCourseRow()"
                        class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-[#1B365D] hover:border-[#0D9488] hover:text-[#0D9488] transition"
                    >
                        + Add Course
                    </button>
                </div>

                <div class="space-y-2.5">
                    <template x-for="(course, idx) in courses" :key="course.uid">
                        <div class="rounded-xl border border-slate-200/80 bg-white p-3.5 space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex min-w-0 flex-1 flex-wrap items-center gap-2">
                                    <input
                                        type="text"
                                        x-model="course.code"
                                        aria-label="Course code"
                                        placeholder="CSC 319"
                                        class="w-24 rounded-lg border-slate-200 bg-slate-50 px-2 py-1 text-xs font-bold uppercase text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                    <span class="truncate text-xs text-slate-500" x-text="course.title || 'Course'"></span>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <span
                                        :class="gradeBadgeClass(courseGrade(course))"
                                        class="rounded-md px-2 py-0.5 text-[11px] font-bold"
                                        x-text="courseGradeLabel(course)"
                                    ></span>
                                    <button
                                        type="button"
                                        x-show="courses.length > 1"
                                        @click="courses.splice(idx, 1)"
                                        class="text-xs font-semibold text-slate-400 hover:text-rose-600"
                                        aria-label="Remove course"
                                    >&times;</button>
                                </div>
                            </div>

                            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-5 sm:items-end">
                                <div>
                                    <label class="block text-[10px] font-semibold uppercase text-slate-400">Credits</label>
                                    <input
                                        type="number"
                                        min="1"
                                        max="12"
                                        x-model.number="course.credit_hours"
                                        class="mt-1 block w-full rounded-lg border-slate-200 py-1.5 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold uppercase text-slate-400" x-text="'CA (/' + course.ca_max + ')'"></label>
                                    <input
                                        type="number"
                                        min="0"
                                        :max="course.ca_max"
                                        step="0.5"
                                        x-model.number="course.ca_score"
                                        class="mt-1 block w-full rounded-lg border-slate-200 py-1.5 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                </div>
                                <div>
                                    <label class="block text-[10px] font-semibold uppercase text-slate-400" x-text="'Est. Exam (/' + (100 - course.ca_max) + ')'"></label>
                                    <input
                                        type="number"
                                        min="0"
                                        :max="100 - course.ca_max"
                                        step="0.5"
                                        x-model.number="course.exam_score"
                                        class="mt-1 block w-full rounded-lg border-slate-200 py-1.5 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                </div>
                                <div class="rounded-lg border border-teal-100 bg-teal-50/60 px-2.5 py-1.5">
                                    <span class="block text-[10px] font-semibold text-teal-800">For 1st Class</span>
                                    <span
                                        class="text-xs font-extrabold"
                                        :class="examNeeded(course, 'first').reachable ? 'text-[#0D9488]' : 'text-rose-600'"
                                        x-text="examNeeded(course, 'first').label"
                                    ></span>
                                </div>
                                <div class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5">
                                    <span class="block text-[10px] font-semibold text-slate-600">For 2nd Upper</span>
                                    <span
                                        class="text-xs font-extrabold"
                                        :class="examNeeded(course, 'upper').reachable ? 'text-[#1B365D]' : 'text-rose-600'"
                                        x-text="examNeeded(course, 'upper').label"
                                    ></span>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </section>
    </div>

    <script>
        function dashboardGradePredictor(payload) {
            const defaultScale = payload.default_scale === 'knust' ? 'knust' : 'ucc';
            const initialCaMax = defaultScale === 'knust' ? 30 : 40;
            const seededCourses = Array.isArray(payload.courses) && payload.courses.length > 0
                ? payload.courses.map((c, idx) => ({
                    uid: 'c-' + (c.id || idx),
                    code: c.code || ('CRS ' + (101 + idx)),
                    title: c.title || '',
                    credit_hours: Math.max(1, Number(c.credit_hours) || 3),
                    ca_max: Number(c.ca_max) === 30 ? 30 : 40,
                    ca_score: Number(c.ca_score) || 0,
                    exam_score: Number(c.exam_score) || 0,
                }))
                : [{
                    uid: 'sample-1',
                    code: 'CSC 301',
                    title: 'Sample Course',
                    credit_hours: 3,
                    ca_max: initialCaMax,
                    ca_score: initialCaMax === 30 ? 22 : 28,
                    exam_score: initialCaMax === 30 ? 50 : 45,
                }];

            const UCC_SCALE = [
                { grade: 'A',  min: 80, point: 4.0 },
                { grade: 'B+', min: 75, point: 3.5 },
                { grade: 'B',  min: 70, point: 3.0 },
                { grade: 'C+', min: 65, point: 2.5 },
                { grade: 'C',  min: 60, point: 2.0 },
                { grade: 'D+', min: 55, point: 1.5 },
                { grade: 'D',  min: 50, point: 1.0 },
                { grade: 'E',  min: 0,  point: 0.0 },
            ];

            const KNUST_SCALE = [
                { grade: 'A', min: 70 },
                { grade: 'B', min: 60 },
                { grade: 'C', min: 50 },
                { grade: 'D', min: 40 },
                { grade: 'F', min: 0  },
            ];

            return {
                scale: defaultScale,
                targetTier: 'first',
                priorCredits: Math.max(0, Number(payload.prior_credits) || 0),
                priorScore: payload.prior_score !== null && payload.prior_score !== undefined ? Number(payload.prior_score) : null,
                courses: seededCourses,

                switchScale(newScale) {
                    this.scale = newScale;
                    const newCaMax = newScale === 'knust' ? 30 : 40;
                    const newExamMax = 100 - newCaMax;
                    this.courses.forEach((c) => {
                        const caRatio = c.ca_max > 0 ? Math.min(1, Math.max(0, Number(c.ca_score || 0) / c.ca_max)) : 0.7;
                        const examRatio = (100 - c.ca_max) > 0 ? Math.min(1, Math.max(0, Number(c.exam_score || 0) / (100 - c.ca_max))) : 0.75;
                        c.ca_max = newCaMax;
                        c.ca_score = +(caRatio * newCaMax).toFixed(1);
                        c.exam_score = +(examRatio * newExamMax).toFixed(1);
                    });
                },

                addCourseRow() {
                    const caMax = this.scale === 'knust' ? 30 : 40;
                    this.courses.push({
                        uid: 'row-' + Date.now() + '-' + Math.random(),
                        code: 'CRS ' + (100 + this.courses.length + 1),
                        title: 'New Course',
                        credit_hours: 3,
                        ca_max: caMax,
                        ca_score: caMax === 30 ? 21 : 28,
                        exam_score: caMax === 30 ? 49 : 44,
                    });
                },

                totalScore(course) {
                    const caMax = Number(course.ca_max) || 40;
                    const examMax = 100 - caMax;
                    const ca = Math.max(0, Math.min(caMax, Number(course.ca_score) || 0));
                    const exam = Math.max(0, Math.min(examMax, Number(course.exam_score) || 0));
                    return +(ca + exam).toFixed(1);
                },

                courseGrade(course) {
                    const score = this.totalScore(course);
                    if (this.scale === 'knust') {
                        for (const b of KNUST_SCALE) {
                            if (score >= b.min) return { grade: b.grade, value: score };
                        }
                        return { grade: 'F', value: score };
                    }
                    for (const b of UCC_SCALE) {
                        if (score >= b.min) return { grade: b.grade, value: b.point };
                    }
                    return { grade: 'E', value: 0.0 };
                },

                courseGradeLabel(course) {
                    const score = this.totalScore(course);
                    const g = this.courseGrade(course);
                    return this.scale === 'knust'
                        ? `${g.grade} · ${score.toFixed(0)}%`
                        : `${g.grade} · ${g.value.toFixed(2)}`;
                },

                gradeBadgeClass(g) {
                    if (g.grade === 'A') return 'bg-emerald-50 text-emerald-700 ring-1 ring-inset ring-emerald-200';
                    if (g.grade === 'B+' || g.grade === 'B') return 'bg-teal-50 text-[#0D9488] ring-1 ring-inset ring-teal-200';
                    if (g.grade === 'E' || g.grade === 'F') return 'bg-rose-50 text-rose-700 ring-1 ring-inset ring-rose-200';
                    return 'bg-slate-100 text-slate-700';
                },

                examNeeded(course, tier) {
                    const caMax = Number(course.ca_max) || 40;
                    const examMax = 100 - caMax;
                    const ca = Math.max(0, Math.min(caMax, Number(course.ca_score) || 0));
                    const threshold = this.scale === 'knust'
                        ? (tier === 'first' ? 70 : 60)
                        : (tier === 'first' ? 80 : 70);
                    const needed = +(threshold - ca).toFixed(1);
                    if (needed <= 0) {
                        return { reachable: true, label: 'Secured ✓' };
                    }
                    if (needed > examMax) {
                        return { reachable: false, label: `Unreachable (>${examMax})` };
                    }
                    return { reachable: true, label: `${needed} / ${examMax}` };
                },

                predictedCumulative() {
                    let weighted = 0;
                    let credits = 0;

                    // Include compatible prior baseline if prior score matches active scale range
                    if (this.priorCredits > 0 && this.priorScore !== null) {
                        const isCompatible = this.scale === 'knust' ? this.priorScore > 5 : this.priorScore <= 5;
                        if (isCompatible) {
                            weighted += this.priorCredits * this.priorScore;
                            credits += this.priorCredits;
                        }
                    }

                    for (const c of this.courses) {
                        const cr = Math.max(1, Number(c.credit_hours) || 0);
                        const val = this.courseGrade(c).value;
                        weighted += cr * val;
                        credits += cr;
                    }

                    if (credits <= 0) return null;
                    return +(weighted / credits).toFixed(2);
                },

                classify(score) {
                    if (score === null || score === undefined) return 'Enter scores';
                    if (this.scale === 'knust') {
                        if (score >= 70) return 'First Class';
                        if (score >= 60) return 'Second Class Upper';
                        if (score >= 50) return 'Second Class Lower';
                        if (score >= 45) return 'Pass';
                        return 'Fail';
                    }
                    if (score >= 3.60) return 'First Class';
                    if (score >= 3.00) return 'Second Class Upper';
                    if (score >= 2.50) return 'Second Class Lower';
                    if (score >= 2.00) return 'Third Class';
                    if (score >= 1.00) return 'Pass';
                    return 'Fail';
                },

                formatMetric(score) {
                    if (score === null || score === undefined) return '—';
                    return this.scale === 'knust' ? score.toFixed(2) + '%' : score.toFixed(2);
                },

                targetGapSummary() {
                    const current = this.predictedCumulative();
                    if (current === null) return 'Add your CA scores below to see your target standing.';
                    const target = this.scale === 'knust'
                        ? (this.targetTier === 'first' ? 70.0 : 60.0)
                        : (this.targetTier === 'first' ? 3.60 : 3.00);
                    const label = this.targetTier === 'first' ? 'First Class' : 'Second Class Upper';
                    if (current >= target) {
                        return `On track for ${label} (+${(current - target).toFixed(2)}${this.scale === 'knust' ? '%' : ''} buffer).`;
                    }
                    return `${(target - current).toFixed(2)}${this.scale === 'knust' ? '%' : ''} below ${label} — raise exam scores below.`;
                },
            };
        }
    </script>
</x-app-layout>
