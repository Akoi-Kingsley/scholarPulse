<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        <title>Complete Your Profile — ScholarPulse</title>
        <link rel="icon" type="image/svg+xml" href="/favicon.svg">
        <link rel="apple-touch-icon" href="/images/icons/icon-192.png">

        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800&display=swap" rel="stylesheet" />

        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans antialiased bg-slate-50 text-slate-900">
        <div class="min-h-screen py-10 px-4 sm:px-6 lg:px-8 bg-gradient-to-br from-slate-50 via-white to-teal-50/40">
            <div class="mx-auto max-w-2xl">
                <!-- Header -->
                <div class="flex items-center justify-between mb-6">
                    <div class="flex items-center gap-3">
                        <x-app-logo />
                    </div>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-xs font-semibold text-slate-500 hover:text-slate-800">
                            Log out
                        </button>
                    </form>
                </div>

                <!-- Wizard Card -->
                <div
                    x-data="{
                        presets: @js($universityPresets),
                        previewUrl: @js($user->avatar_url),
                        universityPreset: @js(old('university_preset', $user->university_preset ?? 'ucc')),
                        gradingSystem: @js(old('grading_system', $user->grading_system ?? 'cgpa')),
                        institution: @js(old('institution', $user->institution ?: 'University of Cape Coast')),
                        currentLevel: @js((int) old('current_level', $user->current_level ?? 100)),
                        targetScore: @js(old('target_score', $user->target_score ?? '3.60')),
                        createInitialTerm: @js((bool) old('create_initial_term', true)),
                        currentPreset() {
                            return this.presets[this.universityPreset] || this.presets.ucc;
                        },
                        effectiveScaleMax() {
                            if (this.universityPreset === 'custom') {
                                return this.gradingSystem === 'cwa' ? 100 : 4;
                            }
                            return this.currentPreset().scale_max;
                        },
                        effectiveGradingSystem() {
                            if (this.universityPreset === 'custom') return this.gradingSystem;
                            return this.currentPreset().grading_system;
                        },
                        onUniversityChanged() {
                            const p = this.currentPreset();
                            if (p.key !== 'custom') {
                                this.gradingSystem = p.grading_system;
                                this.institution = p.institution_default;
                                this.targetScore = Number(p.suggested_target).toFixed(2);
                            } else {
                                this.targetScore = this.gradingSystem === 'cwa' ? '70.00' : '3.60';
                            }
                        },
                        handleFileChange(event) {
                            const file = event.target.files[0];
                            if (!file) return;
                            const reader = new FileReader();
                            reader.onload = (e) => { this.previewUrl = e.target.result; };
                            reader.readAsDataURL(file);
                        },
                        clearSelection() {
                            this.previewUrl = null;
                            if (this.$refs.avatarInput) this.$refs.avatarInput.value = '';
                        }
                    }"
                    class="rounded-2xl border border-slate-200 bg-white shadow-sm overflow-hidden"
                >
                    <div class="bg-[#1B365D] px-6 py-6 text-white sm:px-8">
                        <h1 class="text-xl font-bold">Welcome, {{ $user->name }}!</h1>
                        <p class="mt-1 text-sm text-slate-200">
                            Select your university so ScholarPulse automatically applies your institution's exact grading scale, level weighting, and degree cutoffs.
                        </p>
                    </div>

                    <form method="POST" action="{{ route('onboarding.store') }}" enctype="multipart/form-data" class="p-6 sm:p-8 space-y-6">
                        @csrf
                        <input type="hidden" name="grading_system" :value="effectiveGradingSystem()">

                        @if($errors->any())
                            <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-700">
                                <p class="font-semibold">Please fix the following errors:</p>
                                <ul class="mt-1 list-disc pl-5 text-xs space-y-0.5">
                                    @foreach($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        <!-- Profile Picture Upload with Live Circular Preview -->
                        <div class="flex flex-col sm:flex-row sm:items-center gap-5 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                            <div class="relative h-20 w-20 shrink-0 rounded-full overflow-hidden ring-4 ring-white shadow-md">
                                <template x-if="previewUrl">
                                    <img :src="previewUrl" alt="Profile Preview" class="h-full w-full object-cover">
                                </template>
                                <template x-if="!previewUrl">
                                    <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#0D9488] to-[#1B365D] text-xl font-bold text-white">
                                        {{ $user->initials }}
                                    </div>
                                </template>
                            </div>

                            <div class="flex-1">
                                <label for="avatar" class="block text-sm font-semibold text-[#1B365D]">Profile Picture (Optional)</label>
                                <p class="mt-0.5 text-xs text-slate-500">JPG, JPEG, PNG, or WEBP up to 2MB. Instant circular preview before saving.</p>
                                <div class="mt-3 flex flex-wrap items-center gap-2.5">
                                    <label class="cursor-pointer inline-flex items-center gap-1.5 rounded-lg bg-white px-3.5 py-2 text-xs font-semibold text-[#1B365D] border border-slate-300 hover:bg-slate-50 transition">
                                        Choose Photo
                                        <input
                                            id="avatar"
                                            x-ref="avatarInput"
                                            type="file"
                                            name="avatar"
                                            accept=".jpg,.jpeg,.png,.webp"
                                            @change="handleFileChange($event)"
                                            class="sr-only"
                                        >
                                    </label>
                                    <button type="button" x-show="previewUrl" x-cloak @click="clearSelection()" class="rounded-lg px-3 py-2 text-xs font-medium text-rose-600 hover:bg-rose-50 transition">
                                        Clear
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Select Your University Preset -->
                        <div class="space-y-3">
                            <div>
                                <label for="university_preset" class="block text-sm font-semibold text-slate-700">Select Your University</label>
                                <select
                                    id="university_preset"
                                    name="university_preset"
                                    x-model="universityPreset"
                                    @change="onUniversityChanged()"
                                    class="mt-1.5 block w-full rounded-xl border-slate-300 text-sm font-semibold text-[#1B365D] shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                                >
                                    @foreach($universityPresets as $key => $preset)
                                        <option value="{{ $key }}">{{ $preset['name'] }} — {{ $preset['scale_label'] }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Live Institutional Rule Preview Card -->
                            <div class="rounded-xl border border-teal-200 bg-teal-50/60 p-4">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="rounded-lg bg-[#1B365D] px-2.5 py-1 text-xs font-bold text-white" x-text="currentPreset().badge"></span>
                                    <span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold text-[#0D9488] ring-1 ring-teal-600/20">
                                        First Class: <span x-text="currentPreset().first_class_cutoff"></span>
                                    </span>
                                </div>
                                <p class="mt-2.5 text-xs leading-relaxed text-slate-700" x-text="currentPreset().formula_summary"></p>
                                <p class="mt-1.5 text-[11px] font-semibold text-[#1B365D]">
                                    Weighting: <span class="font-medium text-slate-600" x-text="currentPreset().level_weighting_label"></span>
                                </p>
                            </div>

                            <!-- Custom Scale Selector (only shown for Other / Custom) -->
                            <div x-show="universityPreset === 'custom'" x-cloak class="grid gap-3 sm:grid-cols-2">
                                <label :class="gradingSystem === 'cgpa' ? 'border-[#0D9488] bg-teal-50/50 ring-1 ring-[#0D9488]' : 'border-slate-200'" class="cursor-pointer rounded-xl border p-3.5 transition">
                                    <div class="flex items-center gap-2.5">
                                        <input type="radio" value="cgpa" x-model="gradingSystem" @change="targetScore = '3.60'" class="text-[#0D9488] focus:ring-[#0D9488]">
                                        <span class="text-xs font-bold text-[#1B365D]">4.0 CGPA Scale</span>
                                    </div>
                                </label>
                                <label :class="gradingSystem === 'cwa' ? 'border-[#0D9488] bg-teal-50/50 ring-1 ring-[#0D9488]' : 'border-slate-200'" class="cursor-pointer rounded-xl border p-3.5 transition">
                                    <div class="flex items-center gap-2.5">
                                        <input type="radio" value="cwa" x-model="gradingSystem" @change="targetScore = '70.00'" class="text-[#0D9488] focus:ring-[#0D9488]">
                                        <span class="text-xs font-bold text-[#1B365D]">Percentage CWA Scale (100%)</span>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- Institution & Program -->
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="institution" class="block text-sm font-semibold text-slate-700">Institution / University Name</label>
                                <input
                                    id="institution"
                                    name="institution"
                                    type="text"
                                    required
                                    x-model="institution"
                                    placeholder="e.g., University of Cape Coast"
                                    class="mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                                >
                            </div>

                            <div>
                                <label for="program_of_study" class="block text-sm font-semibold text-slate-700">Program of Study</label>
                                <input
                                    id="program_of_study"
                                    name="program_of_study"
                                    type="text"
                                    required
                                    value="{{ old('program_of_study', $user->program_of_study) }}"
                                    placeholder="e.g., B.Sc. Computer Science"
                                    class="mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                                >
                            </div>
                        </div>

                        <!-- Current Level & Target Score -->
                        <div class="grid gap-5 sm:grid-cols-2">
                            <div>
                                <label for="current_level" class="block text-sm font-semibold text-slate-700">Current Level</label>
                                <select
                                    id="current_level"
                                    name="current_level"
                                    x-model.number="currentLevel"
                                    required
                                    class="mt-1.5 block w-full rounded-xl border-slate-300 text-sm shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                                >
                                    @foreach([100, 200, 300, 400, 500, 600] as $lvl)
                                        <option value="{{ $lvl }}">
                                            Level {{ $lvl }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div>
                                <label for="target_score" class="block text-sm font-semibold text-slate-700">
                                    <span x-text="effectiveGradingSystem() === 'cwa' ? 'Target Graduation CWA (0–100%)' : 'Target Graduation CGPA (0–' + effectiveScaleMax().toFixed(2) + ')'"></span>
                                </label>
                                <input
                                    id="target_score"
                                    name="target_score"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    :max="effectiveScaleMax()"
                                    x-model="targetScore"
                                    class="mt-1.5 block w-full rounded-xl border-slate-300 text-sm font-semibold text-[#1B365D] shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                                >
                            </div>
                        </div>

                        <!-- Past Academic Results (Shown for Level 200+ Students) -->
                        <div x-show="currentLevel >= 200" x-cloak x-transition class="rounded-xl border border-teal-200/80 bg-teal-50/40 p-4 space-y-4">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-sm font-bold text-[#1B365D]">Past Results (Optional)</span>
                                <span class="rounded-full bg-white px-2.5 py-0.5 text-[11px] font-semibold text-[#0D9488] border border-teal-200">Quick Summary</span>
                            </div>

                            <div class="grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="prior_cumulative_score" class="block text-xs font-semibold text-slate-700">
                                        <span x-text="effectiveGradingSystem() === 'cwa' ? 'Current CWA before this semester' : 'Current CGPA before this semester'"></span>
                                    </label>
                                    <input
                                        id="prior_cumulative_score"
                                        name="prior_cumulative_score"
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        :max="effectiveScaleMax()"
                                        value="{{ old('prior_cumulative_score', $user->prior_cumulative_score) }}"
                                        :placeholder="effectiveGradingSystem() === 'cwa' ? 'e.g. 68.50' : 'e.g. 3.45'"
                                        class="mt-1 block w-full rounded-xl border-slate-300 bg-white text-sm font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                </div>
                                <div>
                                    <label for="prior_credits" class="block text-xs font-semibold text-slate-700">Completed Credits so far</label>
                                    <input
                                        id="prior_credits"
                                        name="prior_credits"
                                        type="number"
                                        min="0"
                                        max="400"
                                        value="{{ old('prior_credits', $user->prior_credits) }}"
                                        placeholder="e.g. 60"
                                        class="mt-1 block w-full rounded-xl border-slate-300 bg-white text-sm font-semibold text-[#1B365D] focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                </div>
                            </div>

                            <!-- Optional Per-Level Breakdown for UG (1:1:2:2) & KNUST (10:20:30:40) -->
                            <div x-show="universityPreset === 'ug' || universityPreset === 'knust' || currentLevel >= 300" x-cloak class="border-t border-teal-200/60 pt-3 space-y-2.5">
                                <span class="block text-[11px] font-semibold uppercase tracking-wider text-slate-500">Optional Level Breakdown</span>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label for="level_100_gpa" class="block text-[11px] font-semibold text-slate-600" x-text="effectiveGradingSystem() === 'cwa' ? 'L100 CWA' : 'L100 GPA'"></label>
                                            <input id="level_100_gpa" name="level_100_gpa" type="number" step="0.01" min="0" :max="effectiveScaleMax()" value="{{ old('level_100_gpa', $user->level_100_gpa) }}" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
                                        </div>
                                        <div>
                                            <label for="level_100_credits" class="block text-[11px] font-semibold text-slate-600">L100 Cr</label>
                                            <input id="level_100_credits" name="level_100_credits" type="number" min="0" max="100" value="{{ old('level_100_credits', $user->level_100_credits) }}" placeholder="30" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
                                        </div>
                                    </div>
                                    <div x-show="currentLevel >= 300" class="grid grid-cols-2 gap-2">
                                        <div>
                                            <label for="level_200_gpa" class="block text-[11px] font-semibold text-slate-600" x-text="effectiveGradingSystem() === 'cwa' ? 'L200 CWA' : 'L200 GPA'"></label>
                                            <input id="level_200_gpa" name="level_200_gpa" type="number" step="0.01" min="0" :max="effectiveScaleMax()" value="{{ old('level_200_gpa', $user->level_200_gpa) }}" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
                                        </div>
                                        <div>
                                            <label for="level_200_credits" class="block text-[11px] font-semibold text-slate-600">L200 Cr</label>
                                            <input id="level_200_credits" name="level_200_credits" type="number" min="0" max="100" value="{{ old('level_200_credits', $user->level_200_credits) }}" placeholder="30" class="mt-1 block w-full rounded-lg border-slate-300 bg-white text-xs">
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Optional Starter Semester -->
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="checkbox" name="create_initial_term" value="1" x-model="createInitialTerm" class="mt-0.5 rounded text-[#0D9488] focus:ring-[#0D9488]">
                                <div>
                                    <span class="block text-sm font-semibold text-[#1B365D]">Create my first active semester automatically</span>
                                    <span class="block text-xs text-slate-500">Start logging courses immediately for your current level.</span>
                                </div>
                            </label>

                            <div x-show="createInitialTerm" x-cloak class="mt-4 grid gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="academic_year" class="block text-xs font-semibold text-slate-600">Academic Year</label>
                                    <input
                                        id="academic_year"
                                        name="academic_year"
                                        type="text"
                                        value="{{ old('academic_year', date('Y') . '/' . (date('Y') + 1)) }}"
                                        placeholder="2026/2027"
                                        class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                </div>
                                <div>
                                    <label for="semester" class="block text-xs font-semibold text-slate-600">Semester</label>
                                    <select id="semester" name="semester" class="mt-1 block w-full rounded-lg border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                                        <option value="1">Semester 1</option>
                                        <option value="2">Semester 2</option>
                                        <option value="3">Sandwich / Summer</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <div class="flex items-center justify-end pt-2">
                            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-[#1B365D] px-6 py-3 text-sm font-semibold text-white shadow-sm hover:bg-[#152B4A] transition">
                                Complete Setup &amp; Launch Dashboard
                                <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 7l5 5m0 0l-5 5m5-5H6" />
                                </svg>
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </body>
</html>
