<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseResource;
use App\Models\StudyMilestone;
use App\Services\CourseResourceFetcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CourseResourceController extends Controller
{
    public function __construct(
        protected CourseResourceFetcherService $fetcherService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        // Fetch student's active semester (is_current = true, or most recent AcademicTerm)
        $activeTerm = $user->academicTerms()
            ->where('is_current', true)
            ->with(['courses' => fn ($q) => $q->where('is_simulated', false)->orderBy('code')])
            ->first();

        if (! $activeTerm) {
            $activeTerm = $user->academicTerms()
                ->orderByDesc('level')
                ->orderByDesc('semester')
                ->with(['courses' => fn ($q) => $q->where('is_simulated', false)->orderBy('code')])
                ->first();
        }

        // Only display courses the student explicitly added/uploaded for their active semester
        $semesterCourses = $activeTerm
            ? $activeTerm->courses
                ->unique(fn (Course $c) => CourseResourceFetcherService::normalizeCourseCode($c->code))
                ->values()
            : collect();

        // 100% Non-Blocking: Load only already-cached resources from SQLite (never fetch externally in index)
        $normalizedCodes = $semesterCourses
            ->map(fn (Course $c) => CourseResourceFetcherService::normalizeCourseCode($c->code))
            ->unique()
            ->values()
            ->all();

        $allResourcesByCode = ! empty($normalizedCodes)
            ? CourseResource::whereIn('normalized_course_code', $normalizedCodes)
                ->orderByRaw("CASE WHEN syllabus_match_label IS NOT NULL AND syllabus_match_label <> '' THEN 0 ELSE 1 END")
                ->orderByDesc('upvotes')
                ->latest()
                ->get()
                ->groupBy('normalized_course_code')
            : collect();

        $coursesNeedingFetch = [];

        $courseSections = $semesterCourses->map(function (Course $course) use ($allResourcesByCode, &$coursesNeedingFetch) {
            $normalized = CourseResourceFetcherService::normalizeCourseCode($course->code);
            $items = $allResourcesByCode
                ->get($normalized, collect())
                ->filter(fn (CourseResource $r) => $this->fetcherService->isCachedResourceValid($r, $course->title))
                ->values();

            $needsFetch = $items->isEmpty();
            if ($needsFetch) {
                $coursesNeedingFetch[] = $course->id;
            }

            $textbooks = $items
                ->filter(fn (CourseResource $r) => in_array($r->resource_type, ['textbook', 'pdf', 'article'], true))
                ->take(CourseResourceFetcherService::MAX_TEXTBOOKS)
                ->values();
            $videos = $items
                ->filter(fn (CourseResource $r) => $r->resource_type === 'video')
                ->take(CourseResourceFetcherService::MAX_VIDEOS)
                ->values();

            return [
                'course' => $course,
                'normalized_code' => $normalized,
                'needs_fetch' => $needsFetch,
                'fetch_url' => route('resources.fetch.ajax', $course),
                'outline_store_url' => route('courses.outline.store', $course),
                'sync_plan_url' => route('courses.outline.sync-study-plan', $course),
                'has_outline' => $course->hasOutline(),
                'outline_url' => $course->outline_url,
                'extracted_topics' => is_array($course->extracted_topics) ? array_values($course->extracted_topics) : [],
                'recommended_books' => is_array($course->recommended_books) ? array_values($course->recommended_books) : [],
                'textbooks' => $textbooks,
                'videos' => $videos,
                'textbooks_payload' => $textbooks->map(fn (CourseResource $r) => $this->serializeResource($r))->values()->all(),
                'videos_payload' => $videos->map(fn (CourseResource $r) => $this->serializeResource($r))->values()->all(),
            ];
        })->values();

        $bookmarkedIds = $user->bookmarkedResources()->pluck('course_resources.id')->all();

        // Build student's study plan milestones grouped by normalized course code for "Save to Study Plan"
        $studyPlans = $user->studyPlans()->with(['course', 'milestones'])->get();
        $milestonesByCourse = [];
        $allMilestones = [];

        foreach ($studyPlans as $plan) {
            if (! $plan->course) {
                continue;
            }
            $norm = CourseResourceFetcherService::normalizeCourseCode($plan->course->code);
            foreach ($plan->milestones as $m) {
                $entry = [
                    'id' => $m->id,
                    'plan_title' => $plan->title,
                    'course_code' => $norm,
                    'label' => "Wk {$m->week_number}: ".Str::limit($m->topic_title, 42),
                ];
                $milestonesByCourse[$norm][] = $entry;
                $allMilestones[] = $entry;
            }
        }

        $selectedCourse = $request->string('course')->trim()->toString();
        $initialTab = $request->string('tab', 'textbook')->trim()->toString();
        if (! in_array($initialTab, ['textbook', 'video'], true)) {
            $initialTab = 'textbook';
        }

        return view('resources.index', [
            'user' => $user,
            'activeTerm' => $activeTerm,
            'semesterCourses' => $semesterCourses,
            'courseSections' => $courseSections,
            'coursesNeedingFetch' => $coursesNeedingFetch,
            'bookmarkedIds' => $bookmarkedIds,
            'milestonesByCourse' => $milestonesByCourse,
            'allMilestones' => $allMilestones,
            'selectedCourse' => $selectedCourse !== '' && $selectedCourse !== 'all'
                ? CourseResourceFetcherService::normalizeCourseCode($selectedCourse)
                : 'all',
            'initialTab' => $initialTab,
        ]);
    }

    /**
     * Async JSON endpoint: fetch & cache textbooks and YouTube lectures for a single course in parallel.
     */
    public function fetchAjax(Request $request, Course $course): JsonResponse
    {
        $course->loadMissing('academicTerm');

        abort_unless(
            $course->academicTerm && $course->academicTerm->user_id === $request->user()->id,
            403
        );

        $validated = $request->validate([
            'force' => ['nullable', 'boolean'],
            'format' => ['nullable', 'string', Rule::in(['textbook', 'video', 'both'])],
            'topic' => ['nullable', 'string', 'max:180'],
        ]);

        $normalized = CourseResourceFetcherService::normalizeCourseCode($course->code);
        $force = (bool) ($validated['force'] ?? false);
        $format = $validated['format'] ?? 'both';
        $topic = isset($validated['topic']) ? trim((string) $validated['topic']) : '';

        if ($topic !== '' || $course->hasOutline()) {
            $fetchedItems = $this->fetcherService->fetchForCourseWithSyllabus(
                $course,
                $topic !== '' ? $topic : null,
                forceRefresh: $force,
                format: $format
            );

            $allItems = $topic !== ''
                ? $fetchedItems->filter(fn (CourseResource $r) => $this->fetcherService->isCachedResourceValid($r, $course->title))
                : CourseResource::where('normalized_course_code', $normalized)
                    ->orderByRaw("CASE WHEN syllabus_match_label IS NOT NULL AND syllabus_match_label <> '' THEN 0 ELSE 1 END")
                    ->orderByDesc('upvotes')
                    ->latest()
                    ->get()
                    ->filter(fn (CourseResource $r) => $this->fetcherService->isCachedResourceValid($r, $course->title));
        } else {
            $this->fetcherService->fetchForCourse($normalized, $course->title, forceRefresh: $force, format: $format);

            $allItems = CourseResource::where('normalized_course_code', $normalized)
                ->orderByDesc('upvotes')
                ->latest()
                ->get()
                ->filter(fn (CourseResource $r) => $this->fetcherService->isCachedResourceValid($r, $course->title));
        }

        $textbooks = $allItems
            ->filter(fn (CourseResource $r) => in_array($r->resource_type, ['textbook', 'pdf', 'article'], true))
            ->take(CourseResourceFetcherService::MAX_TEXTBOOKS)
            ->map(fn (CourseResource $r) => $this->serializeResource($r))
            ->values()
            ->all();

        $videos = $allItems
            ->filter(fn (CourseResource $r) => $r->resource_type === 'video')
            ->take(CourseResourceFetcherService::MAX_VIDEOS)
            ->map(fn (CourseResource $r) => $this->serializeResource($r))
            ->values()
            ->all();

        return response()->json([
            'course_id' => $course->id,
            'normalized_code' => $normalized,
            'active_topic' => $topic !== '' ? $topic : null,
            'textbooks' => $textbooks,
            'videos' => $videos,
        ]);
    }

    /**
     * Pin a custom student-supplied handout/PDF link (e.g., Google Drive) or YouTube lecture URL to a course.
     */
    public function storeCustomLink(Request $request, Course $course): JsonResponse|RedirectResponse
    {
        $course->loadMissing('academicTerm');

        abort_unless(
            $course->academicTerm && $course->academicTerm->user_id === $request->user()->id,
            403
        );

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'url' => ['required', 'url', 'max:1000'],
            'type' => ['required', 'string', Rule::in(['pdf', 'video'])],
        ]);

        $normalized = CourseResourceFetcherService::normalizeCourseCode($course->code);
        $url = trim($validated['url']);
        $type = $validated['type'];
        $youtubeId = null;
        $thumbnailUrl = null;

        if ($type === 'video' && preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $m)) {
            $youtubeId = $m[1];
            $thumbnailUrl = "https://img.youtube.com/vi/{$youtubeId}/hqdefault.jpg";
        }

        $resource = CourseResource::updateOrCreate(
            [
                'normalized_course_code' => $normalized,
                'url' => $url,
            ],
            [
                'course_title' => $course->title,
                'title' => trim($validated['title']),
                'description' => 'Custom link pinned by student.',
                'resource_type' => $type === 'video' ? 'video' : 'pdf',
                'youtube_video_id' => $youtubeId,
                'thumbnail_url' => $thumbnailUrl,
                'source' => 'Pinned Link',
                'is_open_access' => true,
            ]
        );

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => true,
                'type' => $type,
                'resource' => $this->serializeResource($resource),
            ], 201);
        }

        return redirect()
            ->route('resources.index', ['course' => $normalized, 'tab' => $type === 'video' ? 'video' : 'textbook'])
            ->with('status', "Pinned {$resource->title} to {$normalized}.");
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeResource(CourseResource $resource): array
    {
        $year = null;
        if (preg_match('/\b(20\d{2}|19\d{2})\b/', (string) ($resource->source.' '.$resource->description), $m)) {
            $year = $m[1];
        }

        $metaBadge = $year
            ? "{$year} • {$resource->type_label}"
            : $resource->type_label;

        return [
            'id' => $resource->id,
            'title' => $resource->title,
            'source' => $resource->source,
            'meta_badge' => $metaBadge,
            'syllabus_match_label' => $resource->syllabus_match_label,
            'url' => $resource->url,
            'resource_type' => $resource->resource_type,
            'youtube_video_id' => $resource->youtube_video_id,
            'thumbnail_url' => $resource->thumbnail_url,
            'cover_url' => $resource->cover_url,
            'upvotes' => $resource->upvotes,
        ];
    }

    /**
     * Allow students to add a course directly to their active semester from /resources
     * and immediately fetch textbooks and/or YouTube videos matching their exact course title.
     */
    public function storeCourse(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:24'],
            'title' => ['required', 'string', 'max:255'],
            'credit_hours' => ['required', 'integer', 'min:1', 'max:12'],
            'format' => ['nullable', 'string', Rule::in(['textbook', 'video', 'both'])],
        ]);

        $user = $request->user();
        $term = $user->academicTerms()->where('is_current', true)->first()
            ?? $user->academicTerms()->orderByDesc('level')->orderByDesc('semester')->first();

        if (! $term) {
            $year = (int) date('Y');
            $term = $user->academicTerms()->create([
                'level' => $user->current_level ?: 100,
                'semester' => 1,
                'academic_year' => "{$year}/".($year + 1),
                'is_current' => true,
            ]);
        }

        $normalizedCode = CourseResourceFetcherService::normalizeCourseCode($validated['code']);
        $cleanTitle = trim($validated['title']);
        $format = $validated['format'] ?? 'both';

        Course::withoutEvents(function () use ($term, $normalizedCode, $cleanTitle, $validated) {
            $term->courses()->create([
                'code' => $normalizedCode,
                'title' => $cleanTitle,
                'credit_hours' => (int) $validated['credit_hours'],
                'ca_weight' => 40,
                'is_simulated' => false,
                'is_retake' => false,
            ]);
        });

        $fetched = $this->fetcherService->fetchForCourse($normalizedCode, $cleanTitle, forceRefresh: true, format: $format);
        $tab = $format === 'video' ? 'video' : 'textbook';
        $label = match ($format) {
            'video' => 'YouTube Video Lectures',
            'textbook' => 'Textbooks & PDFs',
            default => 'Textbooks & Video Lectures',
        };

        return redirect()
            ->route('resources.index', ['course' => $normalizedCode, 'tab' => $tab])
            ->with('status', "Added {$normalizedCode} ({$cleanTitle}) to your semester and fetched {$fetched->count()} {$label}.");
    }

    /**
     * On-demand refresh ("Fetch Videos / Textbooks") for a student's semester course.
     */
    public function refresh(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'course_code' => ['required', 'string', 'max:32'],
            'course_title' => ['required', 'string', 'max:255'],
            'format' => ['nullable', 'string', Rule::in(['textbook', 'video', 'both'])],
        ]);

        $normalized = CourseResourceFetcherService::normalizeCourseCode($validated['course_code']);
        $format = $validated['format'] ?? 'both';
        $fetched = $this->fetcherService->fetchForCourse($normalized, $validated['course_title'], forceRefresh: true, format: $format);

        $tab = $format === 'video' ? 'video' : 'textbook';

        return redirect()
            ->route('resources.index', ['course' => $normalized, 'tab' => $tab])
            ->with('status', "Refreshed {$fetched->count()} textbooks & video lectures for {$normalized} ({$validated['course_title']}).");
    }

    public function toggleBookmark(Request $request, CourseResource $courseResource): JsonResponse|RedirectResponse
    {
        $user = $request->user();
        $result = $user->bookmarkedResources()->toggle($courseResource->id);
        $isBookmarked = ! empty($result['attached']);

        if ($request->expectsJson()) {
            return response()->json([
                'bookmarked' => $isBookmarked,
                'bookmark_count' => $user->bookmarkedResources()->count(),
            ]);
        }

        return redirect()->back();
    }

    public function upvote(Request $request, CourseResource $courseResource): JsonResponse|RedirectResponse
    {
        $courseResource->increment('upvotes');
        $courseResource->refresh();

        if ($request->expectsJson()) {
            return response()->json([
                'upvotes' => $courseResource->upvotes,
            ]);
        }

        return redirect()->back();
    }

    public function attachToMilestone(Request $request, CourseResource $courseResource): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'study_milestone_id' => ['required', 'integer', 'exists:study_milestones,id'],
        ]);

        $milestone = StudyMilestone::with('studyPlan')
            ->whereHas('studyPlan', fn ($q) => $q->where('user_id', $request->user()->id))
            ->findOrFail($validated['study_milestone_id']);

        $milestone->resources()->syncWithoutDetaching([$courseResource->id]);

        $message = "Saved to Week {$milestone->week_number} ({$milestone->studyPlan->title}).";

        if ($request->expectsJson()) {
            return response()->json([
                'attached' => true,
                'milestone_id' => $milestone->id,
                'message' => $message,
            ]);
        }

        return redirect()->back()->with('status', $message);
    }
}
