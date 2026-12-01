<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreAcademicTermRequest;
use App\Http\Requests\StoreCourseRequest;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\CourseResource;
use App\Services\CourseResourceFetcherService;
use App\Services\GradeCalculationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AcademicRecordController extends Controller
{
    public function __construct(
        protected GradeCalculationService $gradeService,
        protected CourseResourceFetcherService $resourceFetcher
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $summary = $this->gradeService->buildAcademicSummary($user, includeSimulated: false);

        $failedCourses = Course::query()
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->where(function ($q) {
                $q->whereIn('grade', ['E', 'F'])->orWhere('grade_point', 0);
            })
            ->with('academicTerm')
            ->orderBy('code')
            ->get();

        $simulatorTerms = $summary['terms']->map(function (AcademicTerm $term) {
            return [
                'id' => $term->id,
                'level' => $term->level,
                'semester' => $term->semester,
                'semester_label' => $term->semester_label,
                'academic_year' => $term->academic_year,
                'is_current' => $term->is_current,
                'label' => $term->full_label,
                'courses' => $term->courses->map(function (Course $course) {
                    return [
                        'id' => $course->id,
                        'term_id' => $course->academic_term_id,
                        'code' => $course->code,
                        'title' => $course->title,
                        'credit_hours' => $course->credit_hours,
                        'ca_weight' => $course->ca_weight,
                        'ca_max' => (int) ($course->ca_max ?: $course->ca_weight ?: 40),
                        'ca_score' => $course->ca_score,
                        'exam_score' => $course->exam_score,
                        'total_score' => $course->total_score,
                        'grade' => $course->grade,
                        'grade_point' => $course->grade_point,
                        'is_simulated' => $course->is_simulated,
                        'is_retake' => (bool) ($course->is_retake || $course->is_resit),
                        'is_resit' => (bool) ($course->is_resit || $course->is_retake),
                        'replaces_course_id' => $course->replaces_course_id,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        $preset = $summary['preset'];
        $requestedLevel = $request->query('level');
        $defaultLevel = ($requestedLevel !== null && is_numeric($requestedLevel))
            ? (int) $requestedLevel
            : (int) ($user->current_level ?: 100);

        return view('academics.index', [
            'user' => $user,
            'summary' => $summary,
            'failedCourses' => $failedCourses,
            'preset' => $preset,
            'defaultLevel' => $defaultLevel,
            'simulatorPayload' => [
                'preset' => $preset,
                'grading_system' => $summary['grading_system'],
                'current_level' => (int) ($user->current_level ?: 100),
                'default_level' => $defaultLevel,
                'prior_baseline' => $summary['prior_baseline'],
                'target_score' => $user->target_score !== null ? (float) $user->target_score : (float) $preset['suggested_target'],
                'terms' => $simulatorTerms,
                'commit_scenario_url' => route('academics.simulator.commit-scenario'),
                'csrf' => csrf_token(),
            ],
        ]);
    }

    public function storeTerm(StoreAcademicTermRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $isCurrent = $request->boolean('is_current');

        if ($isCurrent) {
            $user->academicTerms()->update(['is_current' => false]);
        }

        $term = $user->academicTerms()->create([
            'level' => (int) $validated['level'],
            'semester' => (int) $validated['semester'],
            'academic_year' => $validated['academic_year'],
            'is_current' => $isCurrent || $user->academicTerms()->doesntExist(),
        ]);

        return redirect()
            ->route('academics.index', ['term' => $term->id])
            ->with('status', "Added {$term->full_label}.");
    }

    public function updateTerm(StoreAcademicTermRequest $request, AcademicTerm $academicTerm): RedirectResponse
    {
        abort_unless($academicTerm->user_id === $request->user()->id, 403);

        $validated = $request->validated();
        $isCurrent = $request->boolean('is_current');

        if ($isCurrent) {
            $request->user()->academicTerms()
                ->where('id', '!=', $academicTerm->id)
                ->update(['is_current' => false]);
        }

        $academicTerm->update([
            'level' => (int) $validated['level'],
            'semester' => (int) $validated['semester'],
            'academic_year' => $validated['academic_year'],
            'is_current' => $isCurrent,
        ]);

        return redirect()
            ->route('academics.index')
            ->with('status', "Updated {$academicTerm->full_label}.");
    }

    public function setCurrentTerm(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        abort_unless($academicTerm->user_id === $request->user()->id, 403);

        $request->user()->academicTerms()->update(['is_current' => false]);
        $academicTerm->update(['is_current' => true]);

        return redirect()
            ->route('academics.index')
            ->with('status', "{$academicTerm->full_label} is now your active semester.");
    }

    public function destroyTerm(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        abort_unless($academicTerm->user_id === $request->user()->id, 403);

        $label = $academicTerm->full_label;
        $academicTerm->delete();

        return redirect()
            ->route('academics.index')
            ->with('status', "Deleted {$label} and its courses.");
    }

    public function storeCourse(StoreCourseRequest $request, AcademicTerm $academicTerm): RedirectResponse
    {
        abort_unless($academicTerm->user_id === $request->user()->id, 403);

        $validated = $request->validated();
        $replacesId = $this->resolveOwnedReplacementId($request->user()->id, $validated['replaces_course_id'] ?? null);

        $presetKey = $request->user()->university_preset ?: 'ucc';

        $scores = $this->gradeService->resolveCourseScores(
            (int) $validated['ca_weight'],
            isset($validated['ca_score']) && $validated['ca_score'] !== '' ? (float) $validated['ca_score'] : null,
            isset($validated['exam_score']) && $validated['exam_score'] !== '' ? (float) $validated['exam_score'] : null,
            isset($validated['total_score']) && $validated['total_score'] !== '' ? (float) $validated['total_score'] : null,
            $validated['grade'] ?? null,
            $presetKey
        );

        $isRetake = $request->boolean('is_retake') || $request->boolean('is_resit') || $replacesId !== null;
        $caWeight = (int) $validated['ca_weight'];

        $normalizedCode = CourseResourceFetcherService::normalizeCourseCode($validated['code']);

        $course = $academicTerm->courses()->create([
            'code' => $normalizedCode,
            'title' => trim($validated['title']),
            'credit_hours' => (int) $validated['credit_hours'],
            'ca_weight' => $caWeight,
            'ca_max' => $caWeight,
            'ca_score' => $scores['ca_score'],
            'exam_score' => $scores['exam_score'],
            'total_score' => $scores['total_score'],
            'grade' => $scores['grade'],
            'grade_point' => $scores['grade_point'],
            'is_simulated' => $request->boolean('is_simulated'),
            'is_retake' => $isRetake,
            'is_resit' => $isRetake,
            'replaces_course_id' => $isRetake ? $replacesId : null,
        ]);

        return redirect()
            ->route('academics.index')
            ->with('status', "Added {$course->code} ({$course->title}) and synced course textbooks & YouTube lectures.");
    }

    /**
     * Bulk add 1–10 semester courses in one pass (CourseObserver auto-fetches textbooks & YouTube videos for each).
     */
    public function bulkStoreCourses(Request $request, AcademicTerm $academicTerm): RedirectResponse
    {
        abort_unless($academicTerm->user_id === $request->user()->id, 403);

        $rawCourses = collect($request->input('courses', []))
            ->filter(fn ($row) => is_array($row) && trim((string) ($row['code'] ?? '')) !== '' && trim((string) ($row['title'] ?? '')) !== '')
            ->values()
            ->all();

        $request->merge(['courses' => $rawCourses]);

        $validated = $request->validate([
            'courses' => ['required', 'array', 'min:1', 'max:10'],
            'courses.*.code' => ['required', 'string', 'max:24'],
            'courses.*.title' => ['required', 'string', 'max:255'],
            'courses.*.credit_hours' => ['required', 'integer', 'min:1', 'max:12'],
            'courses.*.ca_weight' => ['nullable', 'integer', Rule::in([30, 40])],
        ]);

        $createdCount = 0;
        foreach ($validated['courses'] as $row) {
            $academicTerm->courses()->create([
                'code' => CourseResourceFetcherService::normalizeCourseCode($row['code']),
                'title' => trim($row['title']),
                'credit_hours' => (int) $row['credit_hours'],
                'ca_weight' => (int) ($row['ca_weight'] ?? 40),
                'ca_score' => null,
                'exam_score' => null,
                'total_score' => null,
                'grade' => null,
                'grade_point' => null,
                'is_simulated' => false,
                'is_retake' => false,
            ]);
            $createdCount++;
        }

        return redirect()
            ->route('academics.index')
            ->with('status', "Added {$createdCount} semester courses to {$academicTerm->full_label} and auto-fetched open textbooks & YouTube lectures.");
    }

    public function updateCourse(StoreCourseRequest $request, Course $course): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $course->load('academicTerm');
        abort_unless($course->academicTerm->user_id === $request->user()->id, 403);

        $validated = $request->validated();
        $replacesId = $this->resolveOwnedReplacementId($request->user()->id, $validated['replaces_course_id'] ?? null, $course->id);

        $presetKey = $request->user()->university_preset ?: 'ucc';

        $scores = $this->gradeService->resolveCourseScores(
            (int) $validated['ca_weight'],
            isset($validated['ca_score']) && $validated['ca_score'] !== '' ? (float) $validated['ca_score'] : null,
            isset($validated['exam_score']) && $validated['exam_score'] !== '' ? (float) $validated['exam_score'] : null,
            isset($validated['total_score']) && $validated['total_score'] !== '' ? (float) $validated['total_score'] : null,
            $validated['grade'] ?? null,
            $presetKey
        );

        $isRetake = $request->boolean('is_retake') || $request->boolean('is_resit') || $replacesId !== null;
        $caWeight = (int) $validated['ca_weight'];

        $course->update([
            'code' => strtoupper(trim($validated['code'])),
            'title' => trim($validated['title']),
            'credit_hours' => (int) $validated['credit_hours'],
            'ca_weight' => $caWeight,
            'ca_max' => $caWeight,
            'ca_score' => $scores['ca_score'],
            'exam_score' => $scores['exam_score'],
            'total_score' => $scores['total_score'],
            'grade' => $scores['grade'],
            'grade_point' => $scores['grade_point'],
            'is_simulated' => $request->boolean('is_simulated', $course->is_simulated),
            'is_retake' => $isRetake,
            'is_resit' => $isRetake,
            'replaces_course_id' => $isRetake ? $replacesId : null,
        ]);

        if ($request->expectsJson()) {
            $summary = $this->gradeService->buildAcademicSummary($request->user(), includeSimulated: false);

            return response()->json([
                'saved' => true,
                'course' => $course->fresh(),
                'primary_score' => $summary['primary_score'],
                'classification' => $summary['classification'],
            ]);
        }

        return redirect()
            ->route('academics.index')
            ->with('status', "Updated {$course->code}.");
    }

    /**
     * Silent AJAX auto-save for inline official grade / score updates on /academics.
     */
    public function quickUpdateGrade(Request $request, Course $course): \Illuminate\Http\JsonResponse
    {
        $course->load('academicTerm');
        abort_unless($course->academicTerm->user_id === $request->user()->id, 403);

        $validated = $request->validate([
            'grade' => ['nullable', 'string', Rule::in(['A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'IC', 'I'])],
            'total_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        $presetKey = $request->user()->university_preset ?: 'ucc';
        $grade = isset($validated['grade']) && $validated['grade'] !== '' ? $validated['grade'] : null;
        $totalScore = array_key_exists('total_score', $validated) && $validated['total_score'] !== null && $validated['total_score'] !== ''
            ? (float) $validated['total_score']
            : null;

        if ($grade === null && $totalScore === null) {
            $course->update([
                'total_score' => null,
                'grade' => null,
                'grade_point' => null,
                'is_simulated' => false,
            ]);
        } else {
            $scores = $this->gradeService->resolveCourseScores(
                (int) $course->ca_weight,
                null,
                null,
                $totalScore,
                $grade,
                $presetKey
            );

            $course->update([
                'total_score' => $scores['total_score'],
                'grade' => $scores['grade'],
                'grade_point' => $scores['grade_point'],
                'is_simulated' => false,
            ]);
        }

        $summary = $this->gradeService->buildAcademicSummary($request->user(), includeSimulated: false);

        return response()->json([
            'saved' => true,
            'course' => [
                'id' => $course->id,
                'grade' => $course->grade,
                'grade_point' => $course->grade_point,
                'total_score' => $course->total_score,
            ],
            'primary_score' => $summary['primary_score'],
            'classification' => $summary['classification'],
        ]);
    }

    public function destroyCourse(Request $request, Course $course): RedirectResponse
    {
        $course->load('academicTerm');
        abort_unless($course->academicTerm->user_id === $request->user()->id, 403);

        $code = $course->code;
        $course->delete();

        return redirect()
            ->route('academics.index')
            ->with('status', "Removed {$code}.");
    }

    public function commitSimulation(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'academic_term_id' => ['required', 'integer', 'exists:academic_terms,id'],
            'code' => ['required', 'string', 'max:24'],
            'title' => ['required', 'string', 'max:255'],
            'credit_hours' => ['required', 'integer', 'min:1', 'max:12'],
            'ca_weight' => ['required', 'integer', 'in:30,40'],
            'total_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'grade' => ['nullable', 'string', Rule::in(['A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'IC', 'I'])],
            'is_retake' => ['nullable', 'boolean'],
            'replaces_course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'commit_as_official' => ['nullable', 'boolean'],
        ]);

        $term = AcademicTerm::where('id', $validated['academic_term_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $replacesId = $this->resolveOwnedReplacementId($request->user()->id, $validated['replaces_course_id'] ?? null);

        $presetKey = $request->user()->university_preset ?: 'ucc';

        $scores = $this->gradeService->resolveCourseScores(
            (int) $validated['ca_weight'],
            null,
            null,
            isset($validated['total_score']) && $validated['total_score'] !== '' ? (float) $validated['total_score'] : null,
            $validated['grade'] ?? null,
            $presetKey
        );

        $isOfficial = $request->boolean('commit_as_official', true);
        $isRetake = $request->boolean('is_retake') || $replacesId !== null;

        $course = $term->courses()->create([
            'code' => strtoupper(trim($validated['code'])),
            'title' => trim($validated['title']),
            'credit_hours' => (int) $validated['credit_hours'],
            'ca_weight' => (int) $validated['ca_weight'],
            'ca_score' => null,
            'exam_score' => null,
            'total_score' => $scores['total_score'],
            'grade' => $scores['grade'],
            'grade_point' => $scores['grade_point'],
            'is_simulated' => ! $isOfficial,
            'is_retake' => $isRetake,
            'replaces_course_id' => $isRetake ? $replacesId : null,
        ]);

        return redirect()
            ->route('academics.index')
            ->with('status', "Committed {$course->code} ({$course->grade}) to {$term->full_label}.");
    }

    /**
     * Save an entire What-If Scenario (updated existing/pending courses + new hypothetical courses) as official grades.
     */
    public function commitScenario(Request $request): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'updates' => ['nullable', 'array'],
            'updates.*.course_id' => ['required', 'integer', 'exists:courses,id'],
            'updates.*.grade' => ['nullable', 'string', Rule::in(['A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'IC', 'I'])],
            'updates.*.total_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'updates.*.is_retake' => ['nullable', 'boolean'],

            'new_courses' => ['nullable', 'array'],
            'new_courses.*.academic_term_id' => ['required', 'integer', 'exists:academic_terms,id'],
            'new_courses.*.code' => ['required', 'string', 'max:24'],
            'new_courses.*.title' => ['required', 'string', 'max:255'],
            'new_courses.*.credit_hours' => ['required', 'integer', 'min:1', 'max:12'],
            'new_courses.*.grade' => ['nullable', 'string', Rule::in(['A', 'B+', 'B', 'C+', 'C', 'D+', 'D', 'E', 'F', 'IC', 'I'])],
            'new_courses.*.total_score' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'new_courses.*.is_retake' => ['nullable', 'boolean'],
            'new_courses.*.replaces_course_id' => ['nullable', 'integer', 'exists:courses,id'],
        ]);

        $user = $request->user();
        $presetKey = $user->university_preset ?: 'ucc';
        $updatedCount = 0;
        $createdCount = 0;

        DB::transaction(function () use ($validated, $user, $presetKey, &$updatedCount, &$createdCount) {
            foreach ($validated['updates'] ?? [] as $item) {
                $course = Course::whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
                    ->find($item['course_id']);

                if (! $course) {
                    continue;
                }

                $scores = $this->gradeService->resolveCourseScores(
                    $course->ca_weight,
                    $course->ca_score,
                    null,
                    isset($item['total_score']) && $item['total_score'] !== '' ? (float) $item['total_score'] : null,
                    $item['grade'] ?? null,
                    $presetKey
                );

                $course->update([
                    'total_score' => $scores['total_score'],
                    'grade' => $scores['grade'],
                    'grade_point' => $scores['grade_point'],
                    'is_simulated' => false,
                    'is_retake' => array_key_exists('is_retake', $item) ? (bool) $item['is_retake'] : $course->is_retake,
                ]);
                $updatedCount++;
            }

            foreach ($validated['new_courses'] ?? [] as $item) {
                $term = AcademicTerm::where('user_id', $user->id)->find($item['academic_term_id']);
                if (! $term) {
                    continue;
                }

                $replacesId = $this->resolveOwnedReplacementId($user->id, $item['replaces_course_id'] ?? null);
                $isRetake = ! empty($item['is_retake']) || $replacesId !== null;

                $scores = $this->gradeService->resolveCourseScores(
                    40,
                    null,
                    null,
                    isset($item['total_score']) && $item['total_score'] !== '' ? (float) $item['total_score'] : null,
                    $item['grade'] ?? null,
                    $presetKey
                );

                $term->courses()->create([
                    'code' => strtoupper(trim($item['code'])),
                    'title' => trim($item['title']),
                    'credit_hours' => (int) $item['credit_hours'],
                    'ca_weight' => 40,
                    'ca_score' => null,
                    'exam_score' => null,
                    'total_score' => $scores['total_score'],
                    'grade' => $scores['grade'],
                    'grade_point' => $scores['grade_point'],
                    'is_simulated' => false,
                    'is_retake' => $isRetake,
                    'replaces_course_id' => $isRetake ? $replacesId : null,
                ]);
                $createdCount++;
            }
        });

        $message = "Saved scenario as official grades ({$updatedCount} updated, {$createdCount} added).";

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'updated_count' => $updatedCount,
                'created_count' => $createdCount,
                'redirect' => route('academics.index'),
            ]);
        }

        return redirect()
            ->route('academics.index')
            ->with('status', $message);
    }

    /**
     * Save or update the student's prior academic baseline (quick prior CGPA/CWA + optional Level 100/200 breakdown).
     */
    public function savePriorBaseline(Request $request): RedirectResponse
    {
        $user = $request->user();
        $preset = $this->gradeService->getPresetForUser($user);
        $maxScore = (float) $preset['scale_max'];

        $validated = $request->validate([
            'prior_credits' => ['nullable', 'integer', 'min:0', 'max:400'],
            'prior_cumulative_score' => ['nullable', 'numeric', 'min:0', "max:{$maxScore}"],
            'level_100_gpa' => ['nullable', 'numeric', 'min:0', "max:{$maxScore}"],
            'level_100_credits' => ['nullable', 'integer', 'min:0', 'max:100'],
            'level_200_gpa' => ['nullable', 'numeric', 'min:0', "max:{$maxScore}"],
            'level_200_credits' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $user->update([
            'prior_credits' => isset($validated['prior_credits']) && $validated['prior_credits'] !== ''
                ? (int) $validated['prior_credits']
                : null,
            'prior_cumulative_score' => isset($validated['prior_cumulative_score']) && $validated['prior_cumulative_score'] !== ''
                ? round((float) $validated['prior_cumulative_score'], 2)
                : null,
            'level_100_gpa' => isset($validated['level_100_gpa']) && $validated['level_100_gpa'] !== ''
                ? round((float) $validated['level_100_gpa'], 2)
                : null,
            'level_100_credits' => isset($validated['level_100_credits']) && $validated['level_100_credits'] !== ''
                ? (int) $validated['level_100_credits']
                : null,
            'level_200_gpa' => isset($validated['level_200_gpa']) && $validated['level_200_gpa'] !== ''
                ? round((float) $validated['level_200_gpa'], 2)
                : null,
            'level_200_credits' => isset($validated['level_200_credits']) && $validated['level_200_credits'] !== ''
                ? (int) $validated['level_200_credits']
                : null,
        ]);

        return redirect()
            ->route('academics.index')
            ->with('status', 'Saved prior academic results.');
    }

    /**
     * Bulk paste an entire past or current semester's courses (Code | Title | Credits | Grade) in one click.
     */
    public function bulkPasteResults(Request $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'level' => ['required', 'integer', Rule::in([100, 200, 300, 400, 500, 600])],
            'semester' => ['required', 'integer', Rule::in([1, 2, 3])],
            'academic_year' => ['nullable', 'string', 'max:32'],
            'pasted_lines' => ['required', 'string', 'max:12000'],
        ]);

        $level = (int) $validated['level'];
        $semester = (int) $validated['semester'];
        $currentYear = (int) date('Y');
        $defaultAcademicYear = trim((string) ($validated['academic_year'] ?? '')) ?: "{$currentYear}/".($currentYear + 1);
        $presetKey = $user->university_preset ?: 'ucc';

        $parsedRows = [];
        $lines = preg_split('/\r\n|\r|\n/', (string) $validated['pasted_lines']) ?: [];

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            if (str_contains($line, '|')) {
                $parts = array_map('trim', explode('|', $line));
            } elseif (str_contains($line, "\t")) {
                $parts = array_map('trim', explode("\t", $line));
            } else {
                $parts = array_map('trim', str_getcsv($line));
            }

            if (count($parts) < 3) {
                continue;
            }

            $code = CourseResourceFetcherService::normalizeCourseCode((string) ($parts[0] ?? ''));
            $title = trim((string) ($parts[1] ?? ''));
            $creditsRaw = trim((string) ($parts[2] ?? ''));
            $gradeOrScoreRaw = trim((string) ($parts[3] ?? ''));

            // Skip header rows like "Course Code | Title | Credits | Grade"
            if (
                $code === ''
                || $title === ''
                || ! is_numeric($creditsRaw)
                || str_contains(strtolower($parts[0]), 'code')
            ) {
                continue;
            }

            $credits = max(1, min(12, (int) round((float) $creditsRaw)));
            $directGrade = null;
            $manualScore = null;

            if ($gradeOrScoreRaw !== '') {
                if (is_numeric($gradeOrScoreRaw)) {
                    $manualScore = max(0.0, min(100.0, (float) $gradeOrScoreRaw));
                } else {
                    $directGrade = strtoupper(trim($gradeOrScoreRaw));
                }
            }

            $parsedRows[] = [
                'code' => mb_substr($code, 0, 24),
                'title' => mb_substr($title, 0, 255),
                'credit_hours' => $credits,
                'direct_grade' => $directGrade,
                'manual_score' => $manualScore,
            ];
        }

        if (empty($parsedRows)) {
            return redirect()
                ->back()
                ->withErrors(['pasted_lines' => 'No valid course lines found. Use format: CSC 101 | Intro to Computing | 3 | A'])
                ->withInput();
        }

        $term = $user->academicTerms()
            ->where('level', $level)
            ->where('semester', $semester)
            ->first();

        if (! $term) {
            $term = $user->academicTerms()->create([
                'level' => $level,
                'semester' => $semester,
                'academic_year' => $defaultAcademicYear,
                'is_current' => $user->academicTerms()->doesntExist(),
            ]);
        }

        $importedCount = 0;

        Course::withoutEvents(function () use ($term, $parsedRows, $presetKey, &$importedCount) {
            foreach ($parsedRows as $row) {
                $scores = $this->gradeService->resolveCourseScores(
                    40,
                    null,
                    null,
                    $row['manual_score'],
                    $row['direct_grade'],
                    $presetKey
                );

                $term->courses()->create([
                    'code' => $row['code'],
                    'title' => $row['title'],
                    'credit_hours' => $row['credit_hours'],
                    'ca_weight' => 40,
                    'ca_score' => null,
                    'exam_score' => null,
                    'total_score' => $scores['total_score'],
                    'grade' => $scores['grade'],
                    'grade_point' => $scores['grade_point'],
                    'is_simulated' => false,
                    'is_retake' => false,
                ]);
                $importedCount++;
            }
        });

        return redirect()
            ->route('academics.index', ['level' => $term->level])
            ->with('status', "Imported {$importedCount} courses into {$term->full_label}.");
    }

    /**
     * 1-Click "Start New Semester" Rollover:
     * Archives the current active semester into cumulative history and opens a fresh empty semester.
     */
    public function startNewSemester(Request $request): RedirectResponse
    {
        $user = $request->user();
        $activeTerm = $user->academicTerms()->where('is_current', true)->first()
            ?? $user->academicTerms()->orderByDesc('level')->orderByDesc('semester')->first();

        $currentYear = (int) date('Y');

        if (! $activeTerm) {
            $nextLevel = max(100, (int) ($user->current_level ?: 100));
            $nextSemester = 1;
            $nextAcademicYear = "{$currentYear}/".($currentYear + 1);
        } elseif ($activeTerm->semester === 1) {
            $nextLevel = (int) $activeTerm->level;
            $nextSemester = 2;
            $nextAcademicYear = (string) $activeTerm->academic_year;
        } else {
            $nextLevel = min(700, (int) $activeTerm->level + 100);
            $nextSemester = 1;
            if (preg_match('/^(\d{4})\/(\d{4})$/', (string) $activeTerm->academic_year, $m)) {
                $nextAcademicYear = ((int) $m[1] + 1).'/'.((int) $m[2] + 1);
            } else {
                $nextAcademicYear = "{$currentYear}/".($currentYear + 1);
            }
        }

        $user->academicTerms()->update(['is_current' => false]);

        $nextTerm = $user->academicTerms()
            ->where('level', $nextLevel)
            ->where('semester', $nextSemester)
            ->first();

        if ($nextTerm) {
            $nextTerm->update(['is_current' => true]);
        } else {
            $nextTerm = $user->academicTerms()->create([
                'level' => $nextLevel,
                'semester' => $nextSemester,
                'academic_year' => $nextAcademicYear,
                'is_current' => true,
            ]);
        }

        if ($nextLevel > (int) ($user->current_level ?: 100)) {
            $user->update(['current_level' => $nextLevel]);
        }

        return redirect()
            ->route('academics.index', ['level' => $nextTerm->level])
            ->with('status', "Started {$nextTerm->full_label}. Previous semester archived in cumulative history.");
    }

    protected function resolveOwnedReplacementId(int $userId, mixed $candidateId, ?int $excludeCourseId = null): ?int
    {
        if (! $candidateId) {
            return null;
        }

        $id = (int) $candidateId;
        if ($excludeCourseId !== null && $id === $excludeCourseId) {
            return null;
        }

        $exists = Course::where('id', $id)
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $userId))
            ->exists();

        return $exists ? $id : null;
    }
}
