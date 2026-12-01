<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Discussion;
use App\Models\SharedMaterial;
use App\Models\StudyPlan;
use App\Services\CourseResourceFetcherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseSearchController extends Controller
{
    /**
     * Instant grouped search across the authenticated student's courses, study plans,
     * fetched textbooks/videos, and Student Hub discussions/past questions.
     */
    public function search(Request $request): JsonResponse
    {
        $user = $request->user();
        $rawQuery = trim((string) $request->query('q', ''));

        if ($rawQuery === '') {
            return response()->json([
                'query' => '',
                'total_count' => 0,
                'courses' => [],
                'study_plans' => [],
                'resources' => [],
                'hub' => [],
            ]);
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $rawQuery);
        $like = "%{$escaped}%";
        $normalizedQuery = CourseResourceFetcherService::normalizeCourseCode($rawQuery);
        $normalizedLike = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $normalizedQuery).'%';

        // 1. Registered Courses & Grades
        $courses = Course::query()
            ->with('academicTerm')
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->where(function ($q) use ($like, $normalizedLike) {
                $q->where('code', 'like', $like)
                    ->orWhere('code', 'like', $normalizedLike)
                    ->orWhere('title', 'like', $like);
            })
            ->latest('id')
            ->take(5)
            ->get()
            ->map(function (Course $course): array {
                $gradeLabel = $course->isIncomplete()
                    ? 'IC (Incomplete)'
                    : ($course->grade ? "Grade {$course->grade}" : 'In Progress');

                return [
                    'id' => $course->id,
                    'code' => $course->code,
                    'title' => $course->title,
                    'subtitle' => ($course->academicTerm?->full_label ?? 'Semester')." • {$gradeLabel}",
                    'badge' => $course->grade ?: 'Pending',
                    'url' => route('academics.index').'#course-'.$course->id,
                ];
            })
            ->values()
            ->all();

        // 2. Study Plan Checklists
        $studyPlans = StudyPlan::query()
            ->with('course')
            ->where('user_id', $user->id)
            ->where(function ($q) use ($like, $normalizedLike) {
                $q->where('title', 'like', $like)
                    ->orWhereHas('course', function ($cq) use ($like, $normalizedLike) {
                        $cq->where('code', 'like', $like)
                            ->orWhere('code', 'like', $normalizedLike)
                            ->orWhere('title', 'like', $like);
                    })
                    ->orWhereHas('milestones', fn ($mq) => $mq->where('topic_title', 'like', $like));
            })
            ->latest('updated_at')
            ->take(5)
            ->get()
            ->map(fn (StudyPlan $plan): array => [
                'id' => $plan->id,
                'code' => $plan->course?->code ?? 'PLAN',
                'title' => $plan->title,
                'subtitle' => ($plan->course?->title ?? 'Study Plan')." • {$plan->progress_percent}% done",
                'badge' => $plan->progress_percent.'%',
                'url' => route('study-plans.show', $plan),
            ])
            ->values()
            ->all();

        // 3. Fetched Textbooks & YouTube Videos
        $resources = CourseResource::query()
            ->where(function ($q) use ($like, $normalizedLike) {
                $q->where('normalized_course_code', 'like', $like)
                    ->orWhere('normalized_course_code', 'like', $normalizedLike)
                    ->orWhere('course_title', 'like', $like)
                    ->orWhere('title', 'like', $like)
                    ->orWhere('description', 'like', $like);
            })
            ->orderByDesc('upvotes')
            ->take(5)
            ->get()
            ->map(fn (CourseResource $res): array => [
                'id' => $res->id,
                'code' => $res->normalized_course_code,
                'title' => $res->title,
                'subtitle' => "{$res->type_label} • {$res->source}",
                'badge' => $res->resource_type === 'video' ? 'Video' : 'Textbook',
                'url' => route('resources.index', ['q' => $res->normalized_course_code]),
            ])
            ->values()
            ->all();

        // 4. Past Questions & Q&A Threads (Hub)
        $discussions = Discussion::query()
            ->withCount('replies')
            ->where(function ($q) use ($like, $normalizedLike) {
                $q->where('normalized_course_code', 'like', $like)
                    ->orWhere('normalized_course_code', 'like', $normalizedLike)
                    ->orWhere('title', 'like', $like)
                    ->orWhere('body', 'like', $like);
            })
            ->latest()
            ->take(3)
            ->get()
            ->map(fn (Discussion $disc): array => [
                'id' => 'disc-'.$disc->id,
                'code' => $disc->normalized_course_code,
                'title' => $disc->title,
                'subtitle' => "Q&A Thread • {$disc->replies_count} replies",
                'badge' => 'Q&A',
                'url' => route('hub.index', ['tab' => 'discussions', 'course' => $disc->normalized_course_code]),
            ]);

        $materials = SharedMaterial::query()
            ->where(function ($q) use ($like, $normalizedLike) {
                $q->where('normalized_course_code', 'like', $like)
                    ->orWhere('normalized_course_code', 'like', $normalizedLike)
                    ->orWhere('title', 'like', $like);
            })
            ->latest()
            ->take(3)
            ->get()
            ->map(fn (SharedMaterial $mat): array => [
                'id' => 'mat-'.$mat->id,
                'code' => $mat->normalized_course_code,
                'title' => $mat->title,
                'subtitle' => "{$mat->material_type_label} • {$mat->academic_year}",
                'badge' => 'Vault',
                'url' => route('hub.index', ['tab' => 'vault', 'vault_course' => $mat->normalized_course_code]),
            ]);

        $hub = $discussions->concat($materials)->take(5)->values()->all();

        return response()->json([
            'query' => $rawQuery,
            'total_count' => count($courses) + count($studyPlans) + count($resources) + count($hub),
            'courses' => $courses,
            'study_plans' => $studyPlans,
            'resources' => $resources,
            'hub' => $hub,
        ]);
    }
}
