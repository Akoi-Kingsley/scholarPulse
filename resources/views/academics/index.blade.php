<x-app-layout>
    <x-slot name="title">Grades</x-slot>

    <x-slot name="header">
        <h1 class="text-base font-bold text-[#1B365D]">Grades</h1>
    </x-slot>

    @php
        $isCwa = $summary['grading_system'] === 'cwa';
        $priorBaseline = $summary['prior_baseline'];
        $existingLevels = collect($summary['levels'])->pluck('level')->all();
        $levelTabs = collect([100, 200, 300, 400])
            ->merge($existingLevels)
            ->push((int) ($user->current_level ?: 100))
            ->unique()
            ->sort()
            ->values()
            ->all();
        $gradeOptions = collect($preset['grade_scale'])->map(fn ($band) => [
            'grade' => $band['grade'],
            'label' => $band['grade'] . ' (' . number_format($band['point'], 2) . ')',
            'score' => $band['midpoint'],
        ])->push([
            'grade' => $preset['incomplete_grade'],
            'label' => $preset['incomplete_grade'] . ' — Incomplete (Excluded)',
            'score' => null,
        ])->all();
    @endphp

    <div
        x-data="academicScenarioWorkspace(@js($simulatorPayload))"
        class="mx-auto max-w-7xl space-y-6"
    >
        <!-- CLEAN LIVE CGPA/CWA BAR + COLLAPSIBLE WHAT-IF DRAWER -->
        <section x-data="{ whatIfOpen: false }" class="rounded-2xl border border-slate-200/80 bg-white shadow-sm overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-4 px-6 py-5">
                <div class="flex flex-wrap items-center gap-5">
                    <div>
                        <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">
                            {{ $isCwa ? 'CWA' : 'CGPA' }}
                        </span>
                        <span class="text-3xl font-extrabold tracking-tight text-[#1B365D]" x-text="formatScore(projectedScore())"></span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <span class="rounded-full bg-teal-50 px-3 py-1 text-xs font-bold text-[#0D9488]" x-text="classify(projectedScore()).label"></span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-semibold text-slate-600">{{ $preset['badge'] }}</span>
                        <span class="text-xs text-slate-400" x-text="projectedCredits() + ' cr'"></span>
                        @if($priorBaseline['has_baseline'])
                            <button
                                type="button"
                                @click="openPastResultsModal('summary')"
                                class="rounded-full border border-teal-200 bg-teal-50/70 px-2.5 py-0.5 text-[11px] font-semibold text-[#0D9488] hover:bg-teal-100 transition"
                            >
                                Prior: {{ $priorBaseline['average_score'] !== null ? number_format($priorBaseline['average_score'], 2) . ($isCwa ? '%' : '') : 'Set' }}{{ $priorBaseline['credits'] > 0 ? ' • ' . $priorBaseline['credits'] . ' cr' : '' }}
                            </button>
                        @endif
                        <span x-show="autoSaveStatus === 'saved'" x-cloak class="text-xs font-bold text-[#0D9488]">Saved ✓</span>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="openPastResultsModal('summary')"
                        class="rounded-xl border border-[#0D9488]/30 bg-teal-50/60 px-3.5 py-2 text-xs font-semibold text-[#0D9488] hover:bg-[#0D9488] hover:text-white transition"
                    >
                        Add Past Results
                    </button>
                    <button
                        type="button"
                        @click="examDateModalOpen = true"
                        class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-[#1B365D] hover:border-[#0D9488] hover:text-[#0D9488] transition"
                    >
                        + Exam Date
                    </button>
                    <button
                        type="button"
                        @click="whatIfOpen = !whatIfOpen"
                        :class="whatIfOpen ? 'bg-[#0D9488] text-white' : 'border border-slate-200 bg-white text-[#1B365D] hover:bg-slate-50'"
                        class="rounded-xl px-3.5 py-2 text-xs font-semibold transition"
                    >
                        What-If
                    </button>
                    <form
                        method="POST"
                        action="{{ route('academics.new-semester') }}"
                        onsubmit="return confirm('Archive your current active semester into history and open a fresh New Semester?')"
                    >
                        @csrf
                        <button
                            type="submit"
                            class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-[#1B365D] hover:bg-slate-50 transition"
                        >
                            New Semester
                        </button>
                    </form>
                    <button
                        type="button"
                        @click="openAddTermModal(activeLevel === 'all' ? currentLevel : activeLevel)"
                        class="rounded-xl bg-[#1B365D] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#152B4A] transition"
                    >
                        + Term
                    </button>
                </div>
            </div>

            <!-- Collapsible What-If Planner Body -->
            <div x-show="whatIfOpen" x-cloak x-transition class="border-t border-slate-100">
                <div class="bg-slate-50/70 px-6 py-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100">
                    <div class="flex items-center gap-4 text-xs">
                        <span class="text-slate-500">Baseline: <strong class="text-slate-800" x-text="formatScore(baselineScore())"></strong></span>
                        <span class="text-slate-400">→</span>
                        <span class="text-slate-500">Projected: <strong class="text-[#0D9488]" x-text="formatScore(projectedScore())"></strong></span>
                        <template x-if="scenarioDelta() !== null">
                            <span
                                :class="scenarioDelta() > 0 ? 'text-emerald-700' : (scenarioDelta() < 0 ? 'text-rose-700' : 'text-slate-500')"
                                class="font-bold"
                                x-text="(scenarioDelta() > 0 ? '+' : '') + scenarioDelta().toFixed(2)"
                            ></span>
                        </template>
                    </div>
                    <div class="flex items-center gap-2">
                        <label class="inline-flex cursor-pointer items-center gap-1.5 text-xs font-semibold text-slate-600">
                            <input type="checkbox" x-model="autoSaveOfficial" class="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]">
                            Auto-Save
                        </label>
                        <input
                            id="target_check_input"
                            type="number"
                            step="0.01"
                            min="0"
                            :max="scaleMax"
                            x-model.number="targetCheck"
                            placeholder="Target"
                            class="w-20 rounded-lg border-slate-200 py-1 text-right text-xs font-bold text-[#1B365D]"
                        >
                        <button type="button" @click="showCaHelper = !showCaHelper" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold text-slate-600 hover:bg-slate-50">CA Calc</button>
                    </div>
                </div>

                <!-- Interactive Scenario Controls Body -->
                <div class="p-6 space-y-5">
                    <!-- Pending / Active Courses Grade Pills -->
                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Simulate Grades</h3>
                            <button
                                type="button"
                                @click="showCompletedTweaks = !showCompletedTweaks"
                                class="text-xs font-semibold text-[#0D9488] hover:underline"
                                x-text="showCompletedTweaks ? 'Hide Completed' : 'Completed (' + completedCoursesFlat().length + ')'"
                            ></button>
                        </div>

                    <template x-if="pendingCoursesFlat().length === 0">
                        <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50/70 px-4 py-4 text-xs text-slate-500">
                            All saved courses already have final grades. Add a hypothetical course below or click <strong>Also Simulate Completed Courses</strong> to model grade changes.
                        </div>
                    </template>

                    <div class="space-y-2.5" x-show="pendingCoursesFlat().length > 0">
                        <template x-for="course in pendingCoursesFlat()" :key="'pending-' + course.id">
                            <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 lg:flex-row lg:items-center lg:justify-between">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded bg-[#1B365D] px-2 py-0.5 text-xs font-bold text-white" x-text="course.code"></span>
                                        <span class="text-xs font-bold text-slate-800" x-text="course.title"></span>
                                        <span class="rounded bg-white px-2 py-0.5 text-[11px] font-semibold text-slate-600 ring-1 ring-slate-200" x-text="course.credit_hours + ' cr'"></span>
                                        <span x-show="course.grade === 'IC' || course.grade === 'I'" class="rounded-full bg-slate-200 px-2 py-0.5 text-[10px] font-bold text-slate-700">
                                            Incomplete (Excluded)
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-[11px] text-slate-500" x-text="course.term_label"></p>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    <template x-for="g in pillGrades" :key="'pill-' + course.id + '-' + g">
                                        <button
                                            type="button"
                                            @click="setCourseScenarioGrade(course.id, g)"
                                            :class="getScenarioGrade(course) === g
                                                ? (g === 'IC' ? 'bg-slate-700 text-white ring-slate-700' : (g === 'E' ? 'bg-rose-600 text-white ring-rose-600' : 'bg-[#0D9488] text-white ring-[#0D9488]'))
                                                : 'bg-white text-slate-700 ring-slate-200 hover:bg-teal-50'"
                                            class="rounded-lg px-2.5 py-1 text-xs font-bold ring-1 ring-inset transition"
                                            x-text="g"
                                        ></button>
                                    </template>
                                    <input
                                        x-show="gradingSystem === 'cwa'"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.5"
                                        placeholder="Score %"
                                        :value="getScenarioScore(course) ?? ''"
                                        @input="setCourseScenarioScore(course.id, $event.target.value)"
                                        class="ml-1 w-20 rounded-lg border-slate-300 py-1 text-xs font-bold text-[#1B365D]"
                                    >
                                    <button
                                        type="button"
                                        x-show="overrides[course.id] !== undefined"
                                        @click="clearOverride(course.id)"
                                        class="ml-1 text-[11px] font-semibold text-slate-400 hover:text-rose-600"
                                        title="Clear simulation for this course"
                                    >
                                        Clear
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Optional Completed Courses Simulation Drawer -->
                <div x-show="showCompletedTweaks" x-cloak x-transition class="rounded-xl border border-slate-200 bg-slate-50/40 p-4 space-y-2.5">
                    <p class="text-xs font-bold text-[#1B365D]">Simulate Changes on Completed Courses</p>
                    <div class="max-h-60 overflow-y-auto space-y-2 pr-1">
                        <template x-for="course in completedCoursesFlat()" :key="'comp-' + course.id">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs">
                                <div class="min-w-0">
                                    <span class="font-bold text-[#1B365D]" x-text="course.code"></span>
                                    <span class="ml-1.5 text-slate-600" x-text="course.title"></span>
                                    <span class="ml-1 text-slate-400" x-text="'(' + course.credit_hours + ' cr • Saved: ' + course.grade + ')'"></span>
                                </div>
                                <div class="flex items-center gap-2">
                                    <select
                                        :value="getScenarioGrade(course) ?? ''"
                                        @change="setCourseScenarioGrade(course.id, $event.target.value)"
                                        class="rounded-lg border-slate-300 py-1 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                        <template x-for="g in pillGrades" :key="'sel-' + course.id + '-' + g">
                                            <option :value="g" x-text="g"></option>
                                        </template>
                                    </select>
                                    <button
                                        type="button"
                                        x-show="overrides[course.id] !== undefined"
                                        @click="clearOverride(course.id)"
                                        class="text-[11px] font-semibold text-rose-600 hover:underline"
                                    >
                                        Undo
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Add Hypothetical Course Row -->
                <div class="rounded-xl border border-teal-200/80 bg-teal-50/30 p-4">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-[#1B365D]">Add Hypothetical Course (or Retake) to Scenario</h3>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-12">
                        <div class="lg:col-span-2">
                            <label class="block text-[11px] font-semibold text-slate-600">Semester</label>
                            <select x-model.number="newHypo.term_id" class="mt-1 block w-full rounded-lg border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <template x-for="term in terms" :key="'hypo-term-' + term.id">
                                    <option :value="term.id" x-text="'L' + term.level + ' ' + term.semester_label"></option>
                                </template>
                            </select>
                        </div>
                        <div class="lg:col-span-2">
                            <label class="block text-[11px] font-semibold text-slate-600">Code</label>
                            <input type="text" x-model="newHypo.code" placeholder="CSC 221" class="mt-1 block w-full rounded-lg border-slate-300 text-xs uppercase focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div class="lg:col-span-3">
                            <label class="block text-[11px] font-semibold text-slate-600">Course Title</label>
                            <input type="text" x-model="newHypo.title" placeholder="Algorithms & Complexity" class="mt-1 block w-full rounded-lg border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div class="lg:col-span-1">
                            <label class="block text-[11px] font-semibold text-slate-600">Credits</label>
                            <input type="number" min="1" max="12" x-model.number="newHypo.credit_hours" class="mt-1 block w-full rounded-lg border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div class="lg:col-span-2">
                            <label class="block text-[11px] font-semibold text-slate-600">Target Grade</label>
                            <select x-model="newHypo.grade" class="mt-1 block w-full rounded-lg border-slate-300 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]">
                                @foreach($gradeOptions as $opt)
                                    <option value="{{ $opt['grade'] }}">{{ $opt['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="lg:col-span-2 flex items-end">
                            <button
                                type="button"
                                @click="addHypotheticalCourse()"
                                :disabled="!newHypo.term_id || !newHypo.code.trim()"
                                class="w-full rounded-lg bg-[#0D9488] px-3 py-2 text-xs font-bold text-white hover:bg-teal-700 disabled:opacity-50 transition"
                            >
                                + Add to Scenario
                            </button>
                        </div>
                    </div>

                    <!-- Optional Retake Checkbox for Hypothetical Course -->
                    <div class="mt-2.5 flex flex-wrap items-center gap-3 text-xs">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-slate-600">
                            <input type="checkbox" x-model="newHypo.is_retake" class="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]">
                            <span class="font-medium">Mark as Retake / Resit (replaces earlier E grade)</span>
                        </label>
                        <select
                            x-show="newHypo.is_retake && failedCoursesFlat().length > 0"
                            x-cloak
                            x-model="newHypo.replaces_course_id"
                            class="rounded-lg border-slate-300 py-1 text-xs text-slate-700"
                        >
                            <option value="">Auto-match failed E by course code</option>
                            <template x-for="fc in failedCoursesFlat()" :key="'fc-' + fc.id">
                                <option :value="fc.id" x-text="'Replace ' + fc.code + ' (' + fc.term_label + ')'"></option>
                            </template>
                        </select>
                    </div>

                    <!-- Hypothetical Courses List -->
                    <div x-show="hypotheticalCourses.length > 0" x-cloak class="mt-4 space-y-2">
                        <template x-for="(hc, idx) in hypotheticalCourses" :key="hc.uid">
                            <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-teal-200 bg-white px-3.5 py-2.5 text-xs">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="rounded bg-teal-100 px-2 py-0.5 font-bold text-teal-800" x-text="hc.code"></span>
                                    <span class="font-semibold text-slate-800" x-text="hc.title"></span>
                                    <span class="text-slate-400" x-text="'(' + hc.credit_hours + ' cr)'"></span>
                                    <span x-show="hc.is_retake" class="rounded bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Retake</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <template x-for="g in pillGrades" :key="'hc-' + hc.uid + '-' + g">
                                        <button
                                            type="button"
                                            @click="hc.grade = g; hc.total_score = gradeMidpoint(g)"
                                            :class="hc.grade === g ? 'bg-[#1B365D] text-white' : 'bg-slate-100 text-slate-700 hover:bg-teal-50'"
                                            class="rounded-md px-2 py-0.5 text-[11px] font-bold transition"
                                            x-text="g"
                                        ></button>
                                    </template>
                                    <button type="button" @click="hypotheticalCourses.splice(idx, 1)" class="ml-2 font-semibold text-rose-600 hover:underline">
                                        Remove
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Scenario Action Bar: Save as Official Grades / Reset Simulation -->
                <div class="flex flex-col gap-3 border-t border-slate-100 pt-4 sm:flex-row sm:items-center sm:justify-between">
                    <p class="text-xs text-slate-500">
                        <span x-show="hasScenarioChanges()" class="font-semibold text-[#0D9488]" x-text="changeSummaryText()"></span>
                        <span x-show="!hasScenarioChanges()">Toggle any grade above or add a hypothetical course to start simulating.</span>
                    </p>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <button
                            type="button"
                            @click="resetSimulator()"
                            :disabled="!hasScenarioChanges()"
                            class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 disabled:opacity-40 transition"
                        >
                            Reset
                        </button>
                        <button
                            type="button"
                            @click="saveScenarioAsOfficial()"
                            :disabled="!hasScenarioChanges() || savingScenario"
                            class="inline-flex items-center gap-2 rounded-xl bg-[#1B365D] px-5 py-2 text-xs font-bold text-white hover:bg-[#152B4A] disabled:opacity-40 transition"
                            x-text="savingScenario ? 'Saving...' : 'Save'"
                        ></button>
                    </div>
                </div>
                </div>
            </div>
        </section>

        <!-- Collapsible CA & Target Exam Helper -->
        <div x-show="showCaHelper" x-cloak x-transition class="rounded-2xl border border-teal-200 bg-gradient-to-br from-white to-teal-50/40 p-6 shadow-2xs">
            <div class="flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-[#1B365D]">Continuous Assessment (CA) &amp; Target Exam Calculator</h2>
                    <p class="text-xs text-slate-600">See the exact minimum Final Exam score needed for A (80%), B+ (75%), or B (70%).</p>
                </div>
                <button type="button" @click="showCaHelper = false" class="text-xs font-semibold text-slate-500 hover:text-slate-800">Close</button>
            </div>

            <div class="mt-4 grid gap-5 lg:grid-cols-12">
                <div class="grid gap-4 sm:grid-cols-2 lg:col-span-5">
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">CA Weight</label>
                        <select x-model.number="caCalcWeight" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                            <option :value="40">40% CA / 60% Exam</option>
                            <option :value="30">30% CA / 70% Exam</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">CA Score (out of <span x-text="caCalcWeight"></span>)</label>
                        <input type="number" step="0.5" min="0" :max="caCalcWeight" x-model.number="caCalcScore" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-3 lg:col-span-7">
                    <template x-for="target in computeCaTargets(caCalcScore, caCalcWeight)" :key="'ca-' + target.grade">
                        <div :class="target.reachable ? 'border-teal-200 bg-white' : 'border-rose-200 bg-rose-50/70'" class="rounded-xl border p-3.5">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-bold text-[#1B365D]" x-text="'Target ' + target.grade + ' (' + target.threshold + '%)'"></span>
                                <span
                                    :class="target.reachable ? (target.secured ? 'bg-emerald-100 text-emerald-700' : 'bg-teal-100 text-teal-800') : 'bg-rose-100 text-rose-700'"
                                    class="rounded-md px-2 py-0.5 text-[10px] font-bold uppercase"
                                    x-text="target.secured ? 'Secured' : (target.reachable ? 'Reachable' : 'Unreachable')"
                                ></span>
                            </div>
                            <p class="mt-2 text-lg font-extrabold" :class="target.reachable ? 'text-[#1B365D]' : 'text-rose-700'">
                                <span x-show="target.reachable" x-text="target.needed.toFixed(1) + ' / ' + target.examWeight"></span>
                                <span x-show="!target.reachable">Unreachable</span>
                            </p>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- LEVEL FILTER TABS (Level 100 | Level 200 | Level 300 | Level 400 | All) -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach($levelTabs as $tabLevel)
                    <button
                        type="button"
                        @click="activeLevel = {{ $tabLevel }}"
                        :class="activeLevel === {{ $tabLevel }} ? 'bg-[#1B365D] text-white' : 'bg-white text-slate-600 border border-slate-200/80 hover:border-slate-300'"
                        class="rounded-xl px-3.5 py-1.5 text-xs font-semibold transition"
                    >
                        Level {{ $tabLevel }}
                    </button>
                @endforeach
                <button
                    type="button"
                    @click="activeLevel = 'all'"
                    :class="activeLevel === 'all' ? 'bg-[#1B365D] text-white' : 'bg-white text-slate-600 border border-slate-200/80 hover:border-slate-300'"
                    class="rounded-xl px-3.5 py-1.5 text-xs font-semibold transition"
                >
                    All Levels
                </button>
            </div>
        </div>

        <!-- SAVED SEMESTERS & COURSES (MULTI-LEVEL TOTAL CALCULATOR) -->
        <div class="space-y-6">
            @foreach($summary['levels'] as $levelData)
                <div
                    x-show="activeLevel === 'all' || activeLevel === {{ $levelData['level'] }}"
                    class="space-y-4"
                >
                        <div class="flex flex-wrap items-center justify-between gap-2 px-1">
                            <div class="flex items-center gap-3">
                                <span class="rounded-xl bg-[#1B365D] px-3 py-1 text-xs font-extrabold tracking-wide text-white">
                                    {{ $levelData['label'] }}
                                </span>
                                <span class="text-xs font-semibold text-slate-600">
                                    Level {{ $isCwa ? 'CWA' : 'GPA' }}:
                                    <strong class="text-[#1B365D]">
                                        {{ $levelData['primary_score'] !== null ? number_format($levelData['primary_score'], 2) . ($isCwa ? '%' : '') : 'Pending' }}
                                    </strong>
                                </span>
                                <span class="text-slate-300">•</span>
                                <span class="text-xs font-semibold text-slate-600">
                                    Cumulative {{ $isCwa ? 'CWA' : 'CGPA' }}:
                                    <strong class="text-[#0D9488]">
                                        {{ $levelData['cumulative_primary_score'] !== null ? number_format($levelData['cumulative_primary_score'], 2) . ($isCwa ? '%' : '') : '—' }}
                                    </strong>
                                </span>
                            </div>
                            <x-classification-badge :classification="$levelData['classification']" size="sm" />
                        </div>

                        @foreach($levelData['terms'] as $termSummary)
                            @php $term = $termSummary['term']; @endphp
                            <div class="rounded-2xl border border-slate-200/80 bg-white shadow-sm overflow-hidden">
                                <div class="flex flex-col gap-3 border-b border-slate-100 bg-slate-50/60 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                                    <div class="flex flex-wrap items-center gap-2.5">
                                        <h3 class="text-sm font-bold text-[#1B365D]">
                                            {{ $term->semester_label }} — {{ $term->academic_year }}
                                        </h3>
                                        @if($term->is_current)
                                            <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-[11px] font-bold text-teal-800">Active Semester</span>
                                        @endif
                                        <span class="rounded-lg bg-white px-2.5 py-0.5 text-xs font-semibold text-slate-600 border border-slate-200">
                                            Term {{ $isCwa ? 'CWA' : 'GPA' }}:
                                            <strong class="text-[#1B365D]">
                                                {{ $termSummary['primary_score'] !== null ? number_format($termSummary['primary_score'], 2) . ($isCwa ? '%' : '') : 'Pending' }}
                                            </strong>
                                        </span>
                                        <span class="text-xs text-slate-500">
                                            {{ $termSummary['credits_completed'] }} earned
                                            @if($termSummary['credits_in_progress'] > 0)
                                                / {{ $termSummary['credits_in_progress'] }} pending
                                            @endif
                                            cr
                                        </span>
                                    </div>

                                    <div class="flex flex-wrap items-center gap-2">
                                        @if(!$term->is_current)
                                            <form method="POST" action="{{ route('academics.terms.current', $term) }}">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition">
                                                    Set Active
                                                </button>
                                            </form>
                                        @endif
                                        <button
                                            type="button"
                                            @click="openBulkCourseModal({{ $term->id }}, @js($term->full_label))"
                                            class="inline-flex items-center gap-1 rounded-lg border border-teal-200 bg-teal-50 px-3 py-1.5 text-xs font-semibold text-[#0D9488] hover:bg-teal-100 transition"
                                        >
                                            ⚡ Bulk Add Courses
                                        </button>
                                        <button
                                            type="button"
                                            @click="openAddCourseModal({{ $term->id }}, @js($term->full_label))"
                                            class="inline-flex items-center gap-1 rounded-lg bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700 transition"
                                        >
                                            + Add Course
                                        </button>
                                        <form method="POST" action="{{ route('academics.terms.destroy', $term) }}" onsubmit="return confirm('Delete {{ addslashes($term->full_label) }} and all its courses?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg border border-rose-200 bg-white px-2.5 py-1.5 text-xs font-semibold text-rose-600 hover:bg-rose-50 transition">
                                                Delete
                                            </button>
                                        </form>
                                    </div>
                                </div>

                                @if($termSummary['courses']->isEmpty())
                                    <div class="px-6 py-8 text-center text-xs text-slate-500">No courses recorded for this semester yet.</div>
                                @else
                                    <div class="overflow-x-auto">
                                        <table class="min-w-full divide-y divide-slate-200/80 text-sm">
                                            <thead class="bg-white text-left text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                                                <tr>
                                                    <th class="px-6 py-3">Course</th>
                                                    <th class="px-4 py-3 text-center">Credits</th>
                                                    <th class="px-4 py-3 text-center">Score / Grade</th>
                                                    <th class="px-4 py-3 text-center">Points</th>
                                                    <th class="px-6 py-3 text-right"></th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100">
                                                @foreach($termSummary['courses'] as $item)
                                                    @php
                                                        $course = $item['model'];
                                                        $isSuperseded = $item['is_superseded'];
                                                        $gpDisplay = $item['display_grade_point'] ?? $course->grade_point;
                                                        $courseJson = [
                                                            'id' => $course->id,
                                                            'code' => $course->code,
                                                            'title' => $course->title,
                                                            'credit_hours' => $course->credit_hours,
                                                            'ca_weight' => $course->ca_weight,
                                                            'ca_max' => (int) ($course->ca_max ?: $course->ca_weight ?: ($isCwa ? 30 : 40)),
                                                            'ca_score' => $course->ca_score,
                                                            'exam_score' => $course->exam_score,
                                                            'total_score' => $course->total_score,
                                                            'grade' => $course->grade,
                                                            'is_retake' => (bool) ($course->is_retake || $course->is_resit),
                                                            'is_resit' => (bool) ($course->is_resit || $course->is_retake),
                                                            'replaces_course_id' => $course->replaces_course_id,
                                                            'update_url' => route('academics.courses.update', $course),
                                                            'outline_store_url' => route('courses.outline.store', $course),
                                                            'outline_url' => $course->outline_url,
                                                            'has_outline' => $course->hasOutline(),
                                                            'topics_count' => is_array($course->extracted_topics) ? count($course->extracted_topics) : 0,
                                                        ];
                                                    @endphp
                                                    <tr id="course-{{ $course->id }}" class="{{ $isSuperseded ? 'bg-slate-50/80 opacity-65' : 'hover:bg-slate-50/60' }} transition">
                                                        <td class="px-6 py-3.5">
                                                            <div class="flex flex-wrap items-center gap-2">
                                                                <span class="font-bold text-[#1B365D] {{ $isSuperseded ? 'line-through' : '' }}">{{ $course->code }}</span>
                                                                @if($course->outline_url)
                                                                    <a
                                                                        href="{{ $course->outline_url }}"
                                                                        target="_blank"
                                                                        rel="noopener noreferrer"
                                                                        class="rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-bold text-[#0D9488] ring-1 ring-inset ring-teal-200/70 hover:bg-teal-100 transition"
                                                                    >
                                                                        View Outline
                                                                    </a>
                                                                @elseif($course->hasOutline())
                                                                    <span class="rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-bold text-[#0D9488]">
                                                                        Outline ({{ count($course->extracted_topics ?? []) }} topics)
                                                                    </span>
                                                                @endif
                                                                @if($course->is_resit || $course->is_retake)
                                                                    <span class="rounded bg-teal-50 px-1.5 py-0.5 text-[10px] font-bold text-[#0D9488]">Resit / Retake</span>
                                                                @endif
                                                                @if($isSuperseded)
                                                                    <span class="rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">Replaced by Retake</span>
                                                                @endif
                                                            </div>
                                                            <p class="text-xs text-slate-500">{{ $course->title }}</p>
                                                        </td>
                                                        <td class="px-4 py-3.5 text-center font-semibold text-slate-700">{{ $course->credit_hours }}</td>
                                                        <td class="px-4 py-3.5 text-center">
                                                            <div class="inline-flex items-center gap-2">
                                                                @if($course->total_score !== null)
                                                                    <span class="text-xs font-semibold text-slate-500">{{ number_format($course->total_score, 0) }}%</span>
                                                                @endif
                                                                <select
                                                                    aria-label="Quick grade for {{ $course->code }}"
                                                                    @change="quickSaveCourseGrade({{ $course->id }}, $event.target.value)"
                                                                    class="rounded-lg border-slate-200 bg-slate-50 py-1 pl-2.5 pr-6 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                                                >
                                                                    <option value="" @selected(!$course->grade)>Pending</option>
                                                                    @foreach($gradeOptions as $opt)
                                                                        <option value="{{ $opt['grade'] }}" @selected($course->grade === $opt['grade'])>{{ $opt['grade'] }}</option>
                                                                    @endforeach
                                                                </select>
                                                                @if($course->isIncomplete())
                                                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-bold text-slate-600">
                                                                        Incomplete (Excluded until graded)
                                                                    </span>
                                                                @endif
                                                            </div>
                                                        </td>
                                                        <td class="px-4 py-3.5 text-center font-bold text-[#1B365D]">
                                                            {{ $course->isCompleted() && $gpDisplay !== null ? number_format((float) $gpDisplay, 2) : '—' }}
                                                        </td>
                                                        <td class="px-6 py-3.5 text-right whitespace-nowrap">
                                                            <div class="inline-flex items-center justify-end gap-3">
                                                                <button
                                                                    type="button"
                                                                    @click='openOutlineModal(@json($courseJson))'
                                                                    class="inline-flex items-center gap-1 rounded-lg border border-teal-200 bg-teal-50/60 px-2 py-1 text-[11px] font-semibold text-[#0D9488] hover:bg-[#0D9488] hover:text-white transition"
                                                                >
                                                                    {{ $course->hasOutline() ? 'Outline ✓' : 'Outline' }}
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    @click='openExamTargetModal(@json($courseJson))'
                                                                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2 py-1 text-[11px] font-semibold text-[#1B365D] hover:border-[#0D9488] hover:text-[#0D9488] transition"
                                                                >
                                                                    Exam Target
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    @click='openEditCourseModal(@json($courseJson), @js($term->full_label))'
                                                                    class="inline-flex items-center gap-1 text-xs font-semibold text-[#0D9488] hover:underline"
                                                                >
                                                                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10" />
                                                                    </svg>
                                                                    <span>Edit</span>
                                                                </button>
                                                                <form method="POST" action="{{ route('academics.courses.destroy', $course) }}" class="inline" onsubmit="return confirm('Delete {{ addslashes($course->code) }}?')">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="submit" class="inline-flex items-center gap-1 text-xs font-semibold text-rose-600 hover:text-rose-800">
                                                                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                                                            <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                                                        </svg>
                                                                        <span>Delete</span>
                                                                    </button>
                                                                </form>
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endforeach

            <!-- Empty State for Selected Level Tab Without Logged Semesters -->
            <div
                x-show="!hasTermsForActiveLevel()"
                x-cloak
                class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center space-y-4"
            >
                <h2 class="text-base font-bold text-[#1B365D]" x-text="activeLevel === 'all' ? 'No semesters recorded yet' : 'No semesters logged for Level ' + activeLevel"></h2>
                <template x-if="activeLevel === 100 && priorBaseline.level_100_gpa !== null">
                    <p class="text-xs font-semibold text-[#0D9488]" x-text="'Quick Summary Saved: ' + Number(priorBaseline.level_100_gpa).toFixed(2) + (gradingSystem === 'cwa' ? '%' : '') + (priorBaseline.level_100_credits ? ' • ' + priorBaseline.level_100_credits + ' cr' : '')"></p>
                </template>
                <template x-if="activeLevel === 200 && priorBaseline.level_200_gpa !== null">
                    <p class="text-xs font-semibold text-[#0D9488]" x-text="'Quick Summary Saved: ' + Number(priorBaseline.level_200_gpa).toFixed(2) + (gradingSystem === 'cwa' ? '%' : '') + (priorBaseline.level_200_credits ? ' • ' + priorBaseline.level_200_credits + ' cr' : '')"></p>
                </template>
                <div class="flex flex-wrap items-center justify-center gap-2.5">
                    <button
                        type="button"
                        @click="openPastResultsModal('paste', activeLevel === 'all' ? 100 : activeLevel)"
                        class="rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700 transition"
                    >
                        Add Past Results
                    </button>
                    <button
                        type="button"
                        @click="openAddTermModal(activeLevel === 'all' ? currentLevel : activeLevel)"
                        class="rounded-xl bg-[#1B365D] px-4 py-2 text-xs font-semibold text-white hover:bg-[#152B4A] transition"
                    >
                        <span x-text="activeLevel === 'all' ? '+ Add Semester' : '+ Add Level ' + activeLevel + ' Semester'"></span>
                    </button>
                </div>
            </div>
        </div>

        <!-- MODAL: Add Past Results (Quick Summary + Bulk Paste) -->
        <div x-show="pastResultsOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div @click.away="pastResultsOpen = false" class="flex max-h-[90vh] w-full max-w-xl flex-col rounded-2xl bg-white shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between bg-[#1B365D] px-6 py-4 text-white">
                    <h3 class="text-base font-bold">Add Past Results</h3>
                    <button type="button" @click="pastResultsOpen = false" class="text-xl text-white/70 hover:text-white">&times;</button>
                </div>

                <!-- Two Clean Tabs -->
                <div class="flex border-b border-slate-100 bg-slate-50/70 px-6 pt-3 gap-2">
                    <button
                        type="button"
                        @click="pastResultsTab = 'summary'"
                        :class="pastResultsTab === 'summary' ? 'border-[#0D9488] text-[#1B365D] bg-white' : 'border-transparent text-slate-500 hover:text-slate-800'"
                        class="rounded-t-xl border-b-2 px-4 py-2 text-xs font-bold transition"
                    >
                        Quick Summary (Recommended)
                    </button>
                    <button
                        type="button"
                        @click="pastResultsTab = 'paste'"
                        :class="pastResultsTab === 'paste' ? 'border-[#0D9488] text-[#1B365D] bg-white' : 'border-transparent text-slate-500 hover:text-slate-800'"
                        class="rounded-t-xl border-b-2 px-4 py-2 text-xs font-bold transition"
                    >
                        Bulk Paste Results
                    </button>
                </div>

                <!-- Tab 1: Quick Summary -->
                <form
                    x-show="pastResultsTab === 'summary'"
                    method="POST"
                    action="{{ route('academics.prior-baseline.save') }}"
                    class="flex-1 overflow-y-auto p-6 space-y-5"
                >
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">
                                Current {{ $isCwa ? 'CWA' : 'CGPA' }} (0–{{ number_format($preset['scale_max'], 2) }})
                            </label>
                            <input
                                type="number"
                                name="prior_cumulative_score"
                                step="0.01"
                                min="0"
                                max="{{ $preset['scale_max'] }}"
                                value="{{ old('prior_cumulative_score', $user->prior_cumulative_score) }}"
                                placeholder="{{ $isCwa ? 'e.g. 69.40' : 'e.g. 3.52' }}"
                                class="mt-1 block w-full rounded-xl border-slate-300 text-sm font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                            >
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Completed Credits Before Now</label>
                            <input
                                type="number"
                                name="prior_credits"
                                min="0"
                                max="400"
                                value="{{ old('prior_credits', $user->prior_credits) }}"
                                placeholder="e.g. 72"
                                class="mt-1 block w-full rounded-xl border-slate-300 text-sm font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                            >
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/70 p-4 space-y-3">
                        <span class="block text-[11px] font-bold uppercase tracking-wider text-slate-500">
                            Optional Per-Level Breakdown ({{ $preset['level_weights'] ? 'Weighted Preset' : 'L100 & L200' }})
                        </span>
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">L100 {{ $isCwa ? 'CWA' : 'GPA' }}</label>
                                    <input type="number" name="level_100_gpa" step="0.01" min="0" max="{{ $preset['scale_max'] }}" value="{{ old('level_100_gpa', $user->level_100_gpa) }}" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">L100 Credits</label>
                                    <input type="number" name="level_100_credits" min="0" max="100" value="{{ old('level_100_credits', $user->level_100_credits) }}" placeholder="36" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">L200 {{ $isCwa ? 'CWA' : 'GPA' }}</label>
                                    <input type="number" name="level_200_gpa" step="0.01" min="0" max="{{ $preset['scale_max'] }}" value="{{ old('level_200_gpa', $user->level_200_gpa) }}" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
                                </div>
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-600">L200 Credits</label>
                                    <input type="number" name="level_200_credits" min="0" max="100" value="{{ old('level_200_credits', $user->level_200_credits) }}" placeholder="36" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" @click="pastResultsOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700 transition">Save</button>
                    </div>
                </form>

                <!-- Tab 2: Bulk Paste Results -->
                <form
                    x-show="pastResultsTab === 'paste'"
                    x-cloak
                    method="POST"
                    action="{{ route('academics.bulk-paste') }}"
                    class="flex-1 overflow-y-auto p-6 space-y-4"
                >
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Level</label>
                            <select name="level" x-model.number="pasteLevel" class="mt-1 block w-full rounded-xl border-slate-300 text-xs font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]">
                                @foreach([100, 200, 300, 400, 500, 600] as $lvl)
                                    <option value="{{ $lvl }}">Level {{ $lvl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Semester</label>
                            <select name="semester" class="mt-1 block w-full rounded-xl border-slate-300 text-xs font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <option value="1">Semester 1</option>
                                <option value="2">Semester 2</option>
                                <option value="3">Sandwich / Session 3</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Academic Year</label>
                            <input type="text" name="academic_year" value="{{ (date('Y') - 1) . '/' . date('Y') }}" placeholder="2024/2025" class="mt-1 block w-full rounded-xl border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-semibold text-slate-700">Course Code | Title | Credits | Grade</label>
                            <span class="text-[11px] font-semibold text-[#0D9488]" x-text="pastedLineCount() + ' line(s)'"></span>
                        </div>
                        <textarea
                            name="pasted_lines"
                            x-model="pastedText"
                            rows="6"
                            required
                            placeholder="CSC 101 | Introduction to Computing | 3 | A&#10;MAT 101 | Calculus I | 3 | B+&#10;PHY 103 | Mechanics | 3 | B"
                            class="mt-1.5 block w-full rounded-xl border-slate-300 font-mono text-xs text-slate-800 focus:border-[#0D9488] focus:ring-[#0D9488]"
                        ></textarea>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                        <button type="button" @click="pastResultsOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700 transition">Import</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Exam Target Calculator ("What Do I Need in the Final Exam?") -->
        <div x-show="examTargetOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div @click.away="examTargetOpen = false" class="w-full max-w-md rounded-2xl bg-white shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between bg-[#1B365D] px-6 py-4 text-white">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold">Exam Target Calculator</h3>
                        <p class="truncate text-xs text-teal-200" x-text="examTargetCourse.code + ' — ' + examTargetCourse.title"></p>
                    </div>
                    <button type="button" @click="examTargetOpen = false" class="text-xl text-white/70 hover:text-white">&times;</button>
                </div>

                <div class="p-6 space-y-5">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">CA Max</label>
                            <select x-model.number="examTargetCourse.ca_max" class="mt-1 block w-full rounded-xl border-slate-300 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <option :value="40">40 (UCC / UG — Exam /60)</option>
                                <option :value="30">30 (KNUST — Exam /70)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">
                                Current CA (0–<span x-text="examTargetCourse.ca_max"></span>)
                            </label>
                            <input
                                type="number"
                                step="0.5"
                                min="0"
                                :max="examTargetCourse.ca_max"
                                x-model.number="examTargetCourse.ca_score"
                                class="mt-1 block w-full rounded-xl border-slate-300 text-sm font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                            >
                        </div>
                    </div>

                    <div class="space-y-2.5">
                        <template x-for="row in computeCaTargets(examTargetCourse.ca_score, examTargetCourse.ca_max)" :key="'et-' + row.grade">
                            <div
                                :class="row.reachable ? 'border-slate-200 bg-slate-50/70' : 'border-rose-200 bg-rose-50/70'"
                                class="flex items-center justify-between rounded-xl border px-4 py-3"
                            >
                                <div>
                                    <span class="text-xs font-extrabold text-[#1B365D]" x-text="'Grade ' + row.grade + ' (' + row.threshold + '+)'"></span>
                                    <span class="ml-2 text-[11px] text-slate-400" x-text="'Exam out of ' + row.examWeight"></span>
                                </div>
                                <div class="text-right">
                                    <span
                                        x-show="row.secured"
                                        class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-bold text-emerald-700"
                                    >
                                        Secured
                                    </span>
                                    <span
                                        x-show="!row.secured && row.reachable"
                                        class="text-sm font-extrabold text-[#0D9488]"
                                        x-text="row.needed.toFixed(1) + ' / ' + row.examWeight"
                                    ></span>
                                    <span
                                        x-show="!row.reachable"
                                        class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-bold text-rose-700"
                                    >
                                        Not Reachable
                                    </span>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="flex justify-end border-t border-slate-100 pt-3">
                        <button type="button" @click="examTargetOpen = false" class="rounded-xl bg-[#1B365D] px-4 py-2 text-xs font-semibold text-white hover:bg-[#152B4A]">
                            Done
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL: + Exam Date (Quiz / Mid-Sem / Practical / Final Exam) -->
        <div x-show="examDateModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div @click.away="examDateModalOpen = false" class="w-full max-w-md rounded-2xl bg-white shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between bg-[#1B365D] px-6 py-4 text-white">
                    <h3 class="text-sm font-bold">Add Exam / Quiz Date</h3>
                    <button type="button" @click="examDateModalOpen = false" class="text-xl text-white/70 hover:text-white">&times;</button>
                </div>
                <form method="POST" action="{{ route('exam-schedules.store') }}" class="p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Course</label>
                        <select name="course_id" required class="mt-1 block w-full rounded-xl border-slate-300 text-xs font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]">
                            @foreach($summary['terms'] as $t)
                                @foreach($t->courses->where('is_simulated', false) as $c)
                                    <option value="{{ $c->id }}">{{ $c->code }} — {{ $c->title }}</option>
                                @endforeach
                            @endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Type</label>
                            <select name="exam_type" required class="mt-1 block w-full rounded-xl border-slate-300 text-xs font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <option value="quiz">Quiz</option>
                                <option value="midsem" selected>Mid-Sem</option>
                                <option value="practical">Practical</option>
                                <option value="final">Final Exam</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Venue</label>
                            <input type="text" name="venue" placeholder="e.g. NLT 6" class="mt-1 block w-full rounded-xl border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Date</label>
                            <input type="date" name="exam_date" required value="{{ now()->addDays(3)->toDateString() }}" class="mt-1 block w-full rounded-xl border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Start Time</label>
                            <input type="time" name="start_time" value="08:30" class="mt-1 block w-full rounded-xl border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                    </div>
                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                        <button type="button" @click="examDateModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700">Save</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Add Level / Semester -->
        <div x-show="addTermOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div @click.away="addTermOpen = false" class="w-full max-w-md rounded-2xl bg-white shadow-xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 bg-[#1B365D] px-6 py-4 text-white">
                    <h3 class="text-base font-bold">Add Level / Semester</h3>
                    <button type="button" @click="addTermOpen = false" class="text-white/70 hover:text-white">&times;</button>
                </div>
                <form method="POST" action="{{ route('academics.terms.store') }}" class="p-6 space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Academic Level</label>
                        <select name="level" x-model.number="addTermLevel" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                            @foreach([100, 200, 300, 400, 500, 600, 700] as $lvl)
                                <option value="{{ $lvl }}">Level {{ $lvl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Semester / Session</label>
                        <select name="semester" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                            <option value="1">Semester 1</option>
                            <option value="2">Semester 2</option>
                            <option value="3">Sandwich / Summer (Session 3)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Academic Year</label>
                        <input type="text" name="academic_year" required value="{{ date('Y') . '/' . (date('Y') + 1) }}" placeholder="2026/2027" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                    </div>
                    <label class="flex items-center gap-2.5 cursor-pointer pt-1">
                        <input type="checkbox" name="is_current" value="1" class="rounded text-[#0D9488] focus:ring-[#0D9488]">
                        <span class="text-xs font-medium text-slate-700">Set as my current active semester</span>
                    </label>
                    <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" @click="addTermOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white hover:bg-teal-700">Save Semester</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Bulk Add Semester Courses (4-6 Courses at Once + Auto Resource Fetch) -->
        <div x-show="bulkModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div @click.away="bulkModalOpen = false" class="flex max-h-[90vh] w-full max-w-2xl flex-col rounded-2xl bg-white shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between bg-[#1B365D] px-6 py-4 text-white">
                    <div>
                        <h3 class="text-base font-bold">Bulk Add Semester Courses</h3>
                        <p class="text-xs text-teal-200" x-text="bulkTermLabel + ' • Auto-fetches Open Textbooks & YouTube Lectures for every course'"></p>
                    </div>
                    <button type="button" @click="bulkModalOpen = false" class="text-xl text-white/70 hover:text-white">&times;</button>
                </div>

                <form method="POST" :action="bulkActionUrl" class="flex flex-1 flex-col overflow-hidden">
                    @csrf
                    <div class="flex-1 overflow-y-auto p-6 space-y-3">
                        <div class="flex items-center justify-between">
                            <p class="text-xs text-slate-500">Enter 4–6 semester courses at once. Blank rows are skipped automatically.</p>
                            <button
                                type="button"
                                @click="addBulkRow()"
                                :disabled="bulkRows.length >= 10"
                                class="rounded-lg bg-teal-50 px-3 py-1 text-xs font-bold text-[#0D9488] hover:bg-teal-100 disabled:opacity-40"
                            >
                                + Add Row
                            </button>
                        </div>

                        <template x-for="(row, idx) in bulkRows" :key="idx">
                            <div class="grid gap-2 rounded-xl border border-slate-200 bg-slate-50/70 p-3 sm:grid-cols-12 items-center">
                                <div class="sm:col-span-3">
                                    <input
                                        type="text"
                                        :name="'courses[' + idx + '][code]'"
                                        x-model="row.code"
                                        placeholder="CSC 319"
                                        class="block w-full rounded-lg border-slate-300 py-1.5 text-xs font-bold uppercase text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                </div>
                                <div class="sm:col-span-6">
                                    <input
                                        type="text"
                                        :name="'courses[' + idx + '][title]'"
                                        x-model="row.title"
                                        placeholder="Data Structures & Algorithms"
                                        class="block w-full rounded-lg border-slate-300 py-1.5 text-xs text-slate-800 focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                </div>
                                <div class="sm:col-span-2">
                                    <select
                                        :name="'courses[' + idx + '][credit_hours]'"
                                        x-model.number="row.credit_hours"
                                        class="block w-full rounded-lg border-slate-300 py-1.5 text-xs font-semibold text-slate-700"
                                    >
                                        <option :value="1">1 cr</option>
                                        <option :value="2">2 cr</option>
                                        <option :value="3">3 cr</option>
                                        <option :value="4">4 cr</option>
                                    </select>
                                    <input type="hidden" :name="'courses[' + idx + '][ca_weight]'" value="40">
                                </div>
                                <div class="sm:col-span-1 text-right">
                                    <button
                                        type="button"
                                        @click="bulkRows.splice(idx, 1)"
                                        x-show="bulkRows.length > 1"
                                        class="text-sm font-bold text-rose-500 hover:text-rose-700"
                                        title="Remove row"
                                    >
                                        &times;
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="flex items-center justify-end gap-2 border-t border-slate-100 bg-slate-50 px-6 py-4">
                        <button type="button" @click="bulkModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-200/60">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700 transition">
                            Add Courses &amp; Auto-Fetch Materials
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Add / Edit Course (Direct Grade + IC + Retake Toggle + CA/Exam) -->
        <div x-show="courseModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div @click.away="courseModalOpen = false" class="w-full max-w-lg rounded-2xl bg-white shadow-xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 bg-[#1B365D] px-6 py-4 text-white">
                    <div>
                        <h3 class="text-base font-bold" x-text="courseForm.isEdit ? 'Edit Course' : 'Add Course'"></h3>
                        <p class="text-xs text-teal-200" x-text="courseForm.termLabel"></p>
                    </div>
                    <button type="button" @click="courseModalOpen = false" class="text-white/70 hover:text-white">&times;</button>
                </div>

                <form method="POST" :action="courseForm.actionUrl" class="p-6 space-y-4">
                    @csrf
                    <template x-if="courseForm.isEdit">
                        <input type="hidden" name="_method" value="PATCH">
                    </template>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Course Code</label>
                            <input type="text" name="code" required x-model="courseForm.code" placeholder="CSC 319" class="mt-1 block w-full rounded-xl border-slate-300 text-sm uppercase focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-700">Course Title</label>
                            <input type="text" name="title" required x-model="courseForm.title" placeholder="Data Structures & Algorithms" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Credits</label>
                            <select name="credit_hours" x-model.number="courseForm.credit_hours" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                                @foreach([1, 2, 3, 4, 5, 6] as $cr)
                                    <option :value="{{ $cr }}">{{ $cr }} cr</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">CA Weight</label>
                            <select name="ca_weight" x-model.number="courseForm.ca_weight" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <option :value="40">40% CA / 60% Exam</option>
                                <option :value="30">30% CA / 70% Exam</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Direct Grade (Optional)</label>
                            <select name="grade" x-model="courseForm.grade" class="mt-1 block w-full rounded-xl border-slate-300 text-sm font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <option value="">Auto from Score</option>
                                @foreach($gradeOptions as $opt)
                                    <option value="{{ $opt['grade'] }}">{{ $opt['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Numeric Score Inputs -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
                        <p class="text-xs font-semibold text-[#1B365D]">Numeric Scores (optional if Direct Grade or IC is chosen)</p>
                        <div class="grid gap-3 sm:grid-cols-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600">CA (0–<span x-text="courseForm.ca_weight"></span>)</label>
                                <input type="number" step="0.01" min="0" :max="courseForm.ca_weight" name="ca_score" x-model="courseForm.ca_score" placeholder="e.g., 32" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600">Exam (0–<span x-text="100 - courseForm.ca_weight"></span>)</label>
                                <input type="number" step="0.01" min="0" :max="100 - courseForm.ca_weight" name="exam_score" x-model="courseForm.exam_score" placeholder="Pending" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600">Total % (0–100)</label>
                                <input type="number" step="0.01" min="0" max="100" name="total_score" x-model="courseForm.total_score" placeholder="Auto" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                            </div>
                        </div>
                    </div>

                    <!-- Retake / Resit Toggle -->
                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2.5">
                        <label class="flex items-start gap-2.5 cursor-pointer">
                            <input type="checkbox" name="is_retake" value="1" x-model="courseForm.is_retake" class="mt-0.5 rounded text-[#0D9488] focus:ring-[#0D9488]">
                            <div>
                                <span class="block text-xs font-bold text-[#1B365D]">Retake / Resit of an earlier failed (E) course</span>
                                <span class="block text-[11px] text-slate-500">Replaces the failed attempt in cumulative CGPA/CWA instead of double-counting failed credits.</span>
                            </div>
                        </label>

                        @if($failedCourses->isNotEmpty())
                            <div x-show="courseForm.is_retake" x-cloak>
                                <label class="block text-[11px] font-semibold text-slate-600">Failed Course Replaced (Optional — auto-matches by code if blank)</label>
                                <select name="replaces_course_id" x-model="courseForm.replaces_course_id" class="mt-1 block w-full rounded-lg border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                                    <option value="">Auto-match failed E by course code</option>
                                    @foreach($failedCourses as $fc)
                                        <option value="{{ $fc->id }}">{{ $fc->code }} — {{ $fc->title }} ({{ $fc->academicTerm->full_label }})</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="courseModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700" x-text="courseForm.isEdit ? 'Update Course' : 'Save Course'"></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Upload / Paste Course Outline -->
        <div x-show="outlineModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="outlineModalOpen = false" class="w-full max-w-lg rounded-2xl bg-white shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-[#1B365D]">
                            Upload Course Outline — <span class="text-[#0D9488]" x-text="outlineCourse.code"></span>
                        </h3>
                        <p class="truncate text-[11px] text-slate-500" x-text="outlineCourse.title"></p>
                    </div>
                    <button type="button" @click="outlineModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
                </div>

                <form method="POST" :action="outlineCourse.actionUrl" enctype="multipart/form-data" class="p-6 space-y-4">
                    @csrf

                    <div class="inline-flex w-full rounded-xl border border-slate-200/80 bg-slate-50 p-1">
                        <button
                            type="button"
                            @click="outlineTab = 'file'"
                            :class="outlineTab === 'file' ? 'bg-white text-[#1B365D] shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                            class="flex-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        >
                            Upload PDF / DOCX / TXT
                        </button>
                        <button
                            type="button"
                            @click="outlineTab = 'paste'"
                            :class="outlineTab === 'paste' ? 'bg-white text-[#1B365D] shadow-sm' : 'text-slate-500 hover:text-slate-700'"
                            class="flex-1 rounded-lg px-3 py-1.5 text-xs font-semibold transition"
                        >
                            Paste Outline Text
                        </button>
                    </div>

                    <div x-show="outlineTab === 'file'" class="space-y-2">
                        <label class="block text-xs font-semibold text-slate-700">Syllabus File (PDF, DOCX, or TXT, max 10MB)</label>
                        <input
                            type="file"
                            name="outline_file"
                            accept=".pdf,.docx,.txt,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,text/plain"
                            class="block w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-700 file:mr-3 file:rounded-lg file:border-0 file:bg-[#1B365D] file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white hover:file:bg-[#152B4A]"
                        >
                    </div>

                    <div x-show="outlineTab === 'paste'" x-cloak class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-700">Paste Weekly Syllabus / Course Outline</label>
                        <textarea
                            name="outline_text"
                            rows="6"
                            placeholder="Week 1: Introduction & Complexity&#10;Week 2: Trees & Graphs&#10;&#10;Recommended Reading:&#10;- Introduction to Algorithms by Cormen et al."
                            class="block w-full rounded-xl border-slate-200 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                        ></textarea>
                    </div>

                    <label class="flex items-center gap-2 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2.5 text-xs text-slate-700">
                        <input
                            type="checkbox"
                            name="sync_study_plan"
                            value="1"
                            checked
                            class="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                        >
                        <span class="font-medium">Sync extracted topics into my Study Plan weekly checklist</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="outlineModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700">Save Outline &amp; Match Resources</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script>
        function academicScenarioWorkspace(payload) {
            const PRESET = payload.preset || {};
            const GRADE_TABLE = PRESET.grade_scale || [
                { grade: 'A',  point: 4.0, midpoint: 85, min: 80 },
                { grade: 'B+', point: 3.5, midpoint: 77, min: 75 },
                { grade: 'B',  point: 3.0, midpoint: 72, min: 70 },
                { grade: 'C+', point: 2.5, midpoint: 67, min: 65 },
                { grade: 'C',  point: 2.0, midpoint: 62, min: 60 },
                { grade: 'D+', point: 1.5, midpoint: 57, min: 55 },
                { grade: 'D',  point: 1.0, midpoint: 52, min: 50 },
                { grade: 'E',  point: 0.0, midpoint: 40, min: 0 },
            ];
            const INCOMPLETE_SYM = PRESET.incomplete_grade || 'IC';
            const FAIL_SYM = PRESET.fail_grade || 'E';
            const LEVEL_WEIGHTS = PRESET.level_weights || null;
            const CUTOFFS = PRESET.cutoffs || [];
            const UPGRADE_ORDER = GRADE_TABLE.map((r) => r.grade).reverse();

            return {
                preset: PRESET,
                gradingSystem: payload.grading_system || 'cgpa',
                currentLevel: Number(payload.current_level) || 100,
                activeLevel: Number(payload.default_level) || Number(payload.current_level) || 100,
                priorBaseline: payload.prior_baseline || { has_baseline: false, credits: 0, numerator: 0, level_scores: {}, level_100_gpa: null, level_100_credits: null, level_200_gpa: null, level_200_credits: null },
                scaleMax: Number(PRESET.scale_max) || (payload.grading_system === 'cwa' ? 100 : 4),
                terms: payload.terms || [],
                targetCheck: payload.target_score ?? (Number(PRESET.suggested_target) || 3.60),
                pillGrades: [...GRADE_TABLE.map((r) => r.grade), INCOMPLETE_SYM],
                showCaHelper: false,
                showCompletedTweaks: false,
                caCalcWeight: 40,
                caCalcScore: 32,
                savingScenario: false,
                autoSaveOfficial: false,
                autoSaveStatus: '',
                autoSaveTimer: null,

                // Modals
                addTermOpen: false,
                addTermLevel: Number(payload.default_level) || Number(payload.current_level) || 100,
                pastResultsOpen: false,
                pastResultsTab: 'summary',
                pasteLevel: Math.max(100, (Number(payload.current_level) || 200) - 100),
                pastedText: '',
                examTargetOpen: false,
                examTargetCourse: { code: '', title: '', ca_max: 40, ca_score: 27 },
                outlineModalOpen: false,
                outlineTab: 'file',
                outlineCourse: { code: '', title: '', actionUrl: '' },
                examDateModalOpen: false,
                bulkModalOpen: false,
                bulkTermLabel: '',
                bulkActionUrl: '',
                bulkRows: [
                    { code: '', title: '', credit_hours: 3 },
                    { code: '', title: '', credit_hours: 3 },
                    { code: '', title: '', credit_hours: 3 },
                    { code: '', title: '', credit_hours: 3 },
                ],
                courseModalOpen: false,
                courseForm: {
                    isEdit: false,
                    actionUrl: '',
                    termLabel: '',
                    code: '',
                    title: '',
                    credit_hours: 3,
                    ca_weight: 40,
                    ca_score: '',
                    exam_score: '',
                    total_score: '',
                    grade: '',
                    is_retake: false,
                    replaces_course_id: '',
                },

                // Scenario overrides & hypothetical courses
                overrides: {},
                hypotheticalCourses: [],
                newHypo: {
                    term_id: (payload.terms && payload.terms.length) ? payload.terms[payload.terms.length - 1].id : null,
                    code: '',
                    title: '',
                    credit_hours: 3,
                    grade: 'B+',
                    is_retake: false,
                    replaces_course_id: '',
                },

                openAddTermModal(level = null) {
                    this.addTermLevel = Number(level) || this.currentLevel || 100;
                    this.addTermOpen = true;
                },

                openPastResultsModal(tab = 'summary', level = null) {
                    this.pastResultsTab = tab;
                    if (level) {
                        this.pasteLevel = Number(level);
                    }
                    this.pastResultsOpen = true;
                },

                openExamTargetModal(course) {
                    const defaultMax = Number(course.ca_max || course.ca_weight || (this.gradingSystem === 'cwa' ? 30 : 40));
                    this.examTargetCourse = {
                        code: course.code || '',
                        title: course.title || '',
                        ca_max: defaultMax === 30 ? 30 : 40,
                        ca_score: course.ca_score !== null && course.ca_score !== undefined ? Number(course.ca_score) : (defaultMax === 30 ? 21 : 27),
                    };
                    this.examTargetOpen = true;
                },

                openOutlineModal(course) {
                    this.outlineCourse = {
                        code: course.code || '',
                        title: course.title || '',
                        actionUrl: course.outline_store_url || '',
                    };
                    this.outlineTab = 'file';
                    this.outlineModalOpen = true;
                },

                hasTermsForActiveLevel() {
                    if (this.activeLevel === 'all') {
                        return this.terms.length > 0;
                    }
                    return this.terms.some((t) => Number(t.level) === Number(this.activeLevel));
                },

                pastedLineCount() {
                    return String(this.pastedText || '')
                        .split(/\r?\n/)
                        .map((l) => l.trim())
                        .filter((l) => l !== '' && !l.toLowerCase().startsWith('course code'))
                        .length;
                },

                openBulkCourseModal(termId, termLabel) {
                    this.bulkTermLabel = termLabel;
                    this.bulkActionUrl = `/academics/terms/${termId}/courses/bulk`;
                    this.bulkRows = [
                        { code: '', title: '', credit_hours: 3 },
                        { code: '', title: '', credit_hours: 3 },
                        { code: '', title: '', credit_hours: 3 },
                        { code: '', title: '', credit_hours: 3 },
                        { code: '', title: '', credit_hours: 3 },
                    ];
                    this.bulkModalOpen = true;
                },

                addBulkRow() {
                    if (this.bulkRows.length < 10) {
                        this.bulkRows.push({ code: '', title: '', credit_hours: 3 });
                    }
                },

                openAddCourseModal(termId, termLabel) {
                    this.courseForm = {
                        isEdit: false,
                        actionUrl: `/academics/terms/${termId}/courses`,
                        termLabel,
                        code: '',
                        title: '',
                        credit_hours: 3,
                        ca_weight: 40,
                        ca_score: '',
                        exam_score: '',
                        total_score: '',
                        grade: '',
                        is_retake: false,
                        replaces_course_id: '',
                    };
                    this.courseModalOpen = true;
                },

                openEditCourseModal(course, termLabel) {
                    this.courseForm = {
                        isEdit: true,
                        actionUrl: course.update_url,
                        termLabel,
                        code: course.code,
                        title: course.title,
                        credit_hours: course.credit_hours,
                        ca_weight: course.ca_weight,
                        ca_score: course.ca_score ?? '',
                        exam_score: course.exam_score ?? '',
                        total_score: course.total_score ?? '',
                        grade: course.grade ?? '',
                        is_retake: Boolean(course.is_retake),
                        replaces_course_id: course.replaces_course_id ?? '',
                    };
                    this.courseModalOpen = true;
                },

                isIncomplete(grade) {
                    const g = String(grade || '').trim().toUpperCase();
                    return g === 'IC' || g === 'I';
                },

                gradePoint(grade) {
                    const g = String(grade || '').trim().toUpperCase();
                    if (g === 'E' || g === 'F') return 0.0;
                    const found = GRADE_TABLE.find((row) => row.grade === g);
                    return found ? found.point : null;
                },

                gradeMidpoint(grade) {
                    const g = String(grade || '').trim().toUpperCase();
                    if (g === 'E' || g === 'F') return 40;
                    const found = GRADE_TABLE.find((row) => row.grade === g);
                    return found ? found.midpoint : null;
                },

                scoreToGrade(score) {
                    const s = Math.max(0, Math.min(100, Number(score) || 0));
                    for (const band of GRADE_TABLE) {
                        if (s >= band.min) return { grade: band.grade, point: band.point };
                    }
                    return { grade: FAIL_SYM, point: 0.0 };
                },

                allCoursesFlat() {
                    const out = [];
                    for (const t of this.terms) {
                        for (const c of t.courses) {
                            if (!c.is_simulated) {
                                out.push({ ...c, term_label: t.label, level: t.level });
                            }
                        }
                    }
                    return out;
                },

                pendingCoursesFlat() {
                    return this.allCoursesFlat().filter((c) => c.grade === null || this.isIncomplete(c.grade));
                },

                completedCoursesFlat() {
                    return this.allCoursesFlat().filter((c) => c.grade !== null && !this.isIncomplete(c.grade));
                },

                failedCoursesFlat() {
                    return this.allCoursesFlat().filter((c) => c.grade === 'E' || c.grade === 'F' || c.grade_point === 0);
                },

                getScenarioGrade(course) {
                    if (this.overrides[course.id] !== undefined) {
                        return this.overrides[course.id].grade;
                    }
                    return course.grade;
                },

                getScenarioScore(course) {
                    if (this.overrides[course.id] !== undefined) {
                        return this.overrides[course.id].total_score;
                    }
                    return course.total_score;
                },

                markAutoSaved() {
                    this.autoSaveStatus = 'saved';
                    clearTimeout(this.autoSaveTimer);
                    this.autoSaveTimer = setTimeout(() => { this.autoSaveStatus = ''; }, 2400);
                },

                async quickSaveCourseGrade(courseId, grade, totalScore = null) {
                    const normalizedGrade = grade ? String(grade).toUpperCase() : null;
                    this.autoSaveStatus = 'saving';
                    try {
                        const res = await fetch(`/academics/courses/${courseId}/quick-grade`, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': payload.csrf,
                            },
                            body: JSON.stringify({
                                grade: normalizedGrade,
                                total_score: totalScore,
                            }),
                        });
                        if (res.ok) {
                            const data = await res.json();
                            for (const term of this.terms) {
                                const target = term.courses.find((c) => Number(c.id) === Number(courseId));
                                if (target) {
                                    target.grade = data.course.grade;
                                    target.grade_point = data.course.grade_point;
                                    target.total_score = data.course.total_score;
                                    break;
                                }
                            }
                            delete this.overrides[courseId];
                            this.markAutoSaved();
                        }
                    } catch (e) {
                        this.autoSaveStatus = '';
                    }
                },

                setCourseScenarioGrade(courseId, grade) {
                    const g = String(grade || '').toUpperCase();
                    if (this.autoSaveOfficial) {
                        this.quickSaveCourseGrade(courseId, g, null);
                        return;
                    }
                    this.overrides[courseId] = {
                        grade: g,
                        total_score: this.isIncomplete(g) ? null : this.gradeMidpoint(g),
                    };
                },

                setCourseScenarioScore(courseId, rawVal) {
                    if (rawVal === '' || rawVal === null) {
                        delete this.overrides[courseId];
                        return;
                    }
                    const score = Math.max(0, Math.min(100, parseFloat(rawVal)));
                    if (Number.isNaN(score)) return;
                    const g = this.scoreToGrade(score).grade;
                    if (this.autoSaveOfficial) {
                        this.quickSaveCourseGrade(courseId, g, score);
                        return;
                    }
                    this.overrides[courseId] = { grade: g, total_score: score };
                },

                clearOverride(courseId) {
                    delete this.overrides[courseId];
                },

                addHypotheticalCourse() {
                    if (!this.newHypo.term_id || !this.newHypo.code.trim()) return;
                    this.hypotheticalCourses.push({
                        uid: Date.now() + Math.random(),
                        term_id: this.newHypo.term_id,
                        code: this.newHypo.code.trim().toUpperCase(),
                        title: this.newHypo.title.trim() || 'Hypothetical Course',
                        credit_hours: Math.max(1, Number(this.newHypo.credit_hours) || 3),
                        grade: this.newHypo.grade,
                        total_score: this.isIncomplete(this.newHypo.grade) ? null : this.gradeMidpoint(this.newHypo.grade),
                        is_retake: Boolean(this.newHypo.is_retake),
                        replaces_course_id: this.newHypo.replaces_course_id ? Number(this.newHypo.replaces_course_id) : null,
                    });
                    this.newHypo.code = '';
                    this.newHypo.title = '';
                    this.newHypo.is_retake = false;
                    this.newHypo.replaces_course_id = '';
                },

                resetSimulator() {
                    this.overrides = {};
                    this.hypotheticalCourses = [];
                },

                hasScenarioChanges() {
                    return Object.keys(this.overrides).length > 0 || this.hypotheticalCourses.length > 0;
                },

                changeSummaryText() {
                    const mod = Object.keys(this.overrides).length;
                    const added = this.hypotheticalCourses.length;
                    return `Active scenario: ${mod} grade adjustment(s), ${added} hypothetical course(s).`;
                },

                buildEvaluationList(includeScenario) {
                    const rows = [];
                    for (const c of this.allCoursesFlat()) {
                        const grade = includeScenario ? this.getScenarioGrade(c) : c.grade;
                        const score = includeScenario ? this.getScenarioScore(c) : c.total_score;
                        rows.push({
                            key: c.id,
                            code: c.code,
                            level: Number(c.level) || 100,
                            credit_hours: Number(c.credit_hours) || 0,
                            grade,
                            total_score: score,
                            is_retake: Boolean(c.is_retake),
                            replaces_course_id: c.replaces_course_id,
                        });
                    }
                    if (includeScenario) {
                        for (const hc of this.hypotheticalCourses) {
                            const targetTerm = this.terms.find((t) => Number(t.id) === Number(hc.term_id));
                            rows.push({
                                key: 'hc_' + hc.uid,
                                code: hc.code,
                                level: targetTerm ? Number(targetTerm.level) : 100,
                                credit_hours: Number(hc.credit_hours) || 0,
                                grade: hc.grade,
                                total_score: hc.total_score,
                                is_retake: Boolean(hc.is_retake),
                                replaces_course_id: hc.replaces_course_id,
                            });
                        }
                    }
                    return rows;
                },

                computeWeightedMetrics(rows) {
                    // Apply Retake replacement (exclude superseded E/F attempts)
                    const superseded = new Set();
                    for (const row of rows) {
                        if (!row.is_retake || !row.grade || this.isIncomplete(row.grade)) continue;
                        if (row.replaces_course_id) {
                            superseded.add(row.replaces_course_id);
                            continue;
                        }
                        const target = rows.find((cand) =>
                            cand.key !== row.key &&
                            !superseded.has(cand.key) &&
                            String(cand.code).toUpperCase() === String(row.code).toUpperCase() &&
                            (String(cand.grade || '').toUpperCase() === 'E' || String(cand.grade || '').toUpperCase() === 'F')
                        );
                        if (target) superseded.add(target.key);
                    }

                    const byLevel = {};
                    let totalWeighted = 0;
                    let totalCredits = 0;

                    for (const row of rows) {
                        if (superseded.has(row.key)) continue;
                        if (!row.grade || this.isIncomplete(row.grade)) continue;
                        if (row.credit_hours <= 0) continue;

                        let val = null;
                        if (this.gradingSystem === 'cwa') {
                            val = row.total_score !== null && row.total_score !== undefined
                                ? Number(row.total_score)
                                : this.gradeMidpoint(row.grade);
                        } else {
                            val = this.gradePoint(row.grade);
                        }
                        if (val === null) continue;

                        totalWeighted += row.credit_hours * val;
                        totalCredits += row.credit_hours;

                        const lvl = Number(row.level) || 100;
                        if (!byLevel[lvl]) byLevel[lvl] = { weighted: 0, credits: 0 };
                        byLevel[lvl].weighted += row.credit_hours * val;
                        byLevel[lvl].credits += row.credit_hours;
                    }

                    const prior = this.priorBaseline || {};
                    const priorCredits = Number(prior.credits) || 0;
                    const priorNumerator = Number(prior.numerator) || 0;
                    const priorLevelScores = prior.level_scores || {};

                    if (priorCredits > 0) {
                        totalWeighted += priorNumerator;
                        totalCredits += priorCredits;
                    }

                    if (totalCredits === 0 && Object.keys(priorLevelScores).length === 0) {
                        return { score: null, credits: 0 };
                    }

                    if (LEVEL_WEIGHTS) {
                        let lvlWeightedSum = 0;
                        let lvlWeightTotal = 0;
                        const weightValues = Object.values(LEVEL_WEIGHTS);
                        const fallbackHigh = weightValues[weightValues.length - 1] || 1;
                        const fallbackLow = weightValues[0] || 1;

                        const mergedLevelScores = {};
                        for (const [lvlStr, scoreVal] of Object.entries(priorLevelScores)) {
                            if (scoreVal !== null && scoreVal !== undefined) {
                                mergedLevelScores[Number(lvlStr)] = Number(scoreVal);
                            }
                        }
                        for (const [lvlStr, bucket] of Object.entries(byLevel)) {
                            if (bucket.credits <= 0) continue;
                            mergedLevelScores[Number(lvlStr)] = +(bucket.weighted / bucket.credits).toFixed(2);
                        }

                        for (const [lvlStr, lvlAvg] of Object.entries(mergedLevelScores)) {
                            const lvl = Number(lvlStr);
                            const w = LEVEL_WEIGHTS[lvl] ?? (lvl >= 400 ? fallbackHigh : fallbackLow);
                            lvlWeightedSum += w * lvlAvg;
                            lvlWeightTotal += w;
                        }

                        if (lvlWeightTotal > 0) {
                            return {
                                score: +(lvlWeightedSum / lvlWeightTotal).toFixed(2),
                                credits: totalCredits,
                            };
                        }
                    }

                    if (totalCredits === 0) return { score: null, credits: 0 };

                    return {
                        score: +(totalWeighted / totalCredits).toFixed(2),
                        credits: totalCredits,
                    };
                },

                baselineScore() {
                    return this.computeWeightedMetrics(this.buildEvaluationList(false)).score;
                },

                baselineCredits() {
                    return this.computeWeightedMetrics(this.buildEvaluationList(false)).credits;
                },

                projectedScore() {
                    return this.computeWeightedMetrics(this.buildEvaluationList(true)).score;
                },

                projectedCredits() {
                    return this.computeWeightedMetrics(this.buildEvaluationList(true)).credits;
                },

                scenarioDelta() {
                    const base = this.baselineScore();
                    const proj = this.projectedScore();
                    if (base === null || proj === null) return null;
                    return +(proj - base).toFixed(2);
                },

                targetEvaluation() {
                    const target = Number(this.targetCheck);
                    const proj = this.projectedScore();
                    if (!target || Number.isNaN(target) || proj === null) {
                        return { status: 'empty' };
                    }
                    const suffix = this.gradingSystem === 'cwa' ? '%' : '';
                    if (proj >= target) {
                        const margin = +(proj - target).toFixed(2);
                        return {
                            status: 'reached',
                            message: margin > 0
                                ? `Projected ${proj.toFixed(2)}${suffix} exceeds your ${target.toFixed(2)}${suffix} goal by +${margin.toFixed(2)}.`
                                : `Projected ${proj.toFixed(2)}${suffix} hits your ${target.toFixed(2)}${suffix} target right on the mark.`,
                        };
                    }

                    const gap = +(target - proj).toFixed(2);
                    const suggestion = this.findUpgradeHint(target);

                    return {
                        status: 'short',
                        headline: `Short by ${gap.toFixed(2)}${suffix}`,
                        suggestion,
                    };
                },

                findUpgradeHint(target) {
                    const baseRows = this.buildEvaluationList(true);
                    const upgradeable = baseRows.filter((r) => r.grade && !this.isIncomplete(r.grade) && UPGRADE_ORDER.indexOf(r.grade) >= 0 && r.grade !== 'A');

                    // First look for a single 1-step grade upgrade that reaches target
                    for (const cand of upgradeable) {
                        const curIdx = UPGRADE_ORDER.indexOf(cand.grade);
                        const nextGrade = UPGRADE_ORDER[curIdx + 1];
                        const testRows = baseRows.map((r) => r.key === cand.key ? { ...r, grade: nextGrade, total_score: this.gradeMidpoint(nextGrade) } : r);
                        const testScore = this.computeWeightedMetrics(testRows).score;
                        if (testScore !== null && testScore >= target) {
                            return `Try upgrading ${cand.code} from ${cand.grade} to ${nextGrade} (reaches ${testScore.toFixed(2)}).`;
                        }
                    }

                    // Otherwise suggest the highest-impact single-step upgrade
                    let best = null;
                    for (const cand of upgradeable) {
                        const curIdx = UPGRADE_ORDER.indexOf(cand.grade);
                        const nextGrade = UPGRADE_ORDER[curIdx + 1];
                        const testRows = baseRows.map((r) => r.key === cand.key ? { ...r, grade: nextGrade, total_score: this.gradeMidpoint(nextGrade) } : r);
                        const testScore = this.computeWeightedMetrics(testRows).score;
                        if (testScore !== null && (!best || testScore > best.score)) {
                            best = { code: cand.code, from: cand.grade, to: nextGrade, score: testScore };
                        }
                    }

                    if (best) {
                        return `Try upgrading ${best.code} from ${best.from} to ${best.to} (lifts total to ${best.score.toFixed(2)}).`;
                    }

                    return 'Try adding an additional 3-credit A course or retaking an earlier low grade.';
                },

                async saveScenarioAsOfficial() {
                    if (!this.hasScenarioChanges() || this.savingScenario) return;
                    this.savingScenario = true;

                    const updates = Object.entries(this.overrides).map(([courseId, val]) => ({
                        course_id: Number(courseId),
                        grade: val.grade,
                        total_score: val.total_score,
                    }));

                    const newCourses = this.hypotheticalCourses.map((hc) => ({
                        academic_term_id: Number(hc.term_id),
                        code: hc.code,
                        title: hc.title,
                        credit_hours: Number(hc.credit_hours),
                        grade: hc.grade,
                        total_score: hc.total_score,
                        is_retake: Boolean(hc.is_retake),
                        replaces_course_id: hc.replaces_course_id,
                    }));

                    try {
                        const res = await fetch(payload.commit_scenario_url, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': payload.csrf,
                            },
                            body: JSON.stringify({
                                updates,
                                new_courses: newCourses,
                            }),
                        });

                        if (res.ok) {
                            window.location.reload();
                        }
                    } finally {
                        this.savingScenario = false;
                    }
                },

                computeCaTargets(caScore, caWeight) {
                    const weight = Number(caWeight) || 40;
                    const examWeight = Math.max(1, 100 - weight);
                    const ca = Math.max(0, Math.min(weight, Number(caScore) || 0));
                    return [
                        { grade: 'A', threshold: 80 },
                        { grade: 'B+', threshold: 75 },
                        { grade: 'B', threshold: 70 },
                    ].map((b) => {
                        const rawNeeded = +(b.threshold - ca).toFixed(2);
                        const secured = rawNeeded <= 0;
                        const reachable = rawNeeded <= examWeight;
                        return {
                            grade: b.grade,
                            threshold: b.threshold,
                            examWeight,
                            needed: secured ? 0 : rawNeeded,
                            secured,
                            reachable,
                        };
                    });
                },

                classify(score) {
                    if (score === null || score === undefined) return { label: 'No Grades Yet' };
                    for (const band of CUTOFFS) {
                        if (score >= band.min) return { label: band.label };
                    }
                    return { label: 'Fail' };
                },

                formatScore(score) {
                    if (score === null || score === undefined) return '—';
                    return Number(score).toFixed(2) + (this.gradingSystem === 'cwa' ? '%' : '');
                },
            };
        }
    </script>
</x-app-layout>
