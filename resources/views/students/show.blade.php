<x-app-layout>
    <x-slot name="title">{{ $student['name'] }} — Student Profile</x-slot>

    <x-slot name="header">
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-3 min-w-0">
                <a href="{{ route('hub.index') }}" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                    ← Hub
                </a>
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-bold text-[#1B365D]">{{ $student['name'] }}</h1>
                    <p class="hidden sm:block text-xs text-slate-500">Public Campus Profile • Academic grades &amp; CGPA/CWA are always private</p>
                </div>
            </div>
        </div>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        <!-- Hero Identity Card -->
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
            <div class="h-24 bg-gradient-to-r from-[#1B365D] via-[#1B365D] to-[#0D9488]"></div>
            <div class="px-6 pb-6 sm:px-8">
                <div class="-mt-12 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div class="flex items-end gap-4">
                        <div class="h-24 w-24 shrink-0 overflow-hidden rounded-2xl ring-4 ring-white shadow-md">
                            @if($student['avatar_url'])
                                <img src="{{ $student['avatar_url'] }}" alt="{{ $student['name'] }}" class="h-full w-full object-cover">
                            @else
                                <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#0D9488] to-[#1B365D] text-2xl font-extrabold text-white">
                                    {{ $student['initials'] }}
                                </div>
                            @endif
                        </div>
                        <div class="pb-1">
                            <h2 class="text-xl font-extrabold text-[#1B365D]">{{ $student['name'] }}</h2>
                            <p class="text-xs font-medium text-slate-500">{{ $student['institution'] }}</p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if($student['show_level_publicly'] && $student['level'])
                            <span class="inline-flex items-center rounded-full bg-[#1B365D]/10 px-3 py-1 text-xs font-bold text-[#1B365D]">
                                Level {{ $student['level'] }}
                            </span>
                        @endif
                        <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800 ring-1 ring-inset ring-amber-400/40">
                            🔥 {{ $student['study_streak_days'] }}-Day Streak
                        </span>
                        @if(auth()->id() === $student['id'])
                            <a href="{{ route('profile.edit') }}" class="inline-flex items-center rounded-full border border-slate-200 bg-white px-3 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition">
                                Edit Settings
                            </a>
                        @endif
                    </div>
                </div>

                <!-- Program & Bio -->
                <div class="mt-5 space-y-2">
                    @if($student['program_of_study'])
                        <p class="text-xs font-semibold text-[#0D9488]">
                            {{ $student['program_of_study'] }}
                            <span class="mx-1.5 text-slate-300">•</span>
                            <span class="font-medium text-slate-500">Joined {{ $student['joined_label'] }}</span>
                        </p>
                    @endif

                    @if($student['bio'])
                        <p class="rounded-xl border border-slate-100 bg-slate-50/80 px-4 py-3 text-sm leading-relaxed text-slate-700">
                            {{ $student['bio'] }}
                        </p>
                    @else
                        <p class="text-xs italic text-slate-400">No campus bio added yet.</p>
                    @endif
                </div>

                <!-- Contribution & Trust Stats -->
                <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4">
                    <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 text-center">
                        <p class="text-2xl font-extrabold text-[#1B365D]">{{ $student['study_streak_days'] }}</p>
                        <p class="mt-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Day Study Streak</p>
                    </div>
                    <div class="rounded-xl border border-emerald-200/80 bg-emerald-50/50 p-4 text-center">
                        <p class="text-2xl font-extrabold text-emerald-700">{{ $student['verified_solutions_count'] }}</p>
                        <p class="mt-0.5 text-[11px] font-semibold uppercase tracking-wide text-emerald-800/80">Verified Solutions</p>
                    </div>
                    <div class="rounded-xl border border-teal-200/80 bg-teal-50/50 p-4 text-center">
                        <p class="text-2xl font-extrabold text-[#0D9488]">{{ $student['uploaded_materials_count'] }}</p>
                        <p class="mt-0.5 text-[11px] font-semibold uppercase tracking-wide text-teal-900/80">Past Questions Shared</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 text-center">
                        <p class="text-2xl font-extrabold text-[#1B365D]">{{ $student['discussions_count'] }}</p>
                        <p class="mt-0.5 text-[11px] font-semibold uppercase tracking-wide text-slate-500">Hub Discussions</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Optional Peer-Shared Study Momentum (only if share_progress_with_peers = true) -->
        @if($student['public_progress'])
            <div class="rounded-2xl border border-teal-200 bg-gradient-to-br from-white to-teal-50/50 p-6 shadow-2xs">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-extrabold text-[#1B365D]">Study Momentum (Shared with Peers)</h3>
                        <p class="text-xs text-slate-500">Opt-in study habit snapshot — grades and CGPA/CWA are never displayed.</p>
                    </div>
                    <span class="rounded-full bg-teal-100 px-2.5 py-0.5 text-[11px] font-bold text-[#0D9488]">
                        {{ $student['public_progress']['average_mastery_percent'] }}% Avg Mastery
                    </span>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-3">
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Active Study Plans</p>
                        <p class="mt-1 text-lg font-extrabold text-[#1B365D]">{{ $student['public_progress']['study_plans_count'] }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Milestone Mastery</p>
                        <p class="mt-1 text-lg font-extrabold text-[#0D9488]">{{ $student['public_progress']['average_mastery_percent'] }}%</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-white px-4 py-3">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-400">Focused Study Hours</p>
                        <p class="mt-1 text-lg font-extrabold text-[#1B365D]">{{ $student['public_progress']['total_hours_studied'] }} hrs</p>
                    </div>
                </div>
            </div>
        @endif

        <!-- Recent Hub Contributions -->
        <div class="grid gap-6 md:grid-cols-2">
            <!-- Recent Discussions -->
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-2xs">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-[#1B365D]">Recent Q&amp;A Threads</h3>
                    <a href="{{ route('hub.index', ['tab' => 'discussions']) }}" class="text-xs font-bold text-[#0D9488] hover:underline">Open Hub</a>
                </div>
                @if($recentDiscussions->isEmpty())
                    <p class="mt-4 text-xs text-slate-400">No discussions posted yet.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach($recentDiscussions as $disc)
                            <li class="rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                <div class="flex items-center gap-1.5">
                                    <span class="rounded bg-[#1B365D] px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $disc->normalized_course_code }}</span>
                                    <span class="text-[10px] font-semibold text-slate-400">{{ $disc->replies_count }} replies • ▲ {{ $disc->upvotes }}</span>
                                </div>
                                <a href="{{ route('hub.index', ['tab' => 'discussions', 'course' => $disc->normalized_course_code]) }}" class="mt-1.5 block text-xs font-bold text-[#1B365D] hover:text-[#0D9488]">
                                    {{ $disc->title }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>

            <!-- Recent Shared Past Questions & Notes -->
            <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-2xs">
                <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                    <h3 class="text-sm font-extrabold text-[#1B365D]">Uploaded Past Questions &amp; Notes</h3>
                    <a href="{{ route('hub.index', ['tab' => 'vault']) }}" class="text-xs font-bold text-[#0D9488] hover:underline">Open Vault</a>
                </div>
                @if($recentMaterials->isEmpty())
                    <p class="mt-4 text-xs text-slate-400">No shared vault uploads yet.</p>
                @else
                    <ul class="mt-4 space-y-3">
                        @foreach($recentMaterials as $mat)
                            <li class="flex items-start justify-between gap-3 rounded-xl border border-slate-100 bg-slate-50/70 p-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-1.5">
                                        <span class="rounded bg-[#1B365D] px-1.5 py-0.5 text-[10px] font-bold text-white">{{ $mat->normalized_course_code }}</span>
                                        <span class="text-[10px] font-semibold text-[#0D9488]">{{ $mat->material_type_label }}</span>
                                    </div>
                                    <p class="mt-1.5 truncate text-xs font-bold text-[#1B365D]">{{ $mat->title }}</p>
                                    <p class="text-[10px] text-slate-400">{{ $mat->academic_year }} • {{ $mat->downloads_count }} downloads</p>
                                </div>
                                <a href="{{ route('hub.materials.download', $mat) }}" class="shrink-0 rounded-lg bg-[#0D9488] px-2.5 py-1 text-[11px] font-bold text-white hover:bg-teal-700 transition">
                                    Download
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
