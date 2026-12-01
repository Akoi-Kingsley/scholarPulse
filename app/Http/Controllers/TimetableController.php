<?php

namespace App\Http\Controllers;

use App\Models\ClassSchedule;
use App\Models\Course;
use App\Services\TimetableService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TimetableController extends Controller
{
    public function __construct(
        protected TimetableService $timetableService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $weeklyGrid = $this->timetableService->buildWeeklyGrid($user);
        $todayStatus = $this->timetableService->getTodayLiveStatus($user);

        $courses = Course::query()
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->with('academicTerm')
            ->get()
            ->sortByDesc(fn (Course $c) => ($c->academicTerm->is_current ? 10000 : 0) + ($c->academicTerm->level * 10) + $c->academicTerm->semester)
            ->values();

        return view('timetable.index', [
            'user' => $user,
            'weeklyGrid' => $weeklyGrid,
            'todayStatus' => $todayStatus,
            'courses' => $courses,
            'days' => ClassSchedule::DAYS,
            'classTypes' => ClassSchedule::CLASS_TYPES,
            'colorTags' => ClassSchedule::COLOR_TAGS,
        ]);
    }

    public function checkConflict(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'day_of_week' => ['required', Rule::in(ClassSchedule::DAYS)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'ignore_id' => ['nullable', 'integer'],
        ]);

        $conflicts = $this->timetableService->detectConflicts(
            $request->user()->id,
            $validated['day_of_week'],
            $validated['start_time'],
            $validated['end_time'],
            isset($validated['ignore_id']) ? (int) $validated['ignore_id'] : null
        );

        return response()->json([
            'has_conflict' => $conflicts->isNotEmpty(),
            'conflicts' => $conflicts->map(fn (ClassSchedule $c) => [
                'id' => $c->id,
                'course_code' => $c->course?->code ?? 'Class',
                'class_type' => $c->class_type,
                'time_window' => $c->formatted_time_window,
                'venue' => $c->venue,
            ])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'course_id' => ['required', 'integer'],
            'day_of_week' => ['required', Rule::in(ClassSchedule::DAYS)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'venue' => ['nullable', 'string', 'max:120'],
            'lecturer_name' => ['nullable', 'string', 'max:120'],
            'class_type' => ['required', Rule::in(ClassSchedule::CLASS_TYPES)],
            'color_tag' => ['required', Rule::in(ClassSchedule::COLOR_TAGS)],
        ]);

        $course = Course::query()
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->findOrFail($validated['course_id']);

        $conflicts = $this->timetableService->detectConflicts(
            $user->id,
            $validated['day_of_week'],
            $validated['start_time'],
            $validated['end_time']
        );

        $user->classSchedules()->create([
            'course_id' => $course->id,
            'day_of_week' => $validated['day_of_week'],
            'start_time' => $this->timetableService->normalizeTime($validated['start_time']),
            'end_time' => $this->timetableService->normalizeTime($validated['end_time']),
            'venue' => isset($validated['venue']) && trim($validated['venue']) !== '' ? trim($validated['venue']) : null,
            'lecturer_name' => isset($validated['lecturer_name']) && trim($validated['lecturer_name']) !== '' ? trim($validated['lecturer_name']) : null,
            'class_type' => $validated['class_type'],
            'color_tag' => $validated['color_tag'],
        ]);

        $message = "Added {$course->code} ({$validated['class_type']}) on {$validated['day_of_week']}.";
        if ($conflicts->isNotEmpty()) {
            $firstConflict = $conflicts->first();
            $message .= " Note: overlaps with {$firstConflict->course?->code} ({$firstConflict->formatted_time_window}).";
        }

        return redirect()
            ->route('timetable.index')
            ->with('status', $message);
    }

    public function destroy(Request $request, ClassSchedule $classSchedule): RedirectResponse
    {
        abort_unless($classSchedule->user_id === $request->user()->id, 403);

        $classSchedule->load('course');
        $label = $classSchedule->course?->code ?? 'Class slot';
        $classSchedule->delete();

        return redirect()
            ->route('timetable.index')
            ->with('status', "Removed {$label} from your weekly timetable.");
    }
}
