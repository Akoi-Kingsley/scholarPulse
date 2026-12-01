<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicProfileController extends Controller
{
    /**
     * Display a read-only Public Student Profile.
     * STRICT PRIVACY: NEVER exposes grading_system, target_score, academic_terms, or courses (CGPA/CWA).
     */
    public function show(Request $request, User $user): View|JsonResponse
    {
        $verifiedSolutionsCount = $user->discussionReplies()
            ->where('is_verified_solution', true)
            ->count();

        $uploadedMaterialsCount = $user->sharedMaterials()->count();
        $discussionsCount = $user->discussions()->count();

        $publicProgress = null;
        if ($user->share_progress_with_peers) {
            $plansCount = $user->studyPlans()->count();
            $avgMastery = $plansCount > 0 ? (int) round((float) $user->studyPlans()->avg('progress_percent')) : 0;
            $hoursStudied = round(((int) $user->studySessions()->sum('duration_minutes')) / 60, 1);

            $publicProgress = [
                'study_plans_count' => $plansCount,
                'average_mastery_percent' => $avgMastery,
                'total_hours_studied' => $hoursStudied,
            ];
        }

        $profile = [
            'id' => $user->id,
            'name' => $user->name,
            'initials' => $user->initials,
            'avatar_url' => $user->avatar_url,
            'institution' => $user->institution ?: 'University Student',
            'program_of_study' => $user->program_of_study,
            'level' => $user->show_level_publicly ? $user->current_level : null,
            'show_level_publicly' => (bool) $user->show_level_publicly,
            'bio' => $user->bio,
            'study_streak_days' => $user->active_streak_days,
            'verified_solutions_count' => $verifiedSolutionsCount,
            'uploaded_materials_count' => $uploadedMaterialsCount,
            'discussions_count' => $discussionsCount,
            'public_progress' => $publicProgress,
            'joined_label' => $user->created_at?->format('M Y') ?? 'Member',
            'profile_url' => route('students.show', $user),
        ];

        if ($request->expectsJson()) {
            return response()->json(['student' => $profile]);
        }

        $recentDiscussions = $user->discussions()
            ->withCount('replies')
            ->latest()
            ->take(5)
            ->get();

        $recentMaterials = $user->sharedMaterials()
            ->latest()
            ->take(5)
            ->get();

        return view('students.show', [
            'student' => $profile,
            'recentDiscussions' => $recentDiscussions,
            'recentMaterials' => $recentMaterials,
        ]);
    }
}
