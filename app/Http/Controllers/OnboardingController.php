<?php

namespace App\Http\Controllers;

use App\Http\Requests\OnboardingRequest;
use App\Services\AvatarService;
use App\Services\GradeCalculationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OnboardingController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if ($request->user()->onboarding_completed) {
            return redirect()->route('dashboard');
        }

        return view('onboarding.show', [
            'user' => $request->user(),
            'universityPresets' => GradeCalculationService::presets(),
        ]);
    }

    public function store(
        OnboardingRequest $request,
        AvatarService $avatarService,
        GradeCalculationService $gradeService
    ): RedirectResponse {
        $user = $request->user();
        $validated = $request->validated();

        if ($request->hasFile('avatar')) {
            $user->avatar_path = $avatarService->upload($user, $request->file('avatar'));
        }

        $presetKey = $validated['university_preset'] ?? 'ucc';
        $preset = $gradeService->getPreset($presetKey, $validated['grading_system'] ?? null);

        $user->university_preset = $presetKey;
        $user->institution = $validated['institution'];
        $user->program_of_study = $validated['program_of_study'];
        $user->grading_system = $presetKey === 'custom'
            ? ($validated['grading_system'] ?? 'cgpa')
            : $preset['grading_system'];
        $user->current_level = (int) $validated['current_level'];
        $user->target_score = isset($validated['target_score']) && $validated['target_score'] !== ''
            ? round((float) $validated['target_score'], 2)
            : null;
        $user->prior_credits = isset($validated['prior_credits']) && $validated['prior_credits'] !== ''
            ? (int) $validated['prior_credits']
            : null;
        $user->prior_cumulative_score = isset($validated['prior_cumulative_score']) && $validated['prior_cumulative_score'] !== ''
            ? round((float) $validated['prior_cumulative_score'], 2)
            : null;
        $user->level_100_gpa = isset($validated['level_100_gpa']) && $validated['level_100_gpa'] !== ''
            ? round((float) $validated['level_100_gpa'], 2)
            : null;
        $user->level_100_credits = isset($validated['level_100_credits']) && $validated['level_100_credits'] !== ''
            ? (int) $validated['level_100_credits']
            : null;
        $user->level_200_gpa = isset($validated['level_200_gpa']) && $validated['level_200_gpa'] !== ''
            ? round((float) $validated['level_200_gpa'], 2)
            : null;
        $user->level_200_credits = isset($validated['level_200_credits']) && $validated['level_200_credits'] !== ''
            ? (int) $validated['level_200_credits']
            : null;
        $user->onboarding_completed = true;
        $user->save();

        if ($request->boolean('create_initial_term') && $user->academicTerms()->doesntExist()) {
            $currentYear = (int) date('Y');
            $academicYear = ! empty($validated['academic_year'])
                ? $validated['academic_year']
                : "{$currentYear}/".($currentYear + 1);

            $user->academicTerms()->create([
                'level' => $user->current_level,
                'semester' => (int) ($validated['semester'] ?? 1),
                'academic_year' => $academicYear,
                'is_current' => true,
            ]);
        }

        return redirect()
            ->route('dashboard')
            ->with('status', "Welcome to ScholarPulse! Configured with {$preset['badge']}.");
    }
}
