<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Discussion;
use App\Models\StudyMilestone;
use App\Models\StudyPlan;
use App\Services\CourseResourceFetcherService;
use App\Services\GradeCalculationService;
use App\Services\StudyAnalyticsService;
use App\Services\TimetableService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(
        Request $request,
        GradeCalculationService $gradeService,
        StudyAnalyticsService $studyAnalytics,
        TimetableService $timetableService
    ): View {
        $user = $request->user();
        $summary = $gradeService->buildAcademicSummary($user, includeSimulated: false);

        $studyPlans = $user->studyPlans()
            ->with(['course', 'milestones'])
            ->latest('updated_at')
            ->get();

        $activeStudyPlans = $studyPlans->take(4)->map(function (StudyPlan $plan) use ($studyAnalytics) {
            return [
                'plan' => $plan,
                'completed_count' => $plan->milestones->where('is_completed', true)->count(),
                'total_count' => $plan->milestones->count(),
                'risk' => $studyAnalytics->evaluateAcademicRisk($plan),
            ];
        });

        // Build this week's interactive checklist right on the dashboard (prioritize upcoming incomplete topics across plans)
        $allMilestones = $studyPlans->flatMap(function (StudyPlan $plan) {
            return $plan->milestones->map(fn (StudyMilestone $m) => [
                'id' => $m->id,
                'course_code' => $plan->course?->code ?? 'COURSE',
                'plan_id' => $plan->id,
                'plan_title' => $plan->title,
                'plan_url' => route('study-plans.show', $plan),
                'week_number' => $m->week_number,
                'topic_title' => $m->topic_title,
                'is_completed' => (bool) $m->is_completed,
                'toggle_url' => route('study-milestones.toggle', $m),
            ]);
        });

        $incomplete = $allMilestones->where('is_completed', false)->sortBy('week_number')->take(5);
        $recentlyDone = $allMilestones->where('is_completed', true)->sortByDesc('week_number')->take(max(1, 6 - $incomplete->count()));
        $weeklyChecklist = $incomplete->concat($recentlyDone)->take(6)->values()->all();

        $upcomingExams = $studyAnalytics->getUpcomingExams($user, limit: 3);
        $nextExam = $upcomingExams->first();
        $studyStats = $studyAnalytics->buildStudyStats($user);
        $todayTimetable = $timetableService->getTodayLiveStatus($user);

        $catchupMilestones = StudyMilestone::query()
            ->with(['studyPlan.course'])
            ->whereHas('studyPlan', fn ($q) => $q->where('user_id', $user->id))
            ->where('is_catchup', true)
            ->where('is_completed', false)
            ->orderByRaw('CASE WHEN catchup_target_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('catchup_target_date')
            ->orderBy('week_number')
            ->take(6)
            ->get();

        // Quick counts for Textbooks & Videos and Past Questions & Q&A shortcuts
        $enrolledCodes = Course::query()
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->pluck('code')
            ->map(fn ($code) => CourseResourceFetcherService::normalizeCourseCode((string) $code))
            ->unique()
            ->values()
            ->all();

        $resourcesCount = CourseResource::query()
            ->when(! empty($enrolledCodes), fn ($q) => $q->whereIn('normalized_course_code', $enrolledCodes))
            ->count();

        $discussionsCount = Discussion::query()
            ->when(! empty($enrolledCodes), fn ($q) => $q->whereIn('normalized_course_code', $enrolledCodes))
            ->count();

        // Prepare active semester courses for the Dashboard Grade & Target Predictor widget
        $currentTerm = $user->academicTerms()
            ->where('is_current', true)
            ->with(['courses' => fn ($q) => $q->where('is_simulated', false)->orderBy('code')])
            ->first()
            ?? $user->academicTerms()
                ->orderByDesc('level')
                ->orderByDesc('semester')
                ->with(['courses' => fn ($q) => $q->where('is_simulated', false)->orderBy('code')])
                ->first();

        $defaultScale = ($user->grading_system === 'cwa' || $user->university_preset === 'knust') ? 'knust' : 'ucc';
        $defaultCaMax = $defaultScale === 'knust' ? 30 : 40;

        $predictorCourses = $currentTerm
            ? $currentTerm->courses->map(function (Course $c) use ($defaultCaMax) {
                $caMax = (int) ($c->ca_max ?: $c->ca_weight ?: $defaultCaMax);
                if (! in_array($caMax, [30, 40], true)) {
                    $caMax = $defaultCaMax;
                }
                $examMax = 100 - $caMax;
                $caScore = $c->ca_score !== null ? (float) $c->ca_score : round($caMax * 0.72, 1);
                $examScore = $c->exam_score !== null
                    ? (float) $c->exam_score
                    : ($c->total_score !== null ? max(0.0, min((float) $examMax, (float) $c->total_score - $caScore)) : round($examMax * 0.75, 1));

                return [
                    'id' => $c->id,
                    'code' => $c->code,
                    'title' => $c->title,
                    'credit_hours' => max(1, (int) $c->credit_hours),
                    'ca_max' => $caMax,
                    'ca_score' => $caScore,
                    'exam_score' => $examScore,
                    'is_completed' => $c->isCompleted(),
                ];
            })->values()->all()
            : [];

        $predictorPayload = [
            'default_scale' => $defaultScale,
            'prior_credits' => (int) ($summary['total_credits_earned'] ?? 0),
            'prior_score' => $summary['primary_score'] !== null ? (float) $summary['primary_score'] : null,
            'courses' => $predictorCourses,
        ];

        return view('dashboard', [
            'user' => $user,
            'summary' => $summary,
            'activeStudyPlans' => $activeStudyPlans,
            'weeklyChecklist' => $weeklyChecklist,
            'nextExam' => $nextExam,
            'upcomingExamsCount' => $upcomingExams->count(),
            'studyStats' => $studyStats,
            'todayTimetable' => $todayTimetable,
            'catchupMilestones' => $catchupMilestones,
            'resourcesCount' => $resourcesCount,
            'discussionsCount' => $discussionsCount,
            'predictorPayload' => $predictorPayload,
        ]);
    }
}
