@props([
    'courses' => [],
    'defaultCourseId' => null,
    'defaultMilestoneId' => null,
])

<div
    x-data="pomodoroWidget({
        courses: @js($courses),
        defaultCourseId: @js($defaultCourseId),
        defaultMilestoneId: @js($defaultMilestoneId),
        logUrl: @js(route('study-sessions.store')),
        csrf: @js(csrf_token()),
    })"
    class="rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden"
>
    <!-- Header -->
    <div class="flex items-center justify-between bg-[#1B365D] px-5 py-4 text-white">
        <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-teal-300">Course-Linked Focus Timer</span>
            <h3 class="text-sm font-bold">Pomodoro Study Session</h3>
        </div>
        <span
            :class="mode === 'focus' ? 'bg-[#0D9488] text-white' : 'bg-amber-400/20 text-amber-200 ring-1 ring-amber-300/40'"
            class="rounded-full px-2.5 py-1 text-[11px] font-bold uppercase tracking-wide"
            x-text="mode === 'focus' ? 'Focus Block' : 'Break Time'"
        ></span>
    </div>

    <div class="p-5 space-y-4">
        <!-- Preset Buttons -->
        <div class="grid grid-cols-3 gap-2">
            <button
                type="button"
                @click="applyPreset('25-5', 25, 5)"
                :class="preset === '25-5' ? 'bg-teal-50 border-[#0D9488] text-[#1B365D] ring-1 ring-[#0D9488]' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                class="rounded-xl border px-2 py-2 text-center text-xs font-semibold transition"
            >
                25m / 5m
                <span class="block text-[10px] font-normal text-slate-400">Classic</span>
            </button>
            <button
                type="button"
                @click="applyPreset('50-10', 50, 10)"
                :class="preset === '50-10' ? 'bg-teal-50 border-[#0D9488] text-[#1B365D] ring-1 ring-[#0D9488]' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                class="rounded-xl border px-2 py-2 text-center text-xs font-semibold transition"
            >
                50m / 10m
                <span class="block text-[10px] font-normal text-slate-400">Deep Work</span>
            </button>
            <button
                type="button"
                @click="applyPreset('custom', customMinutes, 5)"
                :class="preset === 'custom' ? 'bg-teal-50 border-[#0D9488] text-[#1B365D] ring-1 ring-[#0D9488]' : 'border-slate-200 text-slate-600 hover:bg-slate-50'"
                class="rounded-xl border px-2 py-2 text-center text-xs font-semibold transition"
            >
                Custom
                <span class="block text-[10px] font-normal text-slate-400" x-text="customMinutes + 'm'"></span>
            </button>
        </div>

        <!-- Custom Minutes Input -->
        <div x-show="preset === 'custom'" x-cloak class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2">
            <label class="text-xs font-semibold text-slate-600">Focus Minutes:</label>
            <input
                type="number"
                min="1"
                max="180"
                x-model.number="customMinutes"
                @change="applyPreset('custom', Math.max(1, Math.min(180, customMinutes || 25)), 5)"
                class="w-20 rounded-lg border-slate-300 py-1 text-xs font-bold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
            >
            <span class="text-xs text-slate-400">min</span>
        </div>

        <!-- Course & Milestone Selectors -->
        <div class="space-y-2.5">
            <div>
                <label class="block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Course</label>
                <select
                    x-model.number="selectedCourseId"
                    @change="onCourseChanged()"
                    class="mt-1 block w-full rounded-xl border-slate-300 text-xs font-medium text-slate-800 focus:border-[#0D9488] focus:ring-[#0D9488]"
                >
                    <template x-if="courses.length === 0">
                        <option value="">Add a course in Academics first</option>
                    </template>
                    <template x-for="course in courses" :key="course.id">
                        <option :value="course.id" x-text="course.code + ' — ' + course.title"></option>
                    </template>
                </select>
            </div>

            <div x-show="availableMilestones().length > 0">
                <label class="block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Weekly Topic / Milestone (Optional)</label>
                <select
                    x-model="selectedMilestoneId"
                    class="mt-1 block w-full rounded-xl border-slate-300 text-xs text-slate-700 focus:border-[#0D9488] focus:ring-[#0D9488]"
                >
                    <option value="">General course revision</option>
                    <template x-for="m in availableMilestones()" :key="m.id">
                        <option :value="m.id" x-text="m.topic_title"></option>
                    </template>
                </select>
            </div>
        </div>

        <!-- Circular Countdown Display -->
        <div class="flex flex-col items-center py-2">
            <div class="relative flex h-36 w-36 items-center justify-center">
                <svg class="h-full w-full -rotate-90" viewBox="0 0 120 120">
                    <circle cx="60" cy="60" r="52" stroke="#E2E8F0" stroke-width="8" fill="none" />
                    <circle
                        cx="60"
                        cy="60"
                        r="52"
                        :stroke="mode === 'focus' ? '#0D9488' : '#F59E0B'"
                        stroke-width="8"
                        stroke-linecap="round"
                        fill="none"
                        :stroke-dasharray="circumference"
                        :stroke-dashoffset="strokeDashoffset()"
                        class="transition-all duration-500"
                    />
                </svg>
                <div class="absolute inset-0 flex flex-col items-center justify-center">
                    <span class="font-mono text-3xl font-extrabold tracking-tight text-[#1B365D]" x-text="formattedTime()"></span>
                    <span class="mt-0.5 text-[11px] font-medium text-slate-400" x-text="running ? 'In Progress' : 'Ready'"></span>
                </div>
            </div>
        </div>

        <!-- Controls -->
        <div class="flex items-center gap-2">
            <button
                type="button"
                @click="toggleTimer()"
                :disabled="!selectedCourseId"
                class="flex-1 rounded-xl bg-[#1B365D] px-4 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-[#152B4A] disabled:opacity-50 transition"
                x-text="running ? 'Pause' : (secondsLeft < totalSeconds ? 'Resume' : 'Start Focus')"
            ></button>
            <button
                type="button"
                @click="resetTimer()"
                class="rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition"
            >
                Reset
            </button>
        </div>

        <button
            type="button"
            @click="logSessionNow()"
            :disabled="!selectedCourseId || logging"
            class="flex w-full items-center justify-center gap-2 rounded-xl bg-teal-50 px-4 py-2.5 text-xs font-bold text-[#0D9488] ring-1 ring-inset ring-teal-600/20 hover:bg-teal-100 disabled:opacity-50 transition"
        >
            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
            </svg>
            <span x-text="logging ? 'Logging Session...' : 'Log Session Now (' + focusMinutes + 'm)'"></span>
        </button>

        <div x-show="statusMessage" x-cloak x-transition class="rounded-xl bg-emerald-50 px-3 py-2 text-center text-xs font-semibold text-emerald-700" x-text="statusMessage"></div>
    </div>
