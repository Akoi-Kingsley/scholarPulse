<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\StudyMilestone;
use App\Services\StudyAnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StudySessionController extends Controller
{
    public function __construct(
        protected StudyAnalyticsService $analyticsService
    ) {}

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'course_id' => ['required', 'integer', 'exists:courses,id'],
            'study_milestone_id' => ['nullable', 'integer', 'exists:study_milestones,id'],
            'duration_minutes' => ['required', 'integer', 'min:1', 'max:360'],
            'session_date' => ['nullable', 'date'],
        ]);

        $course = Course::whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($validated['course_id']);

        $milestone = null;
        if (! empty($validated['study_milestone_id'])) {
            $milestone = StudyMilestone::whereHas('studyPlan', fn ($q) => $q->where('user_id', $user->id))
                ->findOrFail($validated['study_milestone_id']);
        }

        $sessionDate = isset($validated['session_date'])
            ? Carbon::parse($validated['session_date'])->toDateString()
            : Carbon::today()->toDateString();

        $session = $user->studySessions()->create([
            'course_id' => $course->id,
            'study_milestone_id' => $milestone?->id,
            'duration_minutes' => (int) $validated['duration_minutes'],
            'session_date' => $sessionDate,
        ]);

        if ($milestone) {
            $milestone->increment('minutes_logged', (int) $validated['duration_minutes']);
            $milestone->refresh();
        }

        $streakDays = $user->recordStudyActivity(Carbon::parse($sessionDate));
        $stats = $this->analyticsService->buildStudyStats($user);
        $stats['streak_days'] = max($stats['streak_days'], $streakDays);

        if ($request->expectsJson()) {
            return response()->json([
                'session' => [
                    'id' => $session->id,
                    'course_id' => $course->id,
                    'course_code' => $course->code,
                    'study_milestone_id' => $milestone?->id,
                    'duration_minutes' => $session->duration_minutes,
                    'session_date' => $sessionDate,
                ],
                'milestone_minutes_logged' => $milestone?->minutes_logged,
                'study_stats' => $stats,
            ], 201);
        }

        return redirect()
            ->back()
            ->with('status', "Logged {$session->duration_minutes} minutes of focused study for {$course->code}.");
    }
}
