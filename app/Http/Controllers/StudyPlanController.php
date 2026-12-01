<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudyPlanRequest;
use App\Models\Course;
use App\Models\StudyPlan;
use App\Services\StudyAnalyticsService;
use App\Services\StudyPlanParserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudyPlanController extends Controller
{
    public function __construct(
        protected StudyPlanParserService $parserService,
        protected StudyAnalyticsService $analyticsService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $studyPlans = $user->studyPlans()
            ->with(['course.academicTerm', 'milestones'])
            ->get()
            ->map(function (StudyPlan $plan) {
                return [
                    'plan' => $plan,
                    'completed_count' => $plan->milestones->where('is_completed', true)->count(),
                    'total_count' => $plan->milestones->count(),
                    'hours_logged' => round($plan->total_minutes_logged / 60, 1),
                    'risk' => $this->analyticsService->evaluateAcademicRisk($plan),
                ];
            });

        $courses = Course::query()
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->with(['academicTerm', 'studyPlans.milestones'])
            ->get()
            ->sortByDesc(fn (Course $c) => ($c->academicTerm->is_current ? 10000 : 0) + ($c->academicTerm->level * 10) + $c->academicTerm->semester)
            ->values();

        $upcomingExams = $this->analyticsService->getUpcomingExams($user);
        $studyStats = $this->analyticsService->buildStudyStats($user);

        $catchupMilestones = \App\Models\StudyMilestone::query()
            ->with(['studyPlan.course'])
            ->whereHas('studyPlan', fn ($q) => $q->where('user_id', $user->id))
            ->where('is_catchup', true)
            ->where('is_completed', false)
            ->orderByRaw('CASE WHEN catchup_target_date IS NULL THEN 1 ELSE 0 END')
            ->orderBy('catchup_target_date')
            ->orderBy('week_number')
            ->get();

        $pomodoroCourses = $courses->map(function (Course $course) {
            $milestones = $course->studyPlans->flatMap(fn (StudyPlan $p) => $p->milestones)->map(fn ($m) => [
                'id' => $m->id,
                'week_number' => $m->week_number,
                'topic_title' => $m->topic_title,
                'minutes_logged' => $m->minutes_logged,
            ])->values()->all();

            return [
                'id' => $course->id,
                'code' => $course->code,
                'title' => $course->title,
                'term_label' => $course->academicTerm->full_label,
                'milestones' => $milestones,
            ];
        })->values()->all();

        return view('study-plans.index', [
            'user' => $user,
            'studyPlans' => $studyPlans,
            'courses' => $courses,
            'upcomingExams' => $upcomingExams,
            'studyStats' => $studyStats,
            'pomodoroCourses' => $pomodoroCourses,
            'catchupMilestones' => $catchupMilestones,
        ]);
    }

    /**
     * Instantly create a Study Plan: store any attached outline file directly on public disk (no slow parsing)
     * and build weekly rows from pasted lines or a 12/14-week template in milliseconds.
     */
    public function store(StoreStudyPlanRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $course = Course::whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($validated['course_id']);

        $filePath = null;
        $originalFilename = null;

        if ($request->hasFile('syllabus_file')) {
            $uploaded = $request->file('syllabus_file');
            $originalFilename = $uploaded->getClientOriginalName();
            $filePath = $uploaded->store('study_plans', 'public');
        }

        $rawText = trim((string) ($validated['raw_text'] ?? ''));
        $weeks = (int) ($validated['template_weeks'] ?? 12);

        $milestonesData = $rawText !== ''
            ? $this->parserService->splitPastedTopics($rawText)
            : $this->parserService->generateSemesterTemplate($weeks, $course->code);

        if (empty($milestonesData)) {
            $milestonesData = $this->parserService->generateSemesterTemplate($weeks, $course->code);
        }

        $studyPlan = $user->studyPlans()->create([
            'course_id' => $course->id,
            'title' => trim($validated['title']),
            'file_path' => $filePath,
            'original_filename' => $originalFilename,
            'raw_text' => $rawText !== '' ? $rawText : null,
            'target_weekly_hours' => round((float) ($validated['target_weekly_hours'] ?? 4.0), 1),
            'progress_percent' => 0,
        ]);

        foreach (array_values($milestonesData) as $index => $item) {
            $studyPlan->milestones()->create([
                'week_number' => (int) $item['week_number'],
                'topic_title' => trim((string) $item['topic_title']),
                'notes' => $item['notes'] ?? null,
                'is_completed' => false,
                'minutes_logged' => 0,
                'sort_order' => $index,
            ]);
        }

        $studyPlan->recalculateProgress();

        return redirect()
            ->route('study-plans.show', $studyPlan)
            ->with('status', "Created \"{$studyPlan->title}\" with ".count($milestonesData).' weekly topics.');
    }

    public function show(Request $request, StudyPlan $studyPlan): View
    {
        abort_unless($studyPlan->user_id === $request->user()->id, 403);

        $studyPlan->load(['course.academicTerm', 'milestones.resources']);

        $risk = $this->analyticsService->evaluateAcademicRisk($studyPlan);
        $studyStats = $this->analyticsService->buildStudyStats($request->user());
        $courseExams = $this->analyticsService->getUpcomingExams($request->user())
            ->filter(fn (array $item) => $item['exam']->course_id === $studyPlan->course_id)
            ->values();

        $pomodoroCourses = [[
            'id' => $studyPlan->course->id,
            'code' => $studyPlan->course->code,
            'title' => $studyPlan->course->title,
            'term_label' => $studyPlan->course->academicTerm->full_label,
            'milestones' => $studyPlan->milestones->map(fn ($m) => [
                'id' => $m->id,
                'week_number' => $m->week_number,
                'topic_title' => $m->topic_title,
                'minutes_logged' => $m->minutes_logged,
            ])->values()->all(),
        ]];

        return view('study-plans.show', [
            'user' => $request->user(),
            'studyPlan' => $studyPlan,
            'risk' => $risk,
            'studyStats' => $studyStats,
            'courseExams' => $courseExams,
            'pomodoroCourses' => $pomodoroCourses,
        ]);
    }

    public function downloadOutline(Request $request, StudyPlan $studyPlan): StreamedResponse|RedirectResponse
    {
        abort_unless($studyPlan->user_id === $request->user()->id, 403);

        if (! $studyPlan->file_path || ! Storage::disk('public')->exists($studyPlan->file_path)) {
            return redirect()
                ->route('study-plans.show', $studyPlan)
                ->with('status', 'No attached outline file was found for this study plan.');
        }

        $downloadName = $studyPlan->original_filename ?: basename($studyPlan->file_path);

        return Storage::disk('public')->download($studyPlan->file_path, $downloadName);
    }

    public function update(Request $request, StudyPlan $studyPlan): RedirectResponse
    {
        abort_unless($studyPlan->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'target_weekly_hours' => ['required', 'numeric', 'min:0.5', 'max:60'],
        ]);

        $studyPlan->update([
            'title' => trim($validated['title']),
            'target_weekly_hours' => round((float) $validated['target_weekly_hours'], 1),
        ]);

        return redirect()
            ->route('study-plans.show', $studyPlan)
            ->with('status', 'Study plan settings updated.');
    }

    public function destroy(Request $request, StudyPlan $studyPlan): RedirectResponse
    {
        abort_unless($studyPlan->user_id === $request->user()->id, 403);

        if ($studyPlan->file_path && Storage::disk('public')->exists($studyPlan->file_path)) {
            Storage::disk('public')->delete($studyPlan->file_path);
        }

        $title = $studyPlan->title;
        $studyPlan->delete();

        return redirect()
            ->route('study-plans.index')
            ->with('status', "Deleted study plan \"{$title}\".");
    }
}
