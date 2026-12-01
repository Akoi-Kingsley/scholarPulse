<x-app-layout>
    <x-slot name="title">Hub</x-slot>

    <x-slot name="header">
        <h1 class="text-base font-bold text-[#1B365D]">Hub</h1>
    </x-slot>

    <div
        x-data="{
            newDiscussionOpen: false,
            uploadMaterialOpen: false,
            profileModalOpen: false,
            profileLoading: false,
            activeStudent: null,
            csrf: @js(csrf_token()),
            async openStudentProfile(url) {
                this.profileModalOpen = true;
                this.profileLoading = true;
                this.activeStudent = null;
                try {
                    const res = await fetch(url, {
                        headers: { 'Accept': 'application/json' }
                    });
                    if (res.ok) {
                        const data = await res.json();
                        this.activeStudent = data.student;
                    }
                } finally {
                    this.profileLoading = false;
                }
            },
            async upvote(url, callback) {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf }
                });
                if (res.ok) {
                    const data = await res.json();
                    callback(data.upvotes);
                }
            },
            async toggleVerified(url) {
                const res = await fetch(url, {
                    method: 'PATCH',
                    headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': this.csrf }
                });
                if (res.ok) {
                    window.location.reload();
                }
            }
        }"
        class="mx-auto max-w-7xl space-y-6"
    >
        <!-- Top Tab Switcher + Primary Action -->
        <div class="flex flex-col gap-4 rounded-2xl border border-slate-200/80 bg-white p-4 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div class="flex flex-wrap items-center gap-2">
                <a
                    href="{{ route('hub.index', ['tab' => 'discussions']) }}"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-bold transition {{ $activeTab === 'discussions' ? 'bg-[#1B365D] text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    Course Q&amp;A Boards
                    <span class="rounded-full px-2 py-0.5 text-[10px] {{ $activeTab === 'discussions' ? 'bg-white/20 text-white' : 'bg-white text-slate-600' }}">
                        {{ $discussions->count() }}
                    </span>
                </a>

                <a
                    href="{{ route('hub.index', ['tab' => 'vault']) }}"
                    class="inline-flex items-center gap-2 rounded-xl px-4 py-2.5 text-xs font-bold transition {{ $activeTab === 'vault' ? 'bg-[#1B365D] text-white shadow-xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                >
                    Past Questions &amp; Notes Vault
                    <span class="rounded-full px-2 py-0.5 text-[10px] {{ $activeTab === 'vault' ? 'bg-white/20 text-white' : 'bg-white text-slate-600' }}">
                        {{ $materials->count() }}
                    </span>
                </a>
            </div>

            <div class="flex items-center gap-2">
                @if($activeTab === 'discussions')
                    <button
                        type="button"
                        @click="newDiscussionOpen = true"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700 transition"
                    >
                        + Ask
                    </button>
                @else
                    <button
                        type="button"
                        @click="uploadMaterialOpen = true"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-semibold text-white hover:bg-teal-700 transition"
                    >
                        + Upload
                    </button>
                @endif
            </div>
        </div>

        <!-- TAB 1: COURSE Q&A & DISCUSSION BOARDS -->
        @if($activeTab === 'discussions')
            <!-- Filter Bar -->
            <form method="GET" action="{{ route('hub.index') }}" class="flex flex-wrap items-center gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs">
                <input type="hidden" name="tab" value="discussions">

                <div class="inline-flex rounded-xl bg-slate-100 p-1">
                    <a
                        href="{{ route('hub.index', ['tab' => 'discussions', 'scope' => 'enrolled', 'tag' => $filters['tag']]) }}"
                        class="rounded-lg px-3 py-1.5 text-xs font-bold transition {{ $filters['scope'] === 'enrolled' && !$filters['course'] ? 'bg-white text-[#1B365D] shadow-2xs' : 'text-slate-600' }}"
                    >
                        My Courses
                    </a>
                    <a
                        href="{{ route('hub.index', ['tab' => 'discussions', 'scope' => 'all', 'tag' => $filters['tag']]) }}"
                        class="rounded-lg px-3 py-1.5 text-xs font-bold transition {{ $filters['scope'] === 'all' && !$filters['course'] ? 'bg-white text-[#1B365D] shadow-2xs' : 'text-slate-600' }}"
                    >
                        All Courses
                    </a>
                </div>

                <input
                    type="text"
                    name="course"
                    value="{{ $filters['course'] }}"
                    placeholder="Course code (e.g., MAT 301)"
                    class="w-44 rounded-xl border-slate-300 py-1.5 text-xs uppercase focus:border-[#0D9488] focus:ring-[#0D9488]"
                >

                <select name="tag" class="rounded-xl border-slate-300 py-1.5 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                    <option value="all" @selected($filters['tag'] === 'all')>All Tags</option>
                    <option value="question" @selected($filters['tag'] === 'question')>Question</option>
                    <option value="concept_breakdown" @selected($filters['tag'] === 'concept_breakdown')>Concept Breakdown</option>
                    <option value="exam_tip" @selected($filters['tag'] === 'exam_tip')>Exam Tip</option>
                    <option value="study_group" @selected($filters['tag'] === 'study_group')>Study Group</option>
                </select>

                <button type="submit" class="rounded-xl bg-[#1B365D] px-4 py-1.5 text-xs font-bold text-white hover:bg-[#152B4A]">
                    Filter
                </button>
            </form>

            <!-- Discussions Feed -->
            @if($discussions->isEmpty())
                <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                    <p class="text-base font-bold text-[#1B365D]">No discussions yet</p>
                    <button type="button" @click="newDiscussionOpen = true" class="mt-3 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-bold text-white hover:bg-teal-700">
                        Ask Question
                    </button>
                </div>
            @else
                <div class="space-y-4">
                    @foreach($discussions as $discussion)
                        @php
                            $tagColors = [
                                'question' => 'bg-sky-50 text-sky-700 ring-sky-600/20',
                                'concept_breakdown' => 'bg-purple-50 text-purple-700 ring-purple-600/20',
                                'exam_tip' => 'bg-amber-50 text-amber-800 ring-amber-600/20',
                                'study_group' => 'bg-teal-50 text-teal-800 ring-teal-600/20',
                            ];
                        @endphp
                        <article
                            x-data="{ upvotes: {{ $discussion->upvotes }}, showReplies: {{ $discussion->replies->isNotEmpty() ? 'true' : 'false' }} }"
                            class="rounded-2xl border border-slate-200 bg-white p-6 shadow-2xs"
                        >
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                                <div class="flex items-start gap-3 min-w-0">
                                    <button
                                        type="button"
                                        @click="openStudentProfile(@js(route('students.show', $discussion->user)))"
                                        class="shrink-0 rounded-full focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
                                        title="View {{ $discussion->user->name }}'s public profile"
                                    >
                                        <x-user-avatar :user="$discussion->user" size="md" />
                                    </button>
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="rounded-md bg-[#1B365D] px-2 py-0.5 text-[11px] font-bold text-white">
                                                {{ $discussion->normalized_course_code }}
                                            </span>
                                            <span class="rounded-md px-2 py-0.5 text-[11px] font-bold ring-1 ring-inset {{ $tagColors[$discussion->tag] ?? $tagColors['question'] }}">
                                                {{ $discussion->tag_label }}
                                            </span>
                                            @if($discussion->is_resolved)
                                                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 ring-1 ring-inset ring-emerald-600/20">
                                                    ✓ Verified Solution
                                                </span>
                                            @endif
                                        </div>
                                        <h2 class="mt-2 text-base font-extrabold text-[#1B365D]">{{ $discussion->title }}</h2>
                                        <p class="mt-0.5 text-[11px] text-slate-400">
                                            Posted by
                                            <button
                                                type="button"
                                                @click="openStudentProfile(@js(route('students.show', $discussion->user)))"
                                                class="font-bold text-slate-700 hover:text-[#0D9488] hover:underline"
                                            >
                                                {{ $discussion->user->name }}
                                            </button>
                                            • {{ $discussion->created_at->diffForHumans() }}
                                        </p>
                                    </div>
                                </div>

                                <div class="flex items-center gap-2 self-start">
                                    @if($user->is_admin)
                                        <form method="POST" action="{{ route('hub.discussions.destroy', $discussion) }}" onsubmit="return confirm('Remove this discussion post from Student Hub?');">
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                class="inline-flex items-center gap-1 rounded-xl border border-rose-200 bg-rose-50 px-2.5 py-1.5 text-[11px] font-bold text-rose-700 hover:bg-rose-100 transition"
                                            >
                                                Remove Post
                                            </button>
                                        </form>
                                    @endif
                                    <button
                                        type="button"
                                        @click="upvote(@js(route('hub.discussions.upvote', $discussion)), (v) => upvotes = v)"
                                        class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-[#1B365D] hover:border-teal-300 hover:bg-teal-50 hover:text-[#0D9488] transition"
                                    >
                                        ▲ <span x-text="upvotes"></span>
                                    </button>
                                </div>
                            </div>

                            <p class="mt-4 whitespace-pre-line text-sm leading-relaxed text-slate-700">
                                {{ $discussion->body }}
                            </p>

                            <div class="mt-4 flex items-center justify-between border-t border-slate-100 pt-3">
                                <button
                                    type="button"
                                    @click="showReplies = !showReplies"
                                    class="text-xs font-bold text-[#0D9488] hover:underline"
                                >
                                    {{ $discussion->replies_count }} {{ \Illuminate\Support\Str::plural('Reply', $discussion->replies_count) }} • <span x-text="showReplies ? 'Hide' : 'View / Reply'"></span>
                                </button>
                            </div>

                            <!-- Replies & Composer -->
                            <div x-show="showReplies" x-cloak class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                                @foreach($discussion->replies as $reply)
                                    <div
                                        x-data="{ replyVotes: {{ $reply->upvotes }} }"
                                        class="rounded-xl border p-4 {{ $reply->is_verified_solution ? 'border-emerald-300 bg-emerald-50/50' : 'border-slate-200 bg-slate-50/60' }}"
                                    >
                                        <div class="flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex items-center gap-2.5">
                                                <button
                                                    type="button"
                                                    @click="openStudentProfile(@js(route('students.show', $reply->user)))"
                                                    class="shrink-0 rounded-full focus:outline-none focus:ring-2 focus:ring-[#0D9488]"
                                                    title="View {{ $reply->user->name }}'s public profile"
                                                >
                                                    <x-user-avatar :user="$reply->user" size="sm" />
                                                </button>
                                                <div>
                                                    <button
                                                        type="button"
                                                        @click="openStudentProfile(@js(route('students.show', $reply->user)))"
                                                        class="text-xs font-bold text-[#1B365D] hover:text-[#0D9488] hover:underline"
                                                    >
                                                        {{ $reply->user->name }}
                                                    </button>
                                                    <span class="ml-1.5 text-[11px] text-slate-400">{{ $reply->created_at->diffForHumans() }}</span>
                                                </div>
                                                @if($reply->is_verified_solution)
                                                    <span class="inline-flex items-center gap-1 rounded-full bg-emerald-600 px-2.5 py-0.5 text-[10px] font-bold text-white">
                                                        ✓ Verified Solution
                                                    </span>
                                                @endif
                                            </div>

                                            <div class="flex items-center gap-2">
                                                @if($discussion->user_id === $user->id)
                                                    <button
                                                        type="button"
                                                        @click="toggleVerified(@js(route('hub.replies.verify', $reply)))"
                                                        class="rounded-lg px-2.5 py-1 text-[11px] font-bold transition {{ $reply->is_verified_solution ? 'bg-slate-200 text-slate-700 hover:bg-slate-300' : 'bg-teal-50 text-[#0D9488] ring-1 ring-teal-600/20 hover:bg-teal-100' }}"
                                                    >
                                                        {{ $reply->is_verified_solution ? 'Unverify' : 'Mark Verified Solution' }}
                                                    </button>
                                                @endif
                                                <button
                                                    type="button"
                                                    @click="upvote(@js(route('hub.replies.upvote', $reply)), (v) => replyVotes = v)"
                                                    class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-600 hover:border-teal-300 hover:text-[#0D9488]"
                                                >
                                                    ▲ <span x-text="replyVotes"></span>
                                                </button>
                                            </div>
                                        </div>

                                        <p class="mt-2.5 whitespace-pre-line text-xs leading-relaxed text-slate-700">
                                            {{ $reply->body }}
                                        </p>
                                    </div>
                                @endforeach

                                <!-- Reply Form -->
                                <form method="POST" action="{{ route('hub.discussions.reply', $discussion) }}" class="flex flex-col gap-2 sm:flex-row">
                                    @csrf
                                    <input
                                        type="text"
                                        name="body"
                                        required
                                        placeholder="Write a helpful explanation or answer..."
                                        class="flex-1 rounded-xl border-slate-300 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]"
                                    >
                                    <button type="submit" class="rounded-xl bg-[#1B365D] px-4 py-2 text-xs font-bold text-white hover:bg-[#152B4A]">
                                        Post Reply
                                    </button>
                                </form>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        @else
            <!-- TAB 2: PAST QUESTIONS & SUMMARY NOTES VAULT -->
            <form method="GET" action="{{ route('hub.index') }}" class="grid gap-3 rounded-2xl border border-slate-200 bg-white p-4 shadow-2xs sm:grid-cols-2 lg:grid-cols-5">
                <input type="hidden" name="tab" value="vault">

                <input
                    type="text"
                    name="vault_course"
                    value="{{ $filters['vault_course'] }}"
                    placeholder="Course code (e.g., CSC 319)"
                    class="rounded-xl border-slate-300 py-2 text-xs uppercase focus:border-[#0D9488] focus:ring-[#0D9488]"
                >

                <select name="institution" class="rounded-xl border-slate-300 py-2 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                    <option value="all">All Institutions</option>
                    @foreach($institutions as $inst)
                        <option value="{{ $inst }}" @selected($filters['institution'] === $inst)>{{ $inst }}</option>
                    @endforeach
                </select>

                <select name="material_type" class="rounded-xl border-slate-300 py-2 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                    <option value="all">All Material Types</option>
                    <option value="past_question" @selected($filters['material_type'] === 'past_question')>Past Question</option>
                    <option value="marking_scheme" @selected($filters['material_type'] === 'marking_scheme')>Marking Scheme</option>
                    <option value="lecture_notes" @selected($filters['material_type'] === 'lecture_notes')>Lecture Notes</option>
                    <option value="summary_sheet" @selected($filters['material_type'] === 'summary_sheet')>Summary Sheet</option>
                </select>

                <select name="academic_year" class="rounded-xl border-slate-300 py-2 text-xs focus:border-[#0D9488] focus:ring-[#0D9488]">
                    <option value="all">All Academic Years</option>
                    @foreach($academicYears as $yr)
                        <option value="{{ $yr }}" @selected($filters['academic_year'] === $yr)>{{ $yr }}</option>
                    @endforeach
                </select>

                <button type="submit" class="rounded-xl bg-[#1B365D] px-4 py-2 text-xs font-bold text-white hover:bg-[#152B4A]">
                    Filter Vault
                </button>
            </form>

            @if($materials->isEmpty())
                <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
                    <p class="text-base font-bold text-[#1B365D]">No shared materials yet</p>
                    <button type="button" @click="uploadMaterialOpen = true" class="mt-3 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-bold text-white hover:bg-teal-700">
                        Upload Material
                    </button>
                </div>
            @else
                <div class="grid gap-4 md:grid-cols-2">
                    @foreach($materials as $material)
                        <article
                            x-data="{ upvotes: {{ $material->upvotes }} }"
                            class="flex flex-col justify-between rounded-2xl border border-slate-200 bg-white p-5 shadow-2xs hover:border-teal-300 transition"
                        >
                            <div>
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="rounded-md bg-[#1B365D] px-2 py-0.5 text-[11px] font-bold text-white">
                                            {{ $material->normalized_course_code }}
                                        </span>
                                        <span class="rounded-md bg-teal-50 px-2 py-0.5 text-[11px] font-bold text-[#0D9488] ring-1 ring-inset ring-teal-600/20">
                                            {{ $material->material_type_label }}
                                        </span>
                                        <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600">
                                            {{ $material->academic_year }}
                                        </span>
                                    </div>
                                    <span class="text-[11px] font-semibold text-slate-400">{{ $material->formatted_size }}</span>
                                </div>

                                <h3 class="mt-3 text-sm font-extrabold text-[#1B365D]">{{ $material->title }}</h3>
                                <p class="mt-1 text-xs text-slate-500">
                                    {{ $material->institution }} • Shared by
                                    <button
                                        type="button"
                                        @click="openStudentProfile(@js(route('students.show', $material->user)))"
                                        class="font-bold text-slate-700 hover:text-[#0D9488] hover:underline"
                                    >
                                        {{ $material->user->name }}
                                    </button>
                                </p>
                            </div>

                            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3.5">
                                <div class="flex items-center gap-3 text-xs text-slate-500">
                                    <button
                                        type="button"
                                        @click="upvote(@js(route('hub.materials.upvote', $material)), (v) => upvotes = v)"
                                        class="inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold text-slate-700 hover:border-teal-300 hover:text-[#0D9488]"
                                    >
                                        ▲ <span x-text="upvotes"></span>
                                    </button>
                                    <span>{{ $material->downloads_count }} downloads</span>
                                </div>

                                <div class="flex items-center gap-2">
                                    @if($user->is_admin)
                                        <form method="POST" action="{{ route('hub.materials.destroy', $material) }}" onsubmit="return confirm('Remove this shared file from the Past Questions Vault?');">
                                            @csrf
                                            @method('DELETE')
                                            <button
                                                type="submit"
                                                class="inline-flex items-center rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-xs font-bold text-rose-700 hover:bg-rose-100 transition"
                                            >
                                                Remove File
                                            </button>
                                        </form>
                                    @endif
                                    <a
                                        href="{{ route('hub.materials.download', $material) }}"
                                        class="inline-flex items-center gap-1.5 rounded-xl bg-[#0D9488] px-4 py-2 text-xs font-bold text-white hover:bg-teal-700 transition"
                                    >
                                        Download
                                    </a>
                                </div>
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        @endif

        <!-- MODAL: New Discussion Thread -->
        <div x-show="newDiscussionOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div @click.away="newDiscussionOpen = false" class="w-full max-w-lg rounded-2xl bg-white shadow-xl overflow-hidden">
                <div class="flex items-center justify-between bg-[#1B365D] px-6 py-4 text-white">
                    <h3 class="text-base font-bold">Start a Course Discussion</h3>
                    <button type="button" @click="newDiscussionOpen = false" class="text-white/70 hover:text-white">&times;</button>
                </div>
                <form method="POST" action="{{ route('hub.discussions.store') }}" class="p-6 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Course Code</label>
                            <input
                                type="text"
                                name="course_code"
                                list="enrolled-codes-list"
                                required
                                placeholder="e.g., CSC 319"
                                value="{{ $enrolledCodes[0] ?? '' }}"
                                class="mt-1 block w-full rounded-xl border-slate-300 text-sm uppercase focus:border-[#0D9488] focus:ring-[#0D9488]"
                            >
                            <datalist id="enrolled-codes-list">
                                @foreach($enrolledCodes as $code)
                                    <option value="{{ $code }}"></option>
                                @endforeach
                            </datalist>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Tag</label>
                            <select name="tag" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <option value="question">Question</option>
                                <option value="concept_breakdown">Concept Breakdown</option>
                                <option value="exam_tip">Exam Tip</option>
                                <option value="study_group">Study Group</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Title</label>
                        <input type="text" name="title" required placeholder="e.g., How does AVL double rotation maintain O(log n) height?" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Detailed Question / Explanation</label>
                        <textarea name="body" rows="5" required placeholder="Share context, formulas, or what you've tried so classmates can give a sharp answer..." class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="newDiscussionOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700">Publish Post</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Upload Past Question / Notes to Vault -->
        <div x-show="uploadMaterialOpen" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs">
            <div @click.away="uploadMaterialOpen = false" class="w-full max-w-lg rounded-2xl bg-white shadow-xl overflow-hidden">
                <div class="flex items-center justify-between bg-[#1B365D] px-6 py-4 text-white">
                    <h3 class="text-base font-bold">Upload to Past Questions &amp; Notes Vault</h3>
                    <button type="button" @click="uploadMaterialOpen = false" class="text-white/70 hover:text-white">&times;</button>
                </div>
                <form method="POST" action="{{ route('hub.materials.store') }}" enctype="multipart/form-data" class="p-6 space-y-4">
                    @csrf
                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Course Code</label>
                            <input type="text" name="course_code" list="enrolled-codes-list" required placeholder="CSC 319" value="{{ $enrolledCodes[0] ?? '' }}" class="mt-1 block w-full rounded-xl border-slate-300 text-sm uppercase focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Material Type</label>
                            <select name="material_type" required class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                                <option value="past_question">Past Question</option>
                                <option value="marking_scheme">Marking Scheme</option>
                                <option value="lecture_notes">Lecture Notes</option>
                                <option value="summary_sheet">Summary Sheet</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Institution</label>
                            <input type="text" name="institution" value="{{ $user->institution ?: 'University of Cape Coast' }}" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-700">Academic Year</label>
                            <input type="text" name="academic_year" required value="2025/2026" placeholder="2025/2026" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">Document Title</label>
                        <input type="text" name="title" required placeholder="e.g., CSC 319 End-of-Semester Past Questions (2025/2026)" class="mt-1 block w-full rounded-xl border-slate-300 text-sm focus:border-[#0D9488] focus:ring-[#0D9488]">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-700">File (PDF, DOCX, PNG, JPG — max 10MB)</label>
                        <input type="file" name="file" required accept=".pdf,.docx,.png,.jpg,.jpeg" class="mt-1 block w-full text-xs text-slate-600 file:mr-4 file:rounded-lg file:border-0 file:bg-[#1B365D] file:px-4 file:py-2 file:text-xs file:font-semibold file:text-white hover:file:bg-[#152B4A]">
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                        <button type="button" @click="uploadMaterialOpen = false" class="rounded-xl px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-100">Cancel</button>
                        <button type="submit" class="rounded-xl bg-[#0D9488] px-5 py-2 text-xs font-bold text-white hover:bg-teal-700">Upload to Vault</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL: Public Student Profile Card -->
        <div
            x-show="profileModalOpen"
            x-cloak
            @keydown.escape.window="profileModalOpen = false"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/60 p-4 backdrop-blur-xs"
        >
            <div @click.away="profileModalOpen = false" class="w-full max-w-md overflow-hidden rounded-2xl bg-white shadow-2xl">
                <div class="relative h-20 bg-gradient-to-r from-[#1B365D] to-[#0D9488] px-5 pt-4">
                    <button
                        type="button"
                        @click="profileModalOpen = false"
                        class="absolute right-4 top-3 rounded-lg bg-white/15 px-2 py-0.5 text-sm font-bold text-white hover:bg-white/25 transition"
                        aria-label="Close profile modal"
                    >
                        &times;
                    </button>
                </div>

                <div class="px-6 pb-6">
                    <template x-if="profileLoading">
                        <div class="py-10 text-center text-xs font-semibold text-slate-500">
                            Loading student profile...
                        </div>
                    </template>

                    <template x-if="!profileLoading && activeStudent">
                        <div>
                            <div class="-mt-10 flex items-end justify-between gap-3">
                                <div class="h-20 w-20 shrink-0 overflow-hidden rounded-2xl ring-4 ring-white shadow-md">
                                    <template x-if="activeStudent.avatar_url">
                                        <img :src="activeStudent.avatar_url" :alt="activeStudent.name" class="h-full w-full object-cover">
                                    </template>
                                    <template x-if="!activeStudent.avatar_url">
                                        <div class="flex h-full w-full items-center justify-center bg-gradient-to-br from-[#0D9488] to-[#1B365D] text-xl font-extrabold text-white" x-text="activeStudent.initials"></div>
                                    </template>
                                </div>

                                <span class="inline-flex items-center gap-1 rounded-full bg-amber-50 px-3 py-1 text-xs font-bold text-amber-800 ring-1 ring-inset ring-amber-400/40">
                                    🔥 <span x-text="activeStudent.study_streak_days"></span>-Day Streak
                                </span>
                            </div>

                            <div class="mt-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-lg font-extrabold text-[#1B365D]" x-text="activeStudent.name"></h3>
                                    <template x-if="activeStudent.show_level_publicly && activeStudent.level">
                                        <span class="rounded-full bg-[#1B365D]/10 px-2.5 py-0.5 text-[11px] font-bold text-[#1B365D]" x-text="'Level ' + activeStudent.level"></span>
                                    </template>
                                </div>
                                <p class="mt-0.5 text-xs font-medium text-slate-500" x-text="activeStudent.institution"></p>
                                <template x-if="activeStudent.program_of_study">
                                    <p class="mt-0.5 text-xs font-semibold text-[#0D9488]" x-text="activeStudent.program_of_study"></p>
                                </template>
                            </div>

                            <template x-if="activeStudent.bio">
                                <p class="mt-3 rounded-xl border border-slate-100 bg-slate-50 px-3.5 py-2.5 text-xs leading-relaxed text-slate-700" x-text="activeStudent.bio"></p>
                            </template>

                            <!-- Trust & Contribution Badges -->
                            <div class="mt-4 grid grid-cols-3 gap-2.5">
                                <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3 text-center">
                                    <p class="text-lg font-extrabold text-emerald-700" x-text="activeStudent.verified_solutions_count"></p>
                                    <p class="text-[10px] font-bold uppercase tracking-wide text-emerald-800">Verified Solutions</p>
                                </div>
                                <div class="rounded-xl border border-teal-200 bg-teal-50/60 p-3 text-center">
                                    <p class="text-lg font-extrabold text-[#0D9488]" x-text="activeStudent.uploaded_materials_count"></p>
                                    <p class="text-[10px] font-bold uppercase tracking-wide text-teal-900">Past Questions</p>
                                </div>
                                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-center">
                                    <p class="text-lg font-extrabold text-[#1B365D]" x-text="activeStudent.discussions_count"></p>
                                    <p class="text-[10px] font-bold uppercase tracking-wide text-slate-600">Discussions</p>
                                </div>
                            </div>

                            <!-- Optional Peer Study Progress -->
                            <template x-if="activeStudent.public_progress">
                                <div class="mt-3 flex items-center justify-between rounded-xl border border-teal-100 bg-teal-50/40 px-3.5 py-2.5 text-xs">
                                    <span class="font-semibold text-[#1B365D]">Study Mastery Shared</span>
                                    <span class="font-bold text-[#0D9488]" x-text="activeStudent.public_progress.average_mastery_percent + '% mastery • ' + activeStudent.public_progress.total_hours_studied + ' hrs focused'"></span>
                                </div>
                            </template>

                            <div class="mt-5 flex items-center justify-between border-t border-slate-100 pt-4">
                                <span class="text-[11px] text-slate-400">🔒 Grades &amp; CGPA/CWA are private</span>
                                <a
                                    :href="activeStudent.profile_url"
                                    class="inline-flex items-center gap-1 rounded-xl bg-[#1B365D] px-4 py-2 text-xs font-bold text-white hover:bg-[#152B4A] transition"
                                >
                                    Full Profile →
                                </a>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
