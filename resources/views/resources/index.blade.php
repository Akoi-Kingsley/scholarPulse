<x-app-layout>
    <x-slot name="title">Resources</x-slot>

    <x-slot name="header">
        <h1 class="text-base font-bold text-[#1B365D]">Resources</h1>
    </x-slot>

    @php
        $initialCourseData = $courseSections->mapWithKeys(fn ($section) => [
            $section['course']->id => [
                'id' => $section['course']->id,
                'code' => $section['normalized_code'],
                'title' => $section['course']->title,
                'fetchUrl' => $section['fetch_url'],
                'outlineStoreUrl' => $section['outline_store_url'],
                'syncPlanUrl' => $section['sync_plan_url'],
                'customLinkUrl' => route('resources.custom-link.store', $section['course']),
                'hasOutline' => $section['has_outline'],
                'outlineUrl' => $section['outline_url'],
                'extractedTopics' => $section['extracted_topics'],
                'recommendedBooks' => $section['recommended_books'],
                'activeTopic' => '',
                'syncingPlan' => false,
                'syncMessage' => '',
                'syncedPlanUrl' => '',
                'loading' => $section['needs_fetch'],
                'error' => false,
                'textbooks' => $section['textbooks_payload'],
                'videos' => $section['videos_payload'],
            ],
        ])->all();
    @endphp

    <div
        x-data="{
            selectedCourse: @js($selectedCourse),
            format: @js($initialTab === 'video' ? 'video' : 'textbook'),
            coursesNeedingFetch: @js($coursesNeedingFetch),
            courseData: @js($initialCourseData),
            coverFailed: {},
            thumbFailed: {},
            inFlight: {},
            csrfToken: @js(csrf_token()),
            addCourseModalOpen: false,
            addLinkModalOpen: false,
            addLinkCourseId: null,
            addLinkCourseCode: '',
            addLinkForm: { title: '', url: '', type: 'pdf' },
            addLinkSaving: false,
            addLinkError: '',
            outlineModalOpen: false,
            outlineTab: 'file',
            outlineCourseId: null,
            outlineCourseCode: '',
            outlineCourseTitle: '',
            outlineText: '',
            outlineSyncPlan: true,
            outlineFileName: '',
            outlineSaving: false,
            outlineError: '',
            outlineNotice: '',
            videoModalOpen: false,
            activeVideoTitle: '',
            activeVideoId: '',
            openOutlineModal(courseId, code, title) {
                this.outlineCourseId = courseId;
                this.outlineCourseCode = code;
                this.outlineCourseTitle = title;
                this.outlineTab = 'file';
                this.outlineText = '';
                this.outlineSyncPlan = true;
                this.outlineFileName = '';
                this.outlineError = '';
                this.outlineModalOpen = true;
                this.$nextTick(() => {
                    if (this.$refs.outlineFileInput) {
                        this.$refs.outlineFileInput.value = '';
                    }
                });
            },
            async submitOutline() {
                const entry = this.courseData[this.outlineCourseId];
                if (!entry || this.outlineSaving) return;
                this.outlineSaving = true;
                this.outlineError = '';
                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.content || this.csrfToken;
                    const formData = new FormData();
                    const fileEl = this.$refs.outlineFileInput;
                    if (this.outlineTab === 'file' && fileEl && fileEl.files && fileEl.files.length > 0) {
                        formData.append('outline_file', fileEl.files[0]);
                    }
                    if (this.outlineText.trim() !== '') {
                        formData.append('outline_text', this.outlineText.trim());
                    }
                    formData.append('sync_study_plan', this.outlineSyncPlan ? '1' : '0');

                    const res = await fetch(entry.outlineStoreUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                        body: formData,
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        const firstError = data?.errors ? Object.values(data.errors)[0]?.[0] : null;
                        this.outlineError = firstError || data.message || 'Could not process the course outline.';
                        return;
                    }
                    entry.hasOutline = Boolean(data.has_outline);
                    entry.outlineUrl = data.outline_url || entry.outlineUrl;
                    entry.extractedTopics = Array.isArray(data.extracted_topics) ? data.extracted_topics : [];
                    entry.recommendedBooks = Array.isArray(data.recommended_books) ? data.recommended_books : [];
                    entry.activeTopic = '';
                    entry.textbooks = Array.isArray(data.textbooks) ? data.textbooks : [];
                    entry.videos = Array.isArray(data.videos) ? data.videos : [];
                    if (data.synced_plan_url) {
                        entry.syncedPlanUrl = data.synced_plan_url;
                        entry.syncMessage = 'Topics synced to Study Plan';
                    }
                    this.outlineNotice = data.message || 'Course outline saved & resources updated.';
                    this.outlineModalOpen = false;
                } catch (e) {
                    this.outlineError = 'Network error while saving course outline.';
                } finally {
                    this.outlineSaving = false;
                }
            },
            async syncToStudyPlan(courseId) {
                const entry = this.courseData[courseId];
                if (!entry || entry.syncingPlan) return;
                entry.syncingPlan = true;
                entry.syncMessage = '';
                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.content || this.csrfToken;
                    const res = await fetch(entry.syncPlanUrl, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                        body: JSON.stringify({}),
                    });
                    const data = await res.json();
                    if (res.ok && data.synced) {
                        entry.syncedPlanUrl = data.plan_url || '';
                        entry.syncMessage = `Synced ${data.milestones_count} topics`;
                    } else {
                        entry.syncMessage = data.message || 'Could not sync topics.';
                    }
                } catch (e) {
                    entry.syncMessage = 'Could not sync right now.';
                } finally {
                    entry.syncingPlan = false;
                }
            },
            openAddLinkModal(courseId, code) {
                this.addLinkCourseId = courseId;
                this.addLinkCourseCode = code;
                this.addLinkForm = { title: '', url: '', type: 'pdf' };
                this.addLinkError = '';
                this.addLinkModalOpen = true;
            },
            async submitCustomLink() {
                const entry = this.courseData[this.addLinkCourseId];
                if (!entry || this.addLinkSaving) return;
                this.addLinkSaving = true;
                this.addLinkError = '';
                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.content || this.csrfToken;
                    const res = await fetch(entry.customLinkUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                        body: JSON.stringify(this.addLinkForm),
                    });
                    const data = await res.json();
                    if (!res.ok) {
                        this.addLinkError = data.message || 'Please enter a valid title and URL.';
                        return;
                    }
                    if (data.type === 'video') {
                        entry.videos = [data.resource, ...entry.videos.filter((v) => v.id !== data.resource.id)];
                        this.format = 'video';
                    } else {
                        entry.textbooks = [data.resource, ...entry.textbooks.filter((t) => t.id !== data.resource.id)];
                        this.format = 'textbook';
                    }
                    this.addLinkModalOpen = false;
                } catch (e) {
                    this.addLinkError = 'Could not save link right now.';
                } finally {
                    this.addLinkSaving = false;
                }
            },
            whatsappShareUrl(courseId) {
                const entry = this.courseData[courseId];
                if (!entry) return 'https://wa.me/';
                const lines = [`*${entry.code} — ${entry.title || 'Course Resources'}* (via ScholarPulse)`];
                if (entry.textbooks.length > 0) {
                    lines.push('', 'PDF Textbooks:');
                    entry.textbooks.slice(0, 3).forEach((b) => lines.push(`• ${b.title}: ${b.url}`));
                }
                if (entry.videos.length > 0) {
                    lines.push('', 'Lecture Videos:');
                    entry.videos.slice(0, 4).forEach((v) => lines.push(`• ${v.title}: ${v.url}`));
                }
                return 'https://wa.me/?text=' + encodeURIComponent(lines.join('\n'));
            },
            autoFetchMissing() {
                this.coursesNeedingFetch.forEach((courseId) => {
                    this.fetchCourse(courseId, false);
                });
            },
            selectTopic(courseId, topic) {
                const entry = this.courseData[courseId];
                if (!entry) return;
                entry.activeTopic = topic;
                this.fetchCourse(courseId, false, topic);
            },
            async fetchCourse(courseId, force = false, topic = null) {
                const entry = this.courseData[courseId];
                if (!entry || this.inFlight[courseId]) {
                    return;
                }
                const targetTopic = topic !== null ? topic : (entry.activeTopic || '');
                this.inFlight[courseId] = true;
                entry.loading = true;
                entry.error = false;
                try {
                    const token = document.querySelector('meta[name=csrf-token]')?.content || this.csrfToken;
                    const payload = { force, format: 'both' };
                    if (targetTopic !== '') {
                        payload.topic = targetTopic;
                    }
                    const res = await fetch(entry.fetchUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': token,
                        },
                        body: JSON.stringify(payload),
                    });
                    if (!res.ok) {
                        throw new Error('Fetch failed');
                    }
                    const data = await res.json();
                    entry.textbooks = Array.isArray(data.textbooks) ? data.textbooks : [];
                    entry.videos = Array.isArray(data.videos) ? data.videos : [];
                } catch (e) {
                    entry.error = true;
                } finally {
                    entry.loading = false;
                    this.inFlight[courseId] = false;
                }
            },
            openVideo(id, title) {
                this.activeVideoId = id;
                this.activeVideoTitle = title;
                this.videoModalOpen = true;
            },
            closeVideo() {
                this.videoModalOpen = false;
                this.activeVideoId = '';
            }
        }"
        x-init="autoFetchMissing()"
        @keydown.escape.window="closeVideo(); addCourseModalOpen = false; addLinkModalOpen = false; outlineModalOpen = false"
        class="mx-auto max-w-6xl space-y-6"
    >
        <div
            x-show="outlineNotice"
            x-cloak
            class="flex items-center justify-between gap-3 rounded-xl border border-teal-200 bg-teal-50/80 px-4 py-2.5 text-xs font-semibold text-[#0D9488]"
        >
            <span x-text="outlineNotice"></span>
            <button type="button" @click="outlineNotice = ''" class="text-teal-700 hover:text-teal-900">&times;</button>
        </div>
        @if($courseSections->isEmpty())
            <div class="rounded-2xl border border-slate-200/80 bg-white p-12 text-center">
                <h2 class="text-base font-bold text-[#1B365D]">
                    You haven't added any courses for your current semester yet
                </h2>
                <button
                    type="button"
                    @click="addCourseModalOpen = true"
                    class="mt-4 rounded-xl bg-[#0D9488] px-5 py-2.5 text-xs font-semibold text-white hover:bg-teal-700 transition"
                >
                    + Add
                </button>
            </div>
        @else
            <!-- 1. Course Selector Pills & 2. Clean Format Switch -->
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        @click="selectedCourse = 'all'"
                        :class="selectedCourse === 'all' ? 'bg-[#1B365D] text-white' : 'bg-white text-slate-600 border border-slate-200/80 hover:border-slate-300'"
                        class="rounded-xl px-3.5 py-1.5 text-xs font-semibold transition"
                    >
                        All
                    </button>
                    @foreach($courseSections as $section)
                        <button
                            type="button"
                            @click="selectedCourse = @js($section['normalized_code'])"
                            :class="selectedCourse === @js($section['normalized_code']) ? 'bg-[#1B365D] text-white' : 'bg-white text-slate-600 border border-slate-200/80 hover:border-slate-300'"
                            class="rounded-xl px-3.5 py-1.5 text-xs font-semibold transition"
                        >
                            {{ $section['normalized_code'] }}
                        </button>
                    @endforeach
                </div>

                <div class="flex items-center gap-2">
                    <div class="inline-flex rounded-xl border border-slate-200/80 bg-white p-1">
                        <button
                            type="button"
                            @click="format = 'textbook'"
                            :class="format === 'textbook' ? 'bg-[#0D9488] text-white' : 'text-slate-600'"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1 text-xs font-semibold transition"
                        >
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6.042A8.967 8.967 0 0 0 6 3.75c-1.052 0-2.062.18-3 .512v14.25A8.987 8.987 0 0 1 6 18c2.305 0 4.408.867 6 2.292m0-14.25a8.966 8.966 0 0 1 6-2.292c1.052 0 2.062.18 3 .512v14.25A8.987 8.987 0 0 0 18 18a8.967 8.967 0 0 0-6 2.292m0-14.25v14.25" />
                            </svg>
                            PDF Textbooks
                        </button>
                        <button
                            type="button"
                            @click="format = 'video'"
                            :class="format === 'video' ? 'bg-[#0D9488] text-white' : 'text-slate-600'"
                            class="inline-flex items-center gap-1.5 rounded-lg px-3 py-1 text-xs font-semibold transition"
                        >
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.91 11.672a.375.375 0 0 1 0 .656l-5.603 3.113a.375.375 0 0 1-.557-.328V8.887c0-.286.307-.466.557-.327l5.603 3.112Z" />
                            </svg>
                            YouTube Videos
                        </button>
                    </div>

                    <button
                        type="button"
                        @click="addCourseModalOpen = true"
                        class="rounded-xl bg-[#1B365D] px-3.5 py-2 text-xs font-semibold text-white hover:bg-[#152B4A] transition"
                    >
                        + Add
                    </button>
                </div>
            </div>

            <!-- 3. Minimal Course Resource Cards -->
            <div class="space-y-6">
                @foreach($courseSections as $section)
                    @php
                        $course = $section['course'];
                        $courseId = $course->id;
                        $code = $section['normalized_code'];
                    @endphp
                    <section
                        x-show="selectedCourse === 'all' || selectedCourse === @js($code)"
                        class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-sm space-y-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                            <div class="flex flex-wrap items-center gap-2 min-w-0">
                                <span class="rounded-md bg-[#1B365D] px-2 py-0.5 text-[11px] font-bold text-white">{{ $code }}</span>
                                <h2 class="truncate text-sm font-bold text-[#1B365D]">{{ $course->title }}</h2>
                                <a
                                    x-show="courseData[{{ $courseId }}]?.outlineUrl"
                                    x-cloak
                                    :href="courseData[{{ $courseId }}]?.outlineUrl"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 rounded-full border border-teal-200 bg-teal-50 px-2 py-0.5 text-[11px] font-semibold text-[#0D9488] hover:bg-teal-100 transition"
                                >
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m2.25 0H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                    </svg>
                                    View Outline
                                </a>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="openOutlineModal({{ $courseId }}, @js($code), @js($course->title))"
                                    class="inline-flex items-center gap-1 rounded-lg border border-[#1B365D]/20 bg-[#1B365D]/5 px-2.5 py-1 text-xs font-semibold text-[#1B365D] hover:bg-[#1B365D] hover:text-white transition"
                                >
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5" />
                                    </svg>
                                    <span x-text="courseData[{{ $courseId }}]?.hasOutline ? 'Update Outline' : 'Upload Course Outline'">Upload Course Outline</span>
                                </button>
                                <button
                                    type="button"
                                    x-show="courseData[{{ $courseId }}]?.extractedTopics?.length > 0"
                                    x-cloak
                                    @click="syncToStudyPlan({{ $courseId }})"
                                    :disabled="courseData[{{ $courseId }}]?.syncingPlan"
                                    class="inline-flex items-center gap-1 rounded-lg border border-teal-200 bg-teal-50/80 px-2.5 py-1 text-xs font-semibold text-[#0D9488] hover:bg-[#0D9488] hover:text-white disabled:opacity-50 transition"
                                >
                                    <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                    </svg>
                                    <span x-text="courseData[{{ $courseId }}]?.syncingPlan ? 'Syncing...' : 'Sync to Plan'">Sync to Plan</span>
                                </button>
                                <button
                                    type="button"
                                    @click="openAddLinkModal({{ $courseId }}, @js($code))"
                                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-semibold text-[#1B365D] hover:border-[#0D9488] hover:text-[#0D9488] transition"
                                >
                                    + Add Link
                                </button>
                                <a
                                    :href="whatsappShareUrl({{ $courseId }})"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    title="Share via WhatsApp"
                                    aria-label="Share {{ $code }} resources on WhatsApp"
                                    class="inline-flex items-center gap-1 rounded-lg border border-emerald-200 bg-emerald-50/70 px-2.5 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-600 hover:text-white transition"
                                >
                                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z" />
                                    </svg>
                                    Share
                                </a>
                                <button
                                    type="button"
                                    @click="fetchCourse({{ $courseId }}, true)"
                                    :disabled="courseData[{{ $courseId }}]?.loading"
                                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-[#0D9488] hover:underline disabled:opacity-50"
                                >
                                    <svg
                                        class="h-4 w-4 shrink-0"
                                        :class="courseData[{{ $courseId }}]?.loading ? 'animate-spin' : ''"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke-width="1.75"
                                        stroke="currentColor"
                                        aria-hidden="true"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0 3.181 3.183a8.25 8.25 0 0 0 13.803-3.7M4.031 9.865a8.25 8.25 0 0 1 13.803-3.7l3.181 3.182m0-4.991v4.99" />
                                    </svg>
                                    <span x-text="courseData[{{ $courseId }}]?.loading ? 'Fetching...' : 'Refresh'">Refresh</span>
                                </button>
                            </div>
                        </div>

                        <!-- Clickable Syllabus Topic Pills & Recommended Books -->
                        <div
                            x-show="courseData[{{ $courseId }}]?.extractedTopics?.length > 0"
                            x-cloak
                            class="space-y-2 rounded-xl border border-slate-100 bg-slate-50/70 p-3"
                        >
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">
                                    Syllabus Topics — click a topic to fetch targeted PDFs &amp; lectures
                                </span>
                                <template x-if="courseData[{{ $courseId }}]?.syncMessage">
                                    <div class="flex items-center gap-2 text-[11px] font-semibold text-[#0D9488]">
                                        <span x-text="courseData[{{ $courseId }}].syncMessage"></span>
                                        <a
                                            x-show="courseData[{{ $courseId }}]?.syncedPlanUrl"
                                            :href="courseData[{{ $courseId }}]?.syncedPlanUrl"
                                            class="underline hover:text-[#1B365D]"
                                        >Open Plan &rarr;</a>
                                    </div>
                                </template>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="selectTopic({{ $courseId }}, '')"
                                    :class="courseData[{{ $courseId }}]?.activeTopic === '' ? 'bg-[#1B365D] text-white border-[#1B365D]' : 'bg-white text-slate-600 border-slate-200 hover:border-[#0D9488]'"
                                    class="rounded-full border px-2.5 py-1 text-[11px] font-semibold transition"
                                >
                                    All Topics
                                </button>
                                <template x-for="(topic, idx) in courseData[{{ $courseId }}].extractedTopics" :key="idx">
                                    <button
                                        type="button"
                                        @click="selectTopic({{ $courseId }}, topic)"
                                        :class="courseData[{{ $courseId }}]?.activeTopic === topic ? 'bg-[#0D9488] text-white border-[#0D9488]' : 'bg-white text-slate-700 border-slate-200 hover:border-[#0D9488] hover:text-[#0D9488]'"
                                        class="rounded-full border px-2.5 py-1 text-[11px] font-medium transition"
                                    >
                                        <span class="font-bold opacity-75" x-text="'W' + (idx + 1) + ':'"></span>
                                        <span x-text="topic"></span>
                                    </button>
                                </template>
                            </div>
                            <template x-if="courseData[{{ $courseId }}]?.recommendedBooks?.length > 0">
                                <p class="text-[11px] text-slate-500">
                                    <span class="font-semibold text-[#1B365D]">Syllabus Reading:</span>
                                    <span x-text="courseData[{{ $courseId }}].recommendedBooks.join(' · ')"></span>
                                </p>
                            </template>
                        </div>

                        <!-- Initial Background Fetch Skeleton -->
                        <div
                            x-show="courseData[{{ $courseId }}]?.loading && courseData[{{ $courseId }}].textbooks.length === 0 && courseData[{{ $courseId }}].videos.length === 0"
                            class="space-y-3"
                        >
                            <div class="flex items-center gap-2 text-xs font-medium text-slate-500">
                                <svg class="h-4 w-4 shrink-0 animate-spin text-[#0D9488]" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                                </svg>
                                <span>Fetching textbooks &amp; videos...</span>
                            </div>
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <div class="h-24 rounded-xl border border-slate-100 bg-slate-50 animate-pulse"></div>
                                <div class="h-24 rounded-xl border border-slate-100 bg-slate-50 animate-pulse"></div>
                                <div class="hidden h-24 rounded-xl border border-slate-100 bg-slate-50 animate-pulse lg:block"></div>
                            </div>
                        </div>

                        <!-- Minimal PDF Textbook Cards: Cover + Exact Title + Download PDF -->
                        <div
                            x-show="format === 'textbook' && !(courseData[{{ $courseId }}]?.loading && courseData[{{ $courseId }}].textbooks.length === 0 && courseData[{{ $courseId }}].videos.length === 0)"
                            :class="courseData[{{ $courseId }}]?.loading ? 'opacity-60 transition-opacity' : ''"
                        >
                            <template x-if="!courseData[{{ $courseId }}]?.loading && courseData[{{ $courseId }}].textbooks.length === 0">
                                <p class="py-4 text-xs text-slate-400">No PDF textbooks found</p>
                            </template>
                            <div x-show="courseData[{{ $courseId }}].textbooks.length > 0" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                <template x-for="resource in courseData[{{ $courseId }}].textbooks" :key="resource.id">
                                    <div class="flex gap-3.5 rounded-xl border border-slate-200/80 bg-white p-3.5 hover:border-[#0D9488] transition">
                                        <div class="h-[88px] w-16 shrink-0 overflow-hidden rounded-lg shadow-sm">
                                            <template x-if="resource.cover_url && !coverFailed[resource.id]">
                                                <img
                                                    :src="resource.cover_url"
                                                    :alt="resource.title"
                                                    x-on:error="coverFailed[resource.id] = true"
                                                    loading="lazy"
                                                    class="h-full w-full object-cover"
                                                >
                                            </template>
                                            <template x-if="!resource.cover_url || coverFailed[resource.id]">
                                                <div class="flex h-full w-full flex-col justify-between border-l-4 border-[#0D9488] bg-gradient-to-br from-[#1B365D] via-[#1B365D] to-[#0D9488] p-1.5 text-white">
                                                    <span class="truncate text-[8px] font-bold uppercase tracking-wider text-teal-200">{{ $code }}</span>
                                                    <span class="line-clamp-3 text-[9px] font-bold leading-tight text-white" x-text="resource.title"></span>
                                                </div>
                                            </template>
                                        </div>

                                        <div class="flex min-w-0 flex-1 flex-col justify-between gap-2">
                                            <div class="space-y-1">
                                                <template x-if="resource.syllabus_match_label">
                                                    <span
                                                        class="inline-flex max-w-full items-center truncate rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-semibold text-[#0D9488] ring-1 ring-inset ring-teal-200/70"
                                                        x-text="resource.syllabus_match_label"
                                                    ></span>
                                                </template>
                                                <p class="line-clamp-2 text-xs font-bold leading-snug text-[#1B365D]" x-text="resource.title"></p>
                                            </div>
                                            <div>
                                                <a
                                                    :href="resource.url"
                                                    download
                                                    target="_blank"
                                                    rel="noopener noreferrer"
                                                    class="inline-flex items-center gap-1.5 rounded-lg bg-[#1B365D] px-3 py-1.5 text-xs font-semibold text-white hover:bg-[#152B4A] transition"
                                                >
                                                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                                                    </svg>
                                                    Download PDF
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Minimal YouTube Video Cards: Thumbnail + Exact Title + Watch -->
                        <div
                            x-show="format === 'video' && !(courseData[{{ $courseId }}]?.loading && courseData[{{ $courseId }}].textbooks.length === 0 && courseData[{{ $courseId }}].videos.length === 0)"
                            x-cloak
                            :class="courseData[{{ $courseId }}]?.loading ? 'opacity-60 transition-opacity' : ''"
                        >
                            <template x-if="!courseData[{{ $courseId }}]?.loading && courseData[{{ $courseId }}].videos.length === 0">
                                <p class="py-4 text-xs text-slate-400">No lecture videos found</p>
                            </template>
                            <div x-show="courseData[{{ $courseId }}].videos.length > 0" class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <template x-for="video in courseData[{{ $courseId }}].videos" :key="video.id">
                                    <div class="flex items-center gap-3.5 rounded-xl border border-slate-200/80 bg-white p-3.5 hover:border-[#0D9488] transition">
                                        <div class="h-16 w-28 shrink-0 overflow-hidden rounded-lg bg-[#1B365D] shadow-sm">
                                            <template x-if="video.thumbnail_url && !thumbFailed[video.id]">
                                                <img
                                                    :src="video.thumbnail_url"
                                                    :alt="video.title"
                                                    x-on:error="thumbFailed[video.id] = true"
                                                    loading="lazy"
                                                    class="h-full w-full object-cover"
                                                >
                                            </template>
                                            <template x-if="!video.thumbnail_url || thumbFailed[video.id]">
                                                <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#1B365D] to-[#0D9488] text-white">
                                                    <svg class="h-6 w-6 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.91 11.672a.375.375 0 0 1 0 .656l-5.603 3.113a.375.375 0 0 1-.557-.328V8.887c0-.286.307-.466.557-.327l5.603 3.112Z" />
                                                    </svg>
                                                </div>
                                            </template>
                                        </div>

                                        <div class="flex min-w-0 flex-1 flex-col justify-between gap-2">
                                            <div class="space-y-1">
                                                <template x-if="video.syllabus_match_label">
                                                    <span
                                                        class="inline-flex max-w-full items-center truncate rounded-full bg-teal-50 px-2 py-0.5 text-[10px] font-semibold text-[#0D9488] ring-1 ring-inset ring-teal-200/70"
                                                        x-text="video.syllabus_match_label"
                                                    ></span>
                                                </template>
                                                <p class="line-clamp-2 text-xs font-bold leading-snug text-[#1B365D]" x-text="video.title"></p>
                                            </div>
                                            <div>
                                                <template x-if="video.youtube_video_id">
                                                    <button
                                                        type="button"
                                                        @click="openVideo(video.youtube_video_id, video.title)"
                                                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700 transition"
                                                    >
                                                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z" />
                                                        </svg>
                                                        Watch
                                                    </button>
                                                </template>
                                                <template x-if="!video.youtube_video_id">
                                                    <a
                                                        :href="video.url"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="inline-flex items-center gap-1.5 rounded-lg bg-[#0D9488] px-3 py-1.5 text-xs font-semibold text-white hover:bg-teal-700 transition"
                                                    >
                                                        <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.25 5.653c0-.856.917-1.398 1.667-.986l11.54 6.347a1.125 1.125 0 0 1 0 1.972l-11.54 6.347a1.125 1.125 0 0 1-1.667-.986V5.653Z" />
                                                        </svg>
                                                        Watch
                                                    </a>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>
                    </section>
                @endforeach
            </div>
        @endif

        <!-- MODAL: Upload / Paste Course Outline -->
        <div x-show="outlineModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="outlineModalOpen = false" class="w-full max-w-lg rounded-2xl bg-white shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-[#1B365D]">
                            Upload Course Outline — <span class="text-[#0D9488]" x-text="outlineCourseCode"></span>
                        </h3>
                        <p class="truncate text-[11px] text-slate-500" x-text="outlineCourseTitle"></p>
                    </div>
                    <button type="button" @click="outlineModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
                </div>

                <form @submit.prevent="submitOutline()" class="p-6 space-y-4">
                    <div x-show="outlineError" x-cloak class="rounded-xl bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700" x-text="outlineError"></div>

                    <!-- 2-Tab Switch: PDF / DOCX / TXT Upload vs Paste Outline Text -->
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
                        <label class="flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-200 bg-slate-50/60 px-4 py-6 text-center hover:border-[#0D9488] transition">
                            <svg class="h-6 w-6 shrink-0 text-[#0D9488]" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m6.75 12-3-3m0 0-3 3m3-3v6m-1.5-15H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                            </svg>
                            <span class="mt-2 text-xs font-semibold text-[#1B365D]" x-text="outlineFileName || 'Choose PDF, DOCX, or TXT course outline'"></span>
                            <span class="mt-0.5 text-[11px] text-slate-400">Topics &amp; recommended textbooks will be extracted automatically</span>
                            <input
                                type="file"
                                x-ref="outlineFileInput"
                                accept=".pdf,.docx,.txt,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,text/plain"
                                @change="outlineFileName = $event.target.files?.[0]?.name || ''"
                                class="sr-only"
                            >
                        </label>
                    </div>

                    <div x-show="outlineTab === 'paste'" x-cloak class="space-y-1.5">
                        <label class="block text-xs font-semibold text-slate-700">Paste Weekly Syllabus / Course Outline</label>
                        <textarea
                            x-model="outlineText"
                            rows="6"
                            placeholder="Week 1: Asymptotic Analysis & Big-O&#10;Week 2: Linked Lists, Stacks & Queues&#10;Week 3: Binary Search Trees & AVL Trees&#10;&#10;Recommended Reading:&#10;- Introduction to Algorithms by Cormen, Leiserson, Rivest & Stein"
                            class="block w-full rounded-xl border-slate-200 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                        ></textarea>
                    </div>

                    <label class="flex items-center gap-2 rounded-xl border border-slate-100 bg-slate-50 px-3 py-2.5 text-xs text-slate-700">
                        <input
                            type="checkbox"
                            x-model="outlineSyncPlan"
                            class="rounded border-slate-300 text-[#0D9488] focus:ring-[#0D9488]"
                        >
                        <span class="font-medium">Also sync extracted topics into my Study Plan weekly checklist</span>
                    </label>

                    <div class="flex justify-end gap-2 pt-1">
                        <button type="button" @click="outlineModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-500">Cancel</button>
                        <button
                            type="submit"
                            :disabled="outlineSaving"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-50 transition"
                        >
                            <svg x-show="outlineSaving" x-cloak class="h-3.5 w-3.5 shrink-0 animate-spin" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v3a5 5 0 00-5 5H4z"></path>
                            </svg>
                            <span x-text="outlineSaving ? 'Extracting & Matching...' : 'Save Outline & Match Resources'"></span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Pin Custom Link (+ Add Link) -->
        <div x-show="addLinkModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="addLinkModalOpen = false" class="w-full max-w-md rounded-2xl bg-white shadow-2xl overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-sm font-bold text-[#1B365D]">
                        Pin Link — <span class="text-[#0D9488]" x-text="addLinkCourseCode"></span>
                    </h3>
                    <button type="button" @click="addLinkModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
                </div>
                <form @submit.prevent="submitCustomLink()" class="p-6 space-y-4">
                    <div x-show="addLinkError" x-cloak class="rounded-xl bg-rose-50 px-3 py-2 text-xs font-semibold text-rose-700" x-text="addLinkError"></div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Title</label>
                        <input type="text" x-model="addLinkForm.title" required placeholder="e.g. Dr. Mensah Lecture Slides (Drive)" class="mt-1 block w-full rounded-xl border-slate-200 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">URL</label>
                        <input type="url" x-model="addLinkForm.url" required placeholder="https://drive.google.com/..." class="mt-1 block w-full rounded-xl border-slate-200 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Type</label>
                        <select x-model="addLinkForm.type" class="mt-1 block w-full rounded-xl border-slate-200 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                            <option value="pdf">PDF / Handout Link</option>
                            <option value="video">YouTube Video</option>
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="addLinkModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-500">Cancel</button>
                        <button type="submit" :disabled="addLinkSaving" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white hover:bg-teal-700 disabled:opacity-50" x-text="addLinkSaving ? 'Saving...' : 'Save'"></button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Add Course -->
        <div x-show="addCourseModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
            <div @click.away="addCourseModalOpen = false" class="w-full max-w-md rounded-2xl bg-white overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                    <h3 class="text-sm font-bold text-[#1B365D]">Add Course</h3>
                    <button type="button" @click="addCourseModalOpen = false" class="text-slate-400 hover:text-slate-700">&times;</button>
                </div>
                <form method="POST" action="{{ route('resources.courses.store') }}" class="p-6 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Code</label>
                            <input type="text" name="code" required placeholder="CSC 319" class="mt-1 block w-full rounded-xl border-slate-200 text-sm uppercase">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Credits</label>
                            <input type="number" name="credit_hours" min="1" max="12" value="3" required class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Title</label>
                        <input type="text" name="title" required placeholder="Data Structures & Algorithms" class="mt-1 block w-full rounded-xl border-slate-200 text-sm">
                    </div>
                    <input type="hidden" name="format" value="both">
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="addCourseModalOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-500">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-semibold text-white">Save</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Embedded YouTube Player -->
        <div x-show="videoModalOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/75 p-4">
            <div @click.away="closeVideo()" class="w-full max-w-3xl overflow-hidden rounded-2xl bg-slate-950">
                <div class="flex items-center justify-between px-5 py-3 text-white">
                    <h3 class="truncate text-xs font-bold" x-text="activeVideoTitle"></h3>
                    <button type="button" @click="closeVideo()" class="text-lg text-white/70 hover:text-white">&times;</button>
                </div>
                <div class="aspect-video bg-black">
                    <template x-if="activeVideoId">
                        <iframe
                            :src="'https://www.youtube.com/embed/' + activeVideoId + '?autoplay=1'"
                            class="h-full w-full"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                            allowfullscreen
                        ></iframe>
                    </template>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
