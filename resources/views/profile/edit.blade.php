<x-app-layout>
    <x-slot name="title">Settings</x-slot>

    <x-slot name="header">
        <h1 class="text-base font-bold text-[#1B365D]">Settings</h1>
    </x-slot>

    <div class="mx-auto max-w-4xl space-y-6">
        @if(session('status') === 'profile-updated')
            <div class="rounded-xl border border-teal-200 bg-teal-50 px-4 py-3 text-sm font-medium text-teal-800">
                Profile &amp; grading settings saved.
            </div>
        @elseif(session('status') === 'avatar-removed')
            <div class="rounded-xl border border-slate-200 bg-white px-4 py-3 text-sm font-medium text-slate-700">
                Profile photo removed.
            </div>
        @endif

        <!-- Profile Picture & University Preset Form -->
        <div
            x-data="{
                presets: @js($universityPresets),
                previewUrl: @js($user->avatar_url),
                hasPendingPhoto: false,
                selectedFileName: '',
                photoSizeError: '',
                universityPreset: @js(old('university_preset', $user->university_preset ?? 'ucc')),
                gradingSystem: @js(old('grading_system', $user->grading_system ?? 'cgpa')),
                institution: @js(old('institution', $user->institution ?? '')),
                targetScore: @js(old('target_score', $user->target_score !== null ? number_format((float) $user->target_score, 2, '.', '') : '')),
                removeAvatarFlag: false,
                showScaleDetails: false,
                currentPreset() {
                    return this.presets[this.universityPreset] || this.presets.ucc;
                },
                effectiveGradingSystem() {
                    if (this.universityPreset === 'custom') return this.gradingSystem;
                    return this.currentPreset().grading_system;
                },
                effectiveScaleMax() {
                    if (this.universityPreset === 'custom') {
                        return this.gradingSystem === 'cwa' ? 100 : 4;
                    }
                    return this.currentPreset().scale_max;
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
                    if (file.size > 5 * 1024 * 1024) {
                        this.photoSizeError = 'Image exceeds 5MB limit. Please choose a smaller JPG, PNG, or WEBP file.';
                        this.hasPendingPhoto = false;
                        this.selectedFileName = '';
                        event.target.value = '';
                        return;
                    }
                    this.photoSizeError = '';
                    this.removeAvatarFlag = false;
                    this.hasPendingPhoto = true;
                    this.selectedFileName = file.name;
                    const reader = new FileReader();
                    reader.onload = (e) => { this.previewUrl = e.target.result; };
                    reader.readAsDataURL(file);
                },
                markRemoveAvatar() {
                    this.previewUrl = null;
                    this.removeAvatarFlag = true;
                    this.hasPendingPhoto = false;
                    this.selectedFileName = '';
                    this.photoSizeError = '';
                    if (this.$refs.avatarInput) this.$refs.avatarInput.value = '';
                }
            }"
            class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm sm:p-8"
        >
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-100 pb-4">
                <h2 class="text-base font-bold text-[#1B365D]">Student Profile &amp; University Scale</h2>
                @if($user->avatar_path)
                    <form method="POST" action="{{ route('profile.avatar.destroy') }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="inline-flex items-center gap-1.5 rounded-lg border border-rose-200 bg-rose-50 px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-100 transition">
                            Remove Photo
                        </button>
                    </form>
                @endif
            </div>

            <form method="POST" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="mt-6 space-y-6">
                @csrf
                @method('PATCH')
                <input type="hidden" name="remove_avatar" :value="removeAvatarFlag ? 1 : 0">
                <input type="hidden" name="grading_system" :value="effectiveGradingSystem()">

                <!-- Avatar Upload Block -->
                <div class="flex flex-col sm:flex-row sm:items-center gap-5 rounded-xl border border-slate-200 bg-slate-50/70 p-4">
                    <div class="relative h-20 w-20 shrink-0 rounded-full overflow-hidden ring-4 ring-white shadow-md">
                        <template x-if="previewUrl">
                            <img :src="previewUrl" alt="{{ $user->name }}" x-on:error="previewUrl = null" class="h-full w-full object-cover">
                        </template>
                        <template x-if="!previewUrl">
                            <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#0D9488] to-[#1B365D] text-xl font-bold text-white">
                                {{ $user->initials }}
                            </div>
                        </template>
                    </div>

                    <div class="flex-1">
                        <label for="profile_avatar" class="block text-sm font-semibold text-[#1B365D]">Profile Photo <span class="text-xs font-normal text-slate-400">(JPG, PNG, WEBP • max 5MB)</span></label>
                        <div class="mt-2.5 flex flex-wrap items-center gap-2.5">
                            <label class="cursor-pointer inline-flex items-center gap-1.5 rounded-lg bg-[#1B365D] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#152B4A] transition">
                                Upload Photo
                                <input id="profile_avatar" x-ref="avatarInput" type="file" name="avatar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" @change="handleFileChange($event)" class="sr-only">
                            </label>
                            <button
                                type="submit"
                                x-show="hasPendingPhoto"
                                x-cloak
                                class="inline-flex items-center gap-1.5 rounded-lg bg-[#0D9488] px-3.5 py-2 text-xs font-semibold text-white hover:bg-teal-700 transition"
                            >
                                Save Photo
                            </button>
                            <button type="button" x-show="previewUrl" x-cloak @click="markRemoveAvatar()" class="rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition">
                                Reset Initials
                            </button>
                        </div>
                        <p x-show="hasPendingPhoto" x-cloak class="mt-2 text-xs font-semibold text-[#0D9488]" x-text="'Selected: ' + selectedFileName + ' — click Save Photo to apply.'"></p>
                        <p x-show="photoSizeError" x-cloak class="mt-2 text-xs font-semibold text-rose-600" x-text="photoSizeError"></p>
                        <x-input-error class="mt-2" :messages="$errors->get('avatar')" />
                    </div>
                </div>

                <!-- Account Identity -->
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="name" :value="__('Full Name')" />
                        <x-text-input id="name" name="name" type="text" class="mt-1 block w-full rounded-xl" :value="old('name', $user->name)" required autofocus autocomplete="name" />
                        <x-input-error class="mt-2" :messages="$errors->get('name')" />
                    </div>

                    <div>
                        <x-input-label for="email" :value="__('Email Address')" />
                        <x-text-input id="email" name="email" type="email" class="mt-1 block w-full rounded-xl" :value="old('email', $user->email)" required autocomplete="username" />
                        <x-input-error class="mt-2" :messages="$errors->get('email')" />
                    </div>
                </div>

                <!-- Select Your University Preset -->
                <div class="space-y-3">
                    <div>
                        <label for="profile_university_preset" class="block text-sm font-semibold text-slate-700">Select Your University</label>
                        <select
                            id="profile_university_preset"
                            name="university_preset"
                            x-model="universityPreset"
                            @change="onUniversityChanged()"
                            class="mt-1 block w-full rounded-xl border-slate-300 text-sm font-semibold text-[#1B365D] shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                        >
                            @foreach($universityPresets as $key => $preset)
                                <option value="{{ $key }}">{{ $preset['name'] }} — {{ $preset['scale_label'] }}</option>
                            @endforeach
                        </select>
                        <x-input-error class="mt-2" :messages="$errors->get('university_preset')" />
                    </div>

                    <!-- Compact Collapsible Institutional Scale Details -->
                    <div class="rounded-xl border border-teal-200 bg-teal-50/50 px-4 py-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-lg bg-[#1B365D] px-2.5 py-1 text-xs font-bold text-white" x-text="currentPreset().badge"></span>
                                <span class="rounded-full bg-white px-2.5 py-0.5 text-xs font-bold text-[#0D9488] ring-1 ring-teal-600/20">
                                    First Class: <span x-text="currentPreset().first_class_cutoff"></span>
                                </span>
                            </div>
                            <button
                                type="button"
                                @click="showScaleDetails = !showScaleDetails"
                                class="text-xs font-bold text-[#0D9488] hover:underline"
                                x-text="showScaleDetails ? 'Hide Details' : 'Show Details'"
                            ></button>
                        </div>
                        <div x-show="showScaleDetails" x-cloak x-transition class="mt-2.5 border-t border-teal-200/70 pt-2.5">
                            <p class="text-xs leading-relaxed text-slate-700" x-text="currentPreset().formula_summary"></p>
                            <p class="mt-1 text-[11px] font-semibold text-[#1B365D]">
                                Weighting: <span class="font-medium text-slate-600" x-text="currentPreset().level_weighting_label"></span>
                            </p>
                        </div>
                    </div>

                    <!-- Custom Scale Toggle (only when 'custom' is chosen) -->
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

                <!-- Academic Info -->
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="institution" :value="__('Institution / University Name')" />
                        <input id="institution" name="institution" type="text" x-model="institution" placeholder="e.g., University of Cape Coast" class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                        <x-input-error class="mt-2" :messages="$errors->get('institution')" />
                    </div>

                    <div>
                        <x-input-label for="program_of_study" :value="__('Program of Study')" />
                        <x-text-input id="program_of_study" name="program_of_study" type="text" class="mt-1 block w-full rounded-xl" :value="old('program_of_study', $user->program_of_study)" placeholder="e.g., B.Sc. Computer Science & Mathematics" />
                        <x-input-error class="mt-2" :messages="$errors->get('program_of_study')" />
                    </div>
                </div>

                <!-- Current Level & Target Score -->
                <div class="grid gap-5 sm:grid-cols-2">
                    <div>
                        <x-input-label for="current_level" :value="__('Current Level')" />
                        <select id="current_level" name="current_level" class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                            @foreach([100, 200, 300, 400, 500, 600] as $lvl)
                                <option value="{{ $lvl }}" @selected((int) old('current_level', $user->current_level ?? 100) === $lvl)>
                                    Level {{ $lvl }}
                                </option>
                            @endforeach
                        </select>
                        <x-input-error class="mt-2" :messages="$errors->get('current_level')" />
                    </div>

                    <div>
                        <label for="target_score" class="block text-sm font-medium text-slate-700" x-text="effectiveGradingSystem() === 'cwa' ? 'Target Graduation CWA (0–100%)' : 'Target Graduation CGPA (0–' + effectiveScaleMax().toFixed(2) + ')'"></label>
                        <input
                            id="target_score"
                            name="target_score"
                            type="number"
                            step="0.01"
                            min="0"
                            :max="effectiveScaleMax()"
                            x-model="targetScore"
                            class="mt-1 block w-full rounded-xl border-slate-300 text-sm font-semibold text-[#1B365D] shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                        >
                        <x-input-error class="mt-2" :messages="$errors->get('target_score')" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
                    <button type="submit" class="inline-flex items-center rounded-xl bg-[#0D9488] px-5 py-2.5 text-sm font-semibold text-white shadow-xs hover:bg-teal-700 transition">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>

        <!-- Privacy & Campus Visibility Card -->
        <div
            x-data="{
                bio: @js(old('bio', $user->bio ?? '')),
                showLevelPublicly: @js((bool) old('show_level_publicly', $user->show_level_publicly ?? true)),
                shareProgressWithPeers: @js((bool) old('share_progress_with_peers', $user->share_progress_with_peers ?? false)),
            }"
            class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm sm:p-8"
        >
            <div class="flex flex-col gap-3 border-b border-slate-100 pb-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 class="text-base font-bold text-[#1B365D]">Privacy &amp; Campus Visibility</h2>
                    <span class="rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 ring-1 ring-emerald-600/20">🔒 Grades Always Private</span>
                </div>
                <a
                    href="{{ route('students.show', $user) }}"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border border-teal-200 bg-teal-50 px-3.5 py-2 text-xs font-bold text-[#0D9488] hover:bg-teal-100 transition"
                >
                    Public Profile →
                </a>
            </div>

            <form method="POST" action="{{ route('profile.update') }}" class="mt-5 space-y-5">
                @csrf
                @method('PATCH')
                <input type="hidden" name="name" value="{{ $user->name }}">
                <input type="hidden" name="email" value="{{ $user->email }}">
                <input type="hidden" name="privacy_settings_submitted" value="1">

                <!-- Student Bio -->
                <div>
                    <div class="flex items-center justify-between">
                        <label for="profile_bio" class="block text-sm font-semibold text-slate-700">Student Bio</label>
                        <span class="text-[11px] font-semibold" :class="bio.length > 180 ? 'text-amber-600' : 'text-slate-400'" x-text="bio.length + ' / 200'"></span>
                    </div>
                    <textarea
                        id="profile_bio"
                        name="bio"
                        rows="2"
                        maxlength="200"
                        x-model="bio"
                        placeholder="e.g., Level 300 CS &amp; Math • Backend &amp; ML Enthusiast"
                        class="mt-1 block w-full rounded-xl border-slate-300 text-sm shadow-2xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                    ></textarea>
                    <x-input-error class="mt-2" :messages="$errors->get('bio')" />
                </div>

                <!-- Privacy Toggle Switches -->
                <div class="space-y-3">
                    <label class="flex cursor-pointer items-center justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4 hover:border-teal-300 transition">
                        <div>
                            <span class="block text-sm font-semibold text-[#1B365D]">Show Academic Level Publicly</span>
                            <span class="mt-0.5 block text-xs text-slate-500">Show Level {{ $user->current_level ?? 100 }} on your public profile.</span>
                        </div>
                        <div class="relative inline-flex shrink-0 items-center">
                            <input
                                type="checkbox"
                                name="show_level_publicly"
                                value="1"
                                x-model="showLevelPublicly"
                                class="peer sr-only"
                            >
                            <div class="h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-[#0D9488] after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow-xs after:transition-all peer-checked:after:translate-x-5"></div>
                        </div>
                    </label>

                    <label class="flex cursor-pointer items-center justify-between gap-4 rounded-xl border border-slate-200 bg-slate-50/70 p-4 hover:border-teal-300 transition">
                        <div>
                            <span class="block text-sm font-semibold text-[#1B365D]">Share Study Progress with Peers</span>
                            <span class="mt-0.5 block text-xs text-slate-500">Display study mastery &amp; hours (never grades).</span>
                        </div>
                        <div class="relative inline-flex shrink-0 items-center">
                            <input
                                type="checkbox"
                                name="share_progress_with_peers"
                                value="1"
                                x-model="shareProgressWithPeers"
                                class="peer sr-only"
                            >
                            <div class="h-6 w-11 rounded-full bg-slate-300 transition peer-checked:bg-[#0D9488] after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:shadow-xs after:transition-all peer-checked:after:translate-x-5"></div>
                        </div>
                    </label>
                </div>

                <div class="flex items-center justify-end border-t border-slate-100 pt-4">
                    <button type="submit" class="inline-flex items-center rounded-xl bg-[#1B365D] px-5 py-2.5 text-sm font-semibold text-white shadow-xs hover:bg-[#152B4A] transition">
                        Save Privacy
                    </button>
                </div>
            </form>
        </div>

        <!-- Security & Account Management -->
        <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs sm:p-8 space-y-5">
            <div class="border-b border-slate-100 pb-3.5">
                <h2 class="text-base font-bold text-[#1B365D]">Security &amp; Account</h2>
            </div>

            <!-- Google Account Link Status -->
            <div class="flex flex-col gap-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 sm:flex-row sm:items-center sm:justify-between">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-white ring-1 ring-slate-200 shadow-2xs">
                        <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                            <path fill="#4285F4" d="M23.745 12.27c0-.79-.07-1.54-.19-2.27h-11.3v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/>
                            <path fill="#34A853" d="M12.255 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96h-3.98v3.09C3.515 21.3 7.565 24 12.255 24z"/>
                            <path fill="#FBBC05" d="M5.525 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62h-3.98a11.86 11.86 0 000 10.76l3.98-3.09z"/>
                            <path fill="#EA4335" d="M12.255 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C18.205 1.19 15.495 0 12.255 0c-4.69 0-8.74 2.7-10.71 6.62l3.98 3.09c.95-2.85 3.6-4.96 6.73-4.96z"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-sm font-bold text-[#1B365D]">Google Sign-In</p>
                        <p class="text-xs text-slate-500">{{ $user->email }}</p>
                    </div>
                </div>
                @if($user->google_id)
                    <span class="inline-flex self-start sm:self-center items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-xs font-bold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                        <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
                        Connected with Google
                    </span>
                @else
                    <span class="inline-flex self-start sm:self-center items-center gap-1.5 rounded-full bg-slate-200/80 px-3 py-1 text-xs font-semibold text-slate-600">
                        Not Linked
                    </span>
                @endif
            </div>

            <!-- Password Update (for email-registered accounts) -->
            <div class="max-w-xl pt-1">
                @if($user->password)
                    @include('profile.partials.update-password-form')
                @else
                    <div class="rounded-xl border border-sky-200 bg-sky-50/70 px-4 py-3 text-xs text-sky-900">
                        <span class="font-bold text-[#1B365D]">Google-Managed Authentication</span> — Sign-in security is handled by Google.
                    </div>
                @endif
            </div>
        </div>

        <!-- Delete Account -->
        <div class="rounded-2xl border border-rose-200/70 bg-white p-6 shadow-xs sm:p-8">
            <div class="max-w-xl">
                @include('profile.partials.delete-user-form')
            </div>
        </div>
    </div>
</x-app-layout>