</div>

@once
    <script>
        function pomodoroWidget(config) {
            return {
                courses: config.courses || [],
                selectedCourseId: config.defaultCourseId || (config.courses && config.courses.length ? config.courses[0].id : ''),
                selectedMilestoneId: config.defaultMilestoneId || '',
                preset: '25-5',
                focusMinutes: 25,
                breakMinutes: 5,
                customMinutes: 35,
                mode: 'focus',
                totalSeconds: 25 * 60,
                secondsLeft: 25 * 60,
                running: false,
                intervalId: null,
                logging: false,
                statusMessage: '',
                circumference: 2 * Math.PI * 52,

                init() {
                    if (!this.selectedCourseId && this.courses.length > 0) {
                        this.selectedCourseId = this.courses[0].id;
                    }
                },

                availableMilestones() {
                    const course = this.courses.find((c) => Number(c.id) === Number(this.selectedCourseId));
                    return course ? (course.milestones || []) : [];
                },

                onCourseChanged() {
                    const milestones = this.availableMilestones();
                    const stillValid = milestones.some((m) => String(m.id) === String(this.selectedMilestoneId));
                    if (!stillValid) {
                        this.selectedMilestoneId = '';
                    }
                },

                applyPreset(name, focusMins, breakMins) {
                    this.stopInterval();
                    this.preset = name;
                    this.focusMinutes = Math.max(1, Number(focusMins) || 25);
                    this.breakMinutes = Math.max(1, Number(breakMins) || 5);
                    this.mode = 'focus';
                    this.totalSeconds = this.focusMinutes * 60;
                    this.secondsLeft = this.totalSeconds;
                },

                toggleTimer() {
                    if (this.running) {
                        this.stopInterval();
                        return;
                    }
                    this.running = true;
                    this.statusMessage = '';
                    this.intervalId = setInterval(() => {
                        if (this.secondsLeft > 1) {
                            this.secondsLeft -= 1;
                        } else {
                            this.secondsLeft = 0;
                            this.handleBlockComplete();
                        }
                    }, 1000);
                },

                stopInterval() {
                    this.running = false;
                    if (this.intervalId) {
                        clearInterval(this.intervalId);
                        this.intervalId = null;
                    }
                },

                resetTimer() {
                    this.stopInterval();
                    this.totalSeconds = (this.mode === 'focus' ? this.focusMinutes : this.breakMinutes) * 60;
                    this.secondsLeft = this.totalSeconds;
                },

                async handleBlockComplete() {
                    this.stopInterval();
                    this.playChime();

                    if (this.mode === 'focus') {
                        await this.persistSession(this.focusMinutes);
                        this.mode = 'break';
                        this.totalSeconds = this.breakMinutes * 60;
                        this.secondsLeft = this.totalSeconds;
                    } else {
                        this.mode = 'focus';
                        this.totalSeconds = this.focusMinutes * 60;
                        this.secondsLeft = this.totalSeconds;
                        this.statusMessage = 'Break finished — ready for your next focus block!';
                    }
                },

                async logSessionNow() {
                    if (!this.selectedCourseId || this.logging) return;
                    const elapsedMinutes = Math.floor((this.totalSeconds - this.secondsLeft) / 60);
                    const durationToLog = this.mode === 'focus' && elapsedMinutes >= 1 ? elapsedMinutes : this.focusMinutes;
                    this.stopInterval();
                    this.playChime();
                    await this.persistSession(durationToLog);
                    this.resetTimer();
                },

                async persistSession(minutes) {
                    if (!this.selectedCourseId) return;
                    this.logging = true;
                    try {
                        const res = await fetch(config.logUrl, {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': config.csrf,
                            },
                            body: JSON.stringify({
                                course_id: Number(this.selectedCourseId),
                                study_milestone_id: this.selectedMilestoneId ? Number(this.selectedMilestoneId) : null,
                                duration_minutes: Math.max(1, Number(minutes) || 25),
                            }),
                        });

                        if (!res.ok) {
                            throw new Error('Failed to log study session');
                        }

                        const data = await res.json();
                        this.statusMessage = `Logged ${data.session.duration_minutes} min for ${data.session.course_code}!`;
                        window.dispatchEvent(new CustomEvent('study-session-logged', { detail: data }));
                    } catch (err) {
                        this.statusMessage = 'Could not save session. Please try again.';
                    } finally {
                        this.logging = false;
                    }
                },

                formattedTime() {
                    const mins = Math.floor(this.secondsLeft / 60);
                    const secs = this.secondsLeft % 60;
                    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
                },

                strokeDashoffset() {
                    if (this.totalSeconds <= 0) return 0;
                    const progress = 1 - (this.secondsLeft / this.totalSeconds);
                    return this.circumference * (1 - progress);
                },

                playChime() {
                    try {
                        const AudioCtx = window.AudioContext || window.webkitAudioContext;
                        if (!AudioCtx) return;
                        const ctx = new AudioCtx();
                        const now = ctx.currentTime;

                        [523.25, 659.25, 783.99].forEach((freq, idx) => {
                            const osc = ctx.createOscillator();
                            const gain = ctx.createGain();
                            osc.type = 'sine';
                            osc.frequency.setValueAtTime(freq, now + idx * 0.14);
                            gain.gain.setValueAtTime(0.001, now + idx * 0.14);
                            gain.gain.exponentialRampToValueAtTime(0.12, now + idx * 0.14 + 0.04);
                            gain.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.14 + 0.55);
                            osc.connect(gain);
                            gain.connect(ctx.destination);
                            osc.start(now + idx * 0.14);
                            osc.stop(now + idx * 0.14 + 0.6);
                        });
                    } catch (e) {
                        // Ignore audio autoplay restrictions gracefully
                    }
                },
            };
        }
    </script>
@endonce
