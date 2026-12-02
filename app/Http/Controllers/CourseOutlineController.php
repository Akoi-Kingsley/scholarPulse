<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseResource;
use App\Services\CourseOutlineParserService;
use App\Services\CourseResourceFetcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CourseOutlineController extends Controller
{
    public function __construct(
        protected CourseOutlineParserService $parserService,
        protected CourseResourceFetcherService $fetcherService
    ) {}

    /**
     * Upload a PDF/TXT course outline or paste syllabus text for an enrolled course,
     * extract topics & recommended reading, optionally sync to Study Plan, and fetch syllabus-matched resources.
     */
    public function store(Request $request, Course $course): JsonResponse|RedirectResponse
    {
        $course->loadMissing('academicTerm');

        abort_unless(
            $course->academicTerm && $course->academicTerm->user_id === $request->user()->id,
            403
        );

        // Pre-validate raw PHP upload state before Laravel rules so Windows/OneDrive or ini limits surface exact messages
        $rawUpload = $request->files->get('outline_file');
        if ($rawUpload !== null && ! $rawUpload->isValid()) {
            $errorMsg = $rawUpload->getErrorMessage() ?: 'The course outline file could not be uploaded.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $errorMsg,
                    'errors' => ['outline_file' => [$errorMsg]],
                ], 422);
            }

            return back()->withErrors(['outline_file' => $errorMsg])->withInput();
        }

        $validated = $request->validate([
            'outline_file' => ['nullable', 'file', 'mimes:pdf,txt,docx', 'max:10240'],
            'outline_text' => ['nullable', 'string', 'max:50000'],
            'sync_study_plan' => ['nullable', 'boolean'],
        ]);

        $uploadedFile = $request->file('outline_file');
        $pastedText = trim((string) ($validated['outline_text'] ?? ''));

        if (! $uploadedFile && $pastedText === '') {
            $msg = 'Please upload a PDF, DOCX, or TXT course outline or paste your syllabus text.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $msg,
                    'errors' => ['outline_text' => [$msg]],
                ], 422);
            }

            return back()->withErrors(['outline_text' => $msg])->withInput();
        }

        $outlinePath = $course->outline_path;
        $extractedText = '';

        if ($uploadedFile) {
            $realPath = $uploadedFile->getRealPath();
            $binary = ($realPath !== false && is_readable($realPath))
                ? file_get_contents($realPath)
                : false;

            if ($binary === false) {
                $msg = 'Unable to read the uploaded outline file from temporary storage.';

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => $msg,
                        'errors' => ['outline_file' => [$msg]],
                    ], 422);
                }

                return back()->withErrors(['outline_file' => $msg]);
            }

            $ext = strtolower($uploadedFile->getClientOriginalExtension() ?: 'pdf');
            if (! in_array($ext, ['pdf', 'txt', 'docx'], true)) {
                $ext = 'pdf';
            }

            $slug = Str::slug(CourseResourceFetcherService::normalizeCourseCode($course->code)) ?: 'course';
            $filename = sprintf('course-%d-%s-%s.%s', $course->id, $slug, Str::lower(Str::random(8)), $ext);
            $newPath = 'outlines/'.$filename;

            // Stream-based save prevents Windows/OneDrive rename/move locks
            Storage::disk('public')->put($newPath, $binary);

            if ($outlinePath && $outlinePath !== $newPath) {
                Storage::disk('public')->delete($outlinePath);
            }

            $outlinePath = $newPath;
            $extractedText = $this->parserService->extractTextFromFile($uploadedFile);
        }

        // Combine pasted text with file text if both were provided
        $combinedRawText = trim($pastedText !== '' && $extractedText !== ''
            ? $extractedText."\n\n".$pastedText
            : ($extractedText !== '' ? $extractedText : $pastedText));

        if ($combinedRawText === '') {
            $msg = 'No readable text could be extracted from that file (it may be a scanned image PDF). Please upload a text-based PDF/DOCX or paste your syllabus text instead.';

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $msg,
                    'errors' => ['outline_file' => [$msg]],
                ], 422);
            }

            return back()->withErrors(['outline_file' => $msg])->withInput();
        }

        $parsed = $this->parserService->parseOutline(
            $combinedRawText,
            CourseResourceFetcherService::normalizeCourseCode($course->code),
            $course->title
        );

        $course->update([
            'outline_path' => $outlinePath,
            'outline_raw_text' => mb_substr($combinedRawText, 0, 60000),
            'extracted_topics' => $parsed['topics'],
            'recommended_books' => $parsed['recommended_books'],
        ]);

        $course->refresh();

        $syncedPlanUrl = null;
        if (! empty($validated['sync_study_plan']) && ! empty($parsed['topics'])) {
            $plan = $this->fetcherService->syncTopicsToStudyPlan($request->user(), $course);
            $syncedPlanUrl = route('study-plans.show', $plan);
        }

        // Immediately fetch syllabus-driven resources tagged with syllabus_match_label
        $this->fetcherService->fetchForCourseWithSyllabus($course, null, forceRefresh: true, format: 'both');

        $normalizedCode = CourseResourceFetcherService::normalizeCourseCode($course->code);
        $allItems = CourseResource::where('normalized_course_code', $normalizedCode)
            ->orderByRaw("CASE WHEN syllabus_match_label IS NOT NULL AND syllabus_match_label <> '' THEN 0 ELSE 1 END")
            ->orderByDesc('upvotes')
            ->latest()
            ->get()
            ->filter(fn (CourseResource $r) => $this->fetcherService->isCachedResourceValid($r, $course->title));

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

        $topicCount = count($parsed['topics']);
        $bookCount = count($parsed['recommended_books']);
        $statusMsg = "Outline saved for {$normalizedCode}: extracted {$topicCount} syllabus topics"
            .($bookCount > 0 ? " & {$bookCount} recommended book(s)" : '')
            .' and matched course resources.';

        if ($request->expectsJson()) {
            return response()->json([
                'saved' => true,
                'course_id' => $course->id,
                'normalized_code' => $normalizedCode,
                'outline_url' => $course->outline_url,
                'has_outline' => $course->hasOutline(),
                'extracted_topics' => $course->extracted_topics ?? [],
                'recommended_books' => $course->recommended_books ?? [],
                'textbooks' => $textbooks,
                'videos' => $videos,
                'synced_plan_url' => $syncedPlanUrl,
                'message' => $statusMsg,
            ]);
        }

        return redirect()->back()->with('status', $statusMsg);
    }

    /**
     * 1-Click Sync: populate the student's Study Plan weekly checklist with the course's extracted_topics.
     */
    public function syncStudyPlan(Request $request, Course $course): JsonResponse|RedirectResponse
    {
        $course->loadMissing('academicTerm');

        abort_unless(
            $course->academicTerm && $course->academicTerm->user_id === $request->user()->id,
            403
        );

        $topics = is_array($course->extracted_topics) ? array_filter($course->extracted_topics) : [];
        if (empty($topics)) {
            $msg = 'Upload or paste a course outline first so ScholarPulse can extract weekly topics.';

            if ($request->expectsJson()) {
                return response()->json(['synced' => false, 'message' => $msg], 422);
            }

            return redirect()->back()->withErrors(['outline' => $msg]);
        }

        $plan = $this->fetcherService->syncTopicsToStudyPlan($request->user(), $course);
        $planUrl = route('study-plans.show', $plan);
        $msg = "Synced {$plan->milestones->count()} syllabus topic(s) into {$plan->title}.";

        if ($request->expectsJson()) {
            return response()->json([
                'synced' => true,
                'plan_id' => $plan->id,
                'plan_url' => $planUrl,
                'milestones_count' => $plan->milestones->count(),
                'message' => $msg,
            ]);
        }

        return redirect($planUrl)->with('status', $msg);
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
}
