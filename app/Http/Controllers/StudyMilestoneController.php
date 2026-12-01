<?php

namespace App\Http\Controllers;

use App\Models\StudyMilestone;
use App\Models\StudyPlan;
use App\Services\StudyAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class StudyMilestoneController extends Controller
{
    public function __construct(
        protected StudyAnalyticsService $analyticsService
    ) {}

    public function toggle(Request $request, StudyMilestone $studyMilestone): JsonResponse|RedirectResponse
    {
        $studyMilestone->load('studyPlan.course');
        abort_unless($studyMilestone->studyPlan->user_id === $request->user()->id, 403);

        $nextState = $request->has('is_completed')
            ? $request->boolean('is_completed')
            : ! $studyMilestone->is_completed;

        $studyMilestone->update([
            'is_completed' => $nextState,
            'is_catchup' => $nextState ? false : $studyMilestone->is_catchup,
            'completed_at' => $nextState ? now() : null,
        ]);

        if ($nextState) {
            $request->user()->recordStudyActivity();
        }

        $plan = $studyMilestone->studyPlan;
        $progressPercent = $plan->recalculateProgress();
        $plan->load('milestones');
        $risk = $this->analyticsService->evaluateAcademicRisk($plan);

        if ($request->expectsJson()) {
            return response()->json([
                'milestone' => [
                    'id' => $studyMilestone->id,
                    'is_completed' => $studyMilestone->is_completed,
                    'completed_at' => $studyMilestone->completed_at?->toIso8601String(),
                ],
                'progress_percent' => $progressPercent,
                'completed_count' => $plan->milestones->where('is_completed', true)->count(),
                'total_count' => $plan->milestones->count(),
                'risk' => $risk,
            ]);
        }

        return redirect()->route('study-plans.show', $plan);
    }

    public function store(Request $request, StudyPlan $studyPlan): JsonResponse|RedirectResponse
    {
        abort_unless($studyPlan->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'week_number' => ['required', 'integer', 'min:1', 'max:20'],
            'topic_title' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $nextOrder = ((int) $studyPlan->milestones()->max('sort_order')) + 1;

        $milestone = $studyPlan->milestones()->create([
            'week_number' => (int) $validated['week_number'],
            'topic_title' => trim($validated['topic_title']),
            'notes' => isset($validated['notes']) && trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null,
            'is_completed' => false,
            'minutes_logged' => 0,
            'sort_order' => $nextOrder,
        ]);

        $progressPercent = $studyPlan->recalculateProgress();

        if ($request->expectsJson()) {
            return response()->json([
                'milestone' => $milestone,
                'progress_percent' => $progressPercent,
            ], 201);
        }

        return redirect()
            ->route('study-plans.show', $studyPlan)
            ->with('status', "Added milestone for Week {$milestone->week_number}.");
    }

    public function update(Request $request, StudyMilestone $studyMilestone): JsonResponse|RedirectResponse
    {
        $studyMilestone->load('studyPlan');
        abort_unless($studyMilestone->studyPlan->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'week_number' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],
            'topic_title' => ['sometimes', 'required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $studyMilestone->fill([
            'week_number' => isset($validated['week_number']) ? (int) $validated['week_number'] : $studyMilestone->week_number,
            'topic_title' => isset($validated['topic_title']) ? trim($validated['topic_title']) : $studyMilestone->topic_title,
            'notes' => array_key_exists('notes', $validated)
                ? (trim((string) $validated['notes']) !== '' ? trim((string) $validated['notes']) : null)
                : $studyMilestone->notes,
        ]);
        $studyMilestone->save();

        if ($request->expectsJson()) {
            return response()->json([
                'milestone' => $studyMilestone,
            ]);
        }

        return redirect()
            ->route('study-plans.show', $studyMilestone->studyPlan)
            ->with('status', 'Milestone updated.');
    }

    public function destroy(Request $request, StudyMilestone $studyMilestone): JsonResponse|RedirectResponse
    {
        $studyMilestone->load('studyPlan.course');
        abort_unless($studyMilestone->studyPlan->user_id === $request->user()->id, 403);

        $plan = $studyMilestone->studyPlan;
        $studyMilestone->delete();

        $progressPercent = $plan->recalculateProgress();
        $plan->load('milestones');
        $risk = $this->analyticsService->evaluateAcademicRisk($plan);

        if ($request->expectsJson()) {
            return response()->json([
                'progress_percent' => $progressPercent,
                'completed_count' => $plan->milestones->where('is_completed', true)->count(),
                'total_count' => $plan->milestones->count(),
                'risk' => $risk,
            ]);
        }

        return redirect()
            ->route('study-plans.show', $plan)
            ->with('status', 'Milestone deleted.');
    }

    /**
     * Toggle a milestone in/out of the Weekend Catch-Up Queue with an optional target date.
     */
    public function toggleCatchup(Request $request, StudyMilestone $studyMilestone): JsonResponse|RedirectResponse
    {
        $studyMilestone->load('studyPlan.course');
        abort_unless($studyMilestone->studyPlan->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'is_catchup' => ['nullable', 'boolean'],
            'catchup_target_date' => ['nullable', 'date'],
        ]);

        $nextCatchup = $request->has('is_catchup')
            ? $request->boolean('is_catchup')
            : ! $studyMilestone->is_catchup;

        $targetDate = $nextCatchup
            ? ($validated['catchup_target_date'] ?? $studyMilestone->catchup_target_date?->toDateString() ?? now()->next(\Carbon\Carbon::SATURDAY)->toDateString())
            : null;

        $studyMilestone->update([
            'is_catchup' => $nextCatchup,
            'catchup_target_date' => $targetDate,
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'milestone' => [
                    'id' => $studyMilestone->id,
                    'is_catchup' => (bool) $studyMilestone->is_catchup,
                    'catchup_target_date' => $studyMilestone->catchup_target_date?->toDateString(),
                    'catchup_date_label' => $studyMilestone->catchup_target_date?->format('D, M j'),
                ],
            ]);
        }

        return redirect()->back()->with('status', $nextCatchup ? 'Moved to Weekend Catch-Up Queue.' : 'Removed from Catch-Up Queue.');
    }

    /**
     * Mark a Weekend Catch-Up Queue milestone cleared (is_completed = true, is_catchup = false).
     */
    public function clearCatchup(Request $request, StudyMilestone $studyMilestone): JsonResponse|RedirectResponse
    {
        $studyMilestone->load('studyPlan.course');
        abort_unless($studyMilestone->studyPlan->user_id === $request->user()->id, 403);

        $studyMilestone->update([
            'is_completed' => true,
            'is_catchup' => false,
            'catchup_target_date' => null,
            'completed_at' => now(),
        ]);

        $request->user()->recordStudyActivity();

        $plan = $studyMilestone->studyPlan;
        $progressPercent = $plan->recalculateProgress();
        $plan->load('milestones');

        if ($request->expectsJson()) {
            return response()->json([
                'cleared' => true,
                'milestone_id' => $studyMilestone->id,
                'plan_id' => $plan->id,
                'progress_percent' => $progressPercent,
                'completed_count' => $plan->milestones->where('is_completed', true)->count(),
                'total_count' => $plan->milestones->count(),
            ]);
        }

        return redirect()->back()->with('status', 'Catch-up topic cleared and marked complete!');
    }
}
