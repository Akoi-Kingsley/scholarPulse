<x-app-layout>
    <x-slot name="title">Timetable</x-slot>

    <x-slot name="header">
        <h1 class="text-base font-bold text-[#1B365D]">Timetable</h1>
    </x-slot>

    @php
        $todayName = now()->format('l');
        $defaultMobileDay = in_array($todayName, $days, true) ? $todayName : 'Monday';
        $shortDays = [
            'Monday' => 'Mon',
            'Tuesday' => 'Tue',
            'Wednesday' => 'Wed',
            'Thursday' => 'Thu',
            'Friday' => 'Fri',
            'Saturday' => 'Sat',
        ];
        $tagStyles = [
            'teal' => ['border' => 'border-l-[#0D9488]', 'bg' => 'bg-teal-50/50', 'badge' => 'bg-teal-100 text-teal-800'],
            'navy' => ['border' => 'border-l-[#1B365D]', 'bg' => 'bg-slate-50', 'badge' => 'bg-[#1B365D]/10 text-[#1B365D]'],
            'amber' => ['border' => 'border-l-amber-500', 'bg' => 'bg-amber-50/50', 'badge' => 'bg-amber-100 text-amber-800'],
            'indigo' => ['border' => 'border-l-indigo-500', 'bg' => 'bg-indigo-50/50', 'badge' => 'bg-indigo-100 text-indigo-800'],
            'emerald' => ['border' => 'border-l-emerald-500', 'bg' => 'bg-emerald-50/50', 'badge' => 'bg-emerald-100 text-emerald-800'],
        ];
    @endphp

    <div
        x-data="{
            activeDay: @js($defaultMobileDay),
            addModalOpen: false,
            form: {
                course_id: @js($courses->first()?->id ?? ''),
                day_of_week: @js($defaultMobileDay),
                start_time: '08:30',
                end_time: '10:30',
                venue: '',
                lecturer_name: '',
                class_type: 'Lecture',
                color_tag: 'teal',
            },
            conflicts: [],
            checkingConflict: false,
            openAddModal(day = null) {
                if (day) this.form.day_of_week = day;
                this.addModalOpen = true;
                this.checkOverlap();
            },
            async checkOverlap() {
                if (!this.form.day_of_week || !this.form.start_time || !this.form.end_time || this.form.end_time <= this.form.start_time) {
                    this.conflicts = [];
                    return;
                }
                this.checkingConflict = true;
                try {
                    const params = new URLSearchParams({
                        day_of_week: this.form.day_of_week,
                        start_time: this.form.start_time,
                        end_time: this.form.end_time,
                    });
                    const res = await fetch(@js(route('timetable.check-conflict')) + '?' + params.toString(), {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.conflicts = data.conflicts || [];
                    }
                } finally {
                    this.checkingConflict = false;
                }
            }
        }"
        class="mx-auto max-w-7xl space-y-6"
    >
        <!-- Top Live Status + Action Banner -->
        <div class="flex flex-col gap-4 rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div class="flex items-start gap-3.5 min-w-0">
                @if($todayStatus['status'] === 'happening_now')
                    <span class="mt-1 inline-flex h-3 w-3 shrink-0 rounded-full bg-emerald-500 ring-4 ring-emerald-100 animate-pulse"></span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[11px] font-extrabold text-emerald-800">Happening Now</span>
                            <span class="text-xs font-bold text-[#1B365D]">{{ $todayStatus['active_class']->course->code }} — {{ $todayStatus['active_class']->course->title }}</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-600">
                            {{ $todayStatus['active_class']->formatted_time_window }} • {{ $todayStatus['countdown_label'] }}
                        </p>
                    </div>
                @elseif($todayStatus['status'] === 'up_next')
                    <span class="mt-1 inline-flex h-3 w-3 shrink-0 rounded-full bg-[#0D9488] ring-4 ring-teal-100"></span>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-teal-50 px-2.5 py-0.5 text-[11px] font-extrabold text-[#0D9488] ring-1 ring-teal-600/20">Up Next Today</span>
                            <span class="text-xs font-bold text-[#1B365D]">{{ $todayStatus['next_class']->course->code }} — {{ $todayStatus['next_class']->course->title }}</span>
                        </div>
                        <p class="mt-1 text-xs text-slate-600">
                            {{ $todayStatus['next_class']->formatted_time_window }} • {{ $todayStatus['countdown_label'] }}
                        </p>
                    </div>
                @else
                    <span class="mt-1 inline-flex h-3 w-3 shrink-0 rounded-full bg-slate-300"></span>
                    <div class="min-w-0">
                        <p class="text-sm font-bold text-[#1B365D]">{{ $todayStatus['countdown_label'] }}</p>
                        @if($todayStatus['next_day_class'])
                            <p class="mt-0.5 text-xs text-slate-500">
                                Next scheduled: <strong class="text-slate-700">{{ $todayStatus['next_day_class']->day_of_week }}</strong> — {{ $todayStatus['next_day_class']->course->code }} at {{ \Carbon\Carbon::parse($todayStatus['next_day_class']->start_time)->format('g:i A') }}
                                @if($todayStatus['next_day_class']->venue)
                                    ({{ $todayStatus['next_day_class']->venue }})
                                @endif
                            </p>
                        @else
                            <p class="mt-0.5 text-xs text-slate-500">Add your weekly lectures, tutorials, and lab times to unlock live countdowns.</p>
                        @endif
                    </div>
                @endif
            </div>

            <button
                type="button"
                @click="openAddModal()"
                :disabled="{{ $courses->isEmpty() ? 'true' : 'false' }}"
                class="inline-flex shrink-0 items-center justify-center gap-1.5 rounded-xl bg-[#0D9488] px-4 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-teal-700 disabled:opacity-50 transition"
            >
                + Add Class
            </button>
        </div>

        @if($courses->isEmpty())
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                <p class="text-sm font-bold text-[#1B365D]">No courses added yet</p>
                <a href="{{ route('academics.index') }}" class="mt-3 inline-flex rounded-xl bg-[#1B365D] px-4 py-2 text-xs font-bold text-white hover:bg-[#152B4A]">
                    Add Course
                </a>
            </div>
        @else
            <!-- MOBILE DAY SWITCHER (Mon–Sat Pills, defaults to Today) -->
            <div class="lg:hidden space-y-4">
                <div class="flex gap-1.5 overflow-x-auto pb-1">
                    @foreach($days as $day)
                        <button
                            type="button"
                            @click="activeDay = @js($day)"
                            :class="activeDay === @js($day) ? 'bg-[#0D9488] text-white shadow-xs' : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-50'"
                            class="flex-1 min-w-[54px] rounded-xl px-3 py-2.5 text-center text-xs font-bold transition"
                        >
                            <span>{{ $shortDays[$day] }}</span>
                            @if($weeklyGrid[$day]->count() > 0)
                                <span class="ml-1 text-[10px] opacity-80">({{ $weeklyGrid[$day]->count() }})</span>
                            @endif
                        </button>
                    @endforeach
                </div>

                @foreach($days as $day)
                    <div x-show="activeDay === @js($day)" x-cloak class="space-y-3">
                        <div class="flex items-center justify-between px-1">
                            <h2 class="text-sm font-extrabold text-[#1B365D]">
                                {{ $day }}
                                @if($day === $todayName)
                                    <span class="ml-1.5 rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-bold text-[#0D9488]">Today</span>
                                @endif
                            </h2>
                            <button type="button" @click="openAddModal(@js($day))" class="text-xs font-bold text-[#0D9488] hover:underline">+ Add on {{ $shortDays[$day] }}</button>
                        </div>

                        @if($weeklyGrid[$day]->isEmpty())
                            <div class="rounded-2xl border border-dashed border-slate-200 bg-white p-8 text-center text-xs text-slate-500">
                                No classes scheduled for {{ $day }}.
                            </div>
                        @else
                            @foreach($weeklyGrid[$day] as $slot)
                                @php $style = $tagStyles[$slot->color_tag] ?? $tagStyles['teal']; @endphp
                                <div class="rounded-2xl border border-slate-200 border-l-4 {{ $style['border'] }} {{ $style['bg'] }} bg-white p-4 shadow-2xs">
                                    <div class="flex items-start justify-between gap-2">
                                        <div>
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                <span class="rounded-md bg-[#1B365D] px-2 py-0.5 text-[11px] font-bold text-white">{{ $slot->course->code }}</span>
                                                <span class="rounded-md px-2 py-0.5 text-[10px] font-bold {{ $style['badge'] }}">{{ $slot->class_type }}</span>
                                            </div>
                                            <h3 class="mt-2 text-sm font-extrabold text-[#1B365D]">{{ $slot->course->title }}</h3>
                                            <p class="mt-1 text-xs font-semibold text-slate-700">🕒 {{ $slot->formatted_time_window }}</p>
                                            <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs text-slate-500">
                                                @if($slot->venue)
                                                    <span class="rounded-md bg-white px-2 py-0.5 font-semibold text-slate-700 ring-1 ring-slate-200">📍 {{ $slot->venue }}</span>
                                                @endif
                                                @if($slot->lecturer_name)
                                                    <span>👤 {{ $slot->lecturer_name }}</span>
                                                @endif
                                            </div>
                                        </div>
                                        <form method="POST" action="{{ route('timetable.destroy', $slot) }}" onsubmit="return confirm('Remove this class slot?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-50 hover:text-rose-600 transition" aria-label="Delete class">
                                                &times;
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            @endforeach
                        @endif
                    </div>
                @endforeach
            </div>

            <!-- DESKTOP MONDAY–SATURDAY COLUMN GRID -->
            <div class="hidden lg:grid lg:grid-cols-6 gap-4">
                @foreach($days as $day)
                    @php $isToday = $day === $todayName; @endphp
                    <div class="flex flex-col rounded-2xl border {{ $isToday ? 'border-[#0D9488] ring-1 ring-[#0D9488]/30' : 'border-slate-200' }} bg-white shadow-2xs overflow-hidden">
                        <div class="flex items-center justify-between px-3.5 py-3 border-b {{ $isToday ? 'bg-[#0D9488] text-white border-teal-600' : 'bg-slate-50 text-[#1B365D] border-slate-100' }}">
                            <div>
                                <h2 class="text-xs font-extrabold uppercase tracking-wide">{{ $day }}</h2>
                                <p class="text-[10px] {{ $isToday ? 'text-teal-100' : 'text-slate-400' }}">
                                    {{ $weeklyGrid[$day]->count() }} {{ \Illuminate\Support\Str::plural('class', $weeklyGrid[$day]->count()) }}
                                </p>
                            </div>
                            <button
                                type="button"
                                @click="openAddModal(@js($day))"
                                class="rounded-lg px-2 py-1 text-xs font-bold transition {{ $isToday ? 'bg-white/20 text-white hover:bg-white/30' : 'bg-white text-[#0D9488] ring-1 ring-slate-200 hover:bg-teal-50' }}"
                                title="Add class on {{ $day }}"
                            >
                                +
                            </button>
                        </div>

                        <div class="flex-1 space-y-2.5 p-2.5">
                            @if($weeklyGrid[$day]->isEmpty())
                                <div class="flex h-28 items-center justify-center rounded-xl border border-dashed border-slate-200 text-center px-2">
                                    <span class="text-[11px] text-slate-400">Free day</span>
                                </div>
                            @else
                                @foreach($weeklyGrid[$day] as $slot)
                                    @php $style = $tagStyles[$slot->color_tag] ?? $tagStyles['teal']; @endphp
                                    <div class="group relative rounded-xl border border-slate-200 border-l-4 {{ $style['border'] }} {{ $style['bg'] }} p-3 transition hover:shadow-xs">
                                        <div class="flex items-start justify-between gap-1">
                                            <span class="rounded bg-[#1B365D] px-1.5 py-0.5 text-[10px] font-extrabold text-white">
                                                {{ $slot->course->code }}
                                            </span>
                                            <form method="POST" action="{{ route('timetable.destroy', $slot) }}" onsubmit="return confirm('Remove {{ addslashes($slot->course->code) }} on {{ $day }}?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="rounded p-0.5 text-slate-400 opacity-0 group-hover:opacity-100 hover:text-rose-600 transition" title="Remove class">
                                                    &times;
                                                </button>
                                            </form>
                                        </div>

                                        <p class="mt-1.5 line-clamp-2 text-xs font-bold text-[#1B365D] leading-snug">
                                            {{ $slot->course->title }}
                                        </p>

                                        <p class="mt-1.5 text-[11px] font-semibold text-slate-700">
                                            {{ $slot->formatted_time_window }}
                                        </p>

                                        <div class="mt-2 flex flex-wrap items-center gap-1">
                                            <span class="rounded px-1.5 py-0.5 text-[10px] font-bold {{ $style['badge'] }}">
                                                {{ $slot->class_type }}
                                            </span>
                                            @if($slot->venue)
                                                <span class="rounded bg-white px-1.5 py-0.5 text-[10px] font-semibold text-slate-600 ring-1 ring-slate-200">
                                                    📍 {{ $slot->venue }}
                                                </span>
                                            @endif
                                        </div>

                                        @if($slot->lecturer_name)
                                            <p class="mt-1.5 truncate text-[10px] text-slate-500">{{ $slot->lecturer_name }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <!-- MODAL: Add Class Slot with Live Conflict Detection -->
        <div
            x-show="addModalOpen"
            x-cloak
            @keydown.escape.window="addModalOpen = false"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
        >
            <div @click.away="addModalOpen = false" class="w-full max-w-lg overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="flex items-center justify-between bg-[#1B365D] px-6 py-4 text-white">
                    <h3 class="text-base font-bold">Add Class Slot</h3>
                    <button type="button" @click="addModalOpen = false" class="text-white/75 hover:text-white">&times;</button>
                </div>

                <form method="POST" action="{{ route('timetable.store') }}" class="space-y-4 p-6">
                    @csrf

                    <!-- Live Overlap / Conflict Warning -->
                    <div
                        x-show="conflicts.length > 0"
                        x-cloak
                        class="rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-900"
                    >
                        <p class="font-extrabold">⚠ Timetable Overlap Detected</p>
                        <ul class="mt-1 list-disc pl-4 space-y-0.5">
                            <template x-for="c in conflicts" :key="c.id">
                                <li>
                                    Overlaps with <strong x-text="c.course_code"></strong> (<span x-text="c.class_type"></span>) at <span x-text="c.time_window"></span>
                                    <span x-show="c.venue" x-text="' — ' + c.venue"></span>
                                </li>
                            </template>
                        </ul>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Course</label>
                        <select name="course_id" x-model="form.course_id" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                            @foreach($courses as $c)
                                <option value="{{ $c->id }}">{{ $c->code }} — {{ $c->title }} ({{ $c->academicTerm->full_label }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-3">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Day of Week</label>
                            <select name="day_of_week" x-model="form.day_of_week" @change="checkOverlap()" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                                @foreach($days as $day)
                                    <option value="{{ $day }}">{{ $day }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Start Time</label>
                            <input type="time" name="start_time" x-model="form.start_time" @change="checkOverlap()" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">End Time</label>
                            <input type="time" name="end_time" x-model="form.end_time" @change="checkOverlap()" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Venue / Lecture Hall</label>
                            <input type="text" name="venue" x-model="form.venue" placeholder="e.g., NLT 6, LT 20, CS Lab 1" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Class Type</label>
                            <select name="class_type" x-model="form.class_type" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                                @foreach($classTypes as $type)
                                    <option value="{{ $type }}">{{ $type }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Lecturer / TA (Optional)</label>
                            <input type="text" name="lecturer_name" x-model="form.lecturer_name" placeholder="e.g., Dr. Mensah" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Color Tag</label>
                            <select name="color_tag" x-model="form.color_tag" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm capitalize focus:border-[#0D9488] focus:ring-[#0D9488]">
                                @foreach($colorTags as $tag)
                                    <option value="{{ $tag }}">{{ ucfirst($tag) }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
                        <button type="button" @click="addModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700 transition">
                            Save Class Slot
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</x-app-layout>
