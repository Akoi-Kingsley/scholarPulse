<?php

namespace App\Services;

use App\Models\ExamSchedule;
use App\Models\StudyPlan;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class StudyAnalyticsService
{
    /**
     * Compute deterministic exam priority score from proximity, course credit hours, and exam type.
     * Higher credit courses rank higher than lower credit courses at equal proximity.
     */
    public function computeExamPriorityScore(CarbonInterface $examDate, int $creditHours, string $examType = 'final'): int
    {
        $now = Carbon::now();
        $hoursUntil = $now->diffInHours($examDate, false);

        if ($hoursUntil < 0) {
            return 0;
        }

        $daysAway = (int) floor($hoursUntil / 24);
        $urgencyPoints = max(1, 100 - min(99, $daysAway * 3));

        $typeBonus = match ($examType) {
            'final' => 15,
            'midsem' => 10,
            'practical' => 8,
            'quiz' => 5,
            default => 5,
        };

        $creditWeight = max(1, $creditHours) * 8;

        return $urgencyPoints + $typeBonus + $creditWeight;
    }

    /**
     * Evaluate whether a high-credit (>= 3 credits) study plan is lagging behind the current semester week.
     *
     * @return array{
     *     is_behind: bool,
     *     label: ?string,
     *     expected_progress: int,
     *     current_week: int,
     *     total_weeks: int,
     *     gap: int
     * }
     */
    public function evaluateAcademicRisk(StudyPlan $plan, ?int $currentSemesterWeek = null): array
    {
        $totalWeeks = max(1, (int) ($plan->relationLoaded('milestones')
            ? ($plan->milestones->max('week_number') ?: 12)
            : ($plan->milestones()->max('week_number') ?: 12)));

        $week = $currentSemesterWeek ?? $this->estimateCurrentSemesterWeek($plan, $totalWeeks);
        $week = max(1, min($totalWeeks, $week));

        $expectedProgress = (int) round(($week / $totalWeeks) * 100);
        $credits = (int) ($plan->course?->credit_hours ?? 0);
        $gap = max(0, $expectedProgress - $plan->progress_percent);

        $isBehind = $credits >= 3 && $plan->progress_percent < $expectedProgress;

        return [
            'is_behind' => $isBehind,
            'label' => $isBehind ? 'Behind Schedule — High Credit Impact' : null,
            'expected_progress' => $expectedProgress,
            'current_week' => $week,
            'total_weeks' => $totalWeeks,
            'gap' => $gap,
        ];
    }

    /**
     * Infer the current semester week from scheduled exams when available, defaulting to mid-semester (Week 7).
     */
    protected function estimateCurrentSemesterWeek(StudyPlan $plan, int $totalWeeks): int
    {
        $finalExam = ExamSchedule::where('user_id', $plan->user_id)
            ->where('course_id', $plan->course_id)
            ->where('exam_type', 'final')
            ->where('exam_date', '>=', now())
            ->orderBy('exam_date')
            ->first();

        if ($finalExam) {
            $weeksUntilFinal = (int) ceil(now()->diffInDays($finalExam->exam_date) / 7);

            return max(1, min($totalWeeks, $totalWeeks - $weeksUntilFinal));
        }

        return min($totalWeeks, 7);
    }

    /**
     * Retrieve upcoming exam schedules sorted by live urgency + course credit weight.
     *
     * @return Collection<int, array{
     *     exam: ExamSchedule,
     *     priority_score: int,
     *     days_remaining: int,
     *     hours_remaining: int,
     *     total_hours_remaining: int,
     *     urgency_tone: string
     * }>
     */
    public function getUpcomingExams(User $user, int $limit = 12): Collection
    {
        $now = Carbon::now();

        return $user->examSchedules()
            ->with(['course.academicTerm'])
            ->where('exam_date', '>=', $now)
            ->get()
            ->map(function (ExamSchedule $exam) use ($now) {
                $credits = (int) ($exam->course?->credit_hours ?? 1);
                $priority = $this->computeExamPriorityScore($exam->exam_date, $credits, $exam->exam_type);
                $totalHours = max(0, (int) $now->diffInHours($exam->exam_date, false));
                $days = intdiv($totalHours, 24);
                $hours = $totalHours % 24;

                $tone = match (true) {
                    $days <= 3 => 'rose',
                    $days <= 7 => 'amber',
                    default => 'teal',
                };

                return [
                    'exam' => $exam,
                    'priority_score' => $priority,
                    'days_remaining' => $days,
                    'hours_remaining' => $hours,
                    'total_hours_remaining' => $totalHours,
                    'urgency_tone' => $tone,
                ];
            })
            ->sort(function (array $a, array $b) {
                if ($a['priority_score'] !== $b['priority_score']) {
                    return $b['priority_score'] <=> $a['priority_score'];
                }

                return $a['exam']->exam_date <=> $b['exam']->exam_date;
            })
            ->take($limit)
            ->values();
    }

    /**
     * Compute weekly study hours, focus streak, and 7-day breakdown for the student.
     *
     * @return array{
     *     minutes_this_week: int,
     *     hours_this_week: float,
     *     total_minutes_all_time: int,
     *     total_hours_all_time: float,
     *     sessions_this_week: int,
     *     streak_days: int,
     *     daily_breakdown: array<int, array{date: string, label: string, minutes: int, hours: float}>
     * }
     */
    public function buildStudyStats(User $user): array
    {
        $startOfWeek = Carbon::now()->startOfWeek();
        $endOfWeek = Carbon::now()->endOfWeek();

        $weekSessions = $user->studySessions()
            ->whereDate('session_date', '>=', $startOfWeek->toDateString())
            ->whereDate('session_date', '<=', $endOfWeek->toDateString())
            ->get();

        $minutesThisWeek = (int) $weekSessions->sum('duration_minutes');
        $totalMinutes = (int) $user->studySessions()->sum('duration_minutes');

        // Calculate consecutive active study days ending today or yesterday (reorder avoids MySQL ONLY_FULL_GROUP_BY conflict with DISTINCT)
        $distinctDates = $user->studySessions()
            ->reorder()
            ->selectRaw('DATE(session_date) as day')
            ->distinct()
            ->orderByDesc('day')
            ->pluck('day')
            ->map(fn ($d) => Carbon::parse($d)->toDateString())
            ->values()
            ->all();

        $streak = 0;
        $today = Carbon::today();
        $cursor = in_array($today->toDateString(), $distinctDates, true)
            ? $today->copy()
            : $today->copy()->subDay();

        $dateSet = array_flip($distinctDates);
        while (isset($dateSet[$cursor->toDateString()])) {
            $streak++;
            $cursor->subDay();
        }

        // Last 7 days breakdown
        $sevenDaysAgo = Carbon::today()->subDays(6);
        $recentGrouped = $user->studySessions()
            ->whereDate('session_date', '>=', $sevenDaysAgo->toDateString())
            ->get()
            ->groupBy(fn ($s) => Carbon::parse($s->session_date)->toDateString())
            ->map(fn ($group) => (int) $group->sum('duration_minutes'));

        $dailyBreakdown = [];
        for ($i = 6; $i >= 0; $i--) {
            $day = Carbon::today()->subDays($i);
            $key = $day->toDateString();
            $mins = (int) ($recentGrouped[$key] ?? 0);
            $dailyBreakdown[] = [
                'date' => $key,
                'label' => $day->format('D'),
                'minutes' => $mins,
                'hours' => round($mins / 60, 1),
            ];
        }

        return [
            'minutes_this_week' => $minutesThisWeek,
            'hours_this_week' => round($minutesThisWeek / 60, 1),
            'total_minutes_all_time' => $totalMinutes,
            'total_hours_all_time' => round($totalMinutes / 60, 1),
            'sessions_this_week' => $weekSessions->count(),
            'streak_days' => $streak,
            'daily_breakdown' => $dailyBreakdown,
        ];
    }
}
