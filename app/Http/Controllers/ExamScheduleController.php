<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExamScheduleRequest;
use App\Models\Course;
use App\Models\ExamSchedule;
use App\Services\StudyAnalyticsService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ExamScheduleController extends Controller
{
    public function __construct(
        protected StudyAnalyticsService $analyticsService
    ) {}

    public function store(StoreExamScheduleRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $course = Course::whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($validated['course_id']);

        $rawDate = (string) $validated['exam_date'];
        $startTime = isset($validated['start_time']) && trim((string) $validated['start_time']) !== ''
            ? trim((string) $validated['start_time'])
            : null;

        $examDate = ($startTime !== null && ! str_contains($rawDate, 'T') && ! str_contains($rawDate, ':'))
            ? Carbon::parse("{$rawDate} {$startTime}")
            : Carbon::parse($rawDate);

        if ($startTime === null) {
            $startTime = $examDate->format('H:i');
        }

        $priorityScore = $this->analyticsService->computeExamPriorityScore(
            $examDate,
            $course->credit_hours,
            $validated['exam_type']
        );

        $exam = $user->examSchedules()->create([
            'course_id' => $course->id,
            'exam_type' => $validated['exam_type'],
            'exam_date' => $examDate,
            'start_time' => $startTime,
            'venue' => isset($validated['venue']) && trim((string) $validated['venue']) !== '' ? trim((string) $validated['venue']) : null,
            'priority_score' => $priorityScore,
        ]);

        return redirect()
            ->back()
            ->with('status', "Scheduled {$course->code} ({$exam->exam_type_label}) for {$examDate->format('M j, Y g:i A')}.");
    }

    public function destroy(Request $request, ExamSchedule $examSchedule): RedirectResponse
    {
        abort_unless($examSchedule->user_id === $request->user()->id, 403);

        $examSchedule->delete();

        return redirect()
            ->back()
            ->with('status', 'Exam countdown removed.');
    }
}
