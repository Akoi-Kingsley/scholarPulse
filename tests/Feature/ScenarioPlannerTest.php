<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\User;
use App\Services\GradeCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ScenarioPlannerTest extends TestCase
{
    use RefreshDatabase;

    public function test_incomplete_ic_and_i_courses_are_excluded_from_cgpa_and_cwa(): void
    {
        $user = User::factory()->create(['grading_system' => 'cgpa']);
        $term = $user->academicTerms()->create([
            'level' => 200,
            'semester' => 1,
            'academic_year' => '2025/2026',
            'is_current' => true,
        ]);

        // Completed A (3 credits, 4.00)
        $this->actingAs($user)->post(route('academics.courses.store', $term), [
            'code' => 'CSC 201',
            'title' => 'OOP',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'grade' => 'A',
        ])->assertRedirect(route('academics.index'));

        // Incomplete IC (3 credits) — must be excluded from numerator & denominator
        $this->actingAs($user)->post(route('academics.courses.store', $term), [
            'code' => 'CSC 221',
            'title' => 'Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'grade' => 'IC',
        ])->assertRedirect(route('academics.index'));

        // Incomplete I (3 credits) — also excluded
        $this->actingAs($user)->post(route('academics.courses.store', $term), [
            'code' => 'CSC 223',
            'title' => 'Discrete Structures',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'grade' => 'I',
        ])->assertRedirect(route('academics.index'));

        $summary = app(GradeCalculationService::class)->buildAcademicSummary($user);

        $this->assertSame(4.00, $summary['cgpa']);
        $this->assertSame(3, $summary['total_credits_earned']);
        $this->assertSame(2, $summary['incomplete_courses_count']);

        $this->actingAs($user)
            ->get(route('academics.index'))
            ->assertOk()
            ->assertSee('Incomplete (Excluded until graded)');
    }

    public function test_retake_replaces_failed_e_attempt_in_cumulative_cgpa_and_credits(): void
    {
        $user = User::factory()->create(['grading_system' => 'cgpa']);

        $term1 = $user->academicTerms()->create([
            'level' => 100,
            'semester' => 1,
            'academic_year' => '2024/2025',
            'is_current' => false,
        ]);
        $term2 = $user->academicTerms()->create([
            'level' => 200,
            'semester' => 1,
            'academic_year' => '2025/2026',
            'is_current' => true,
        ]);

        // Earlier failed attempt: MAT 101 -> E (0.00, 3 credits)
        $this->actingAs($user)->post(route('academics.courses.store', $term1), [
            'code' => 'MAT 101',
            'title' => 'Algebra',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'total_score' => 38,
        ]);

        // Passed course: CSC 101 -> B (3.00, 3 credits)
        $this->actingAs($user)->post(route('academics.courses.store', $term1), [
            'code' => 'CSC 101',
            'title' => 'Computing',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'grade' => 'B',
        ]);

        $failedAttempt = Course::where('code', 'MAT 101')->firstOrFail();

        // Before retake: (3*0.0 + 3*3.0) / 6 = 1.50 across 6 credits
        $before = app(GradeCalculationService::class)->buildAcademicSummary($user);
        $this->assertSame(1.50, $before['cgpa']);
        $this->assertSame(6, $before['total_credits_earned']);

        // Retake MAT 101 -> A (4.00, 3 credits) replacing failed attempt
        $this->actingAs($user)->post(route('academics.courses.store', $term2), [
            'code' => 'MAT 101',
            'title' => 'Algebra',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'grade' => 'A',
            'is_retake' => true,
            'replaces_course_id' => $failedAttempt->id,
        ])->assertRedirect(route('academics.index'));

        // After retake: failed E is replaced -> (3*3.0 + 3*4.0) / 6 = 3.50 across 6 credits (NOT 9 credits!)
        $after = app(GradeCalculationService::class)->buildAcademicSummary($user);
        $this->assertSame(3.50, $after['cgpa']);
        $this->assertSame(6, $after['total_credits_earned']);
        $this->assertContains($failedAttempt->id, $after['superseded_course_ids']);

        $this->actingAs($user)
            ->get(route('academics.index'))
            ->assertOk()
            ->assertSee('Replaced by Retake')
            ->assertSee('Retake');
    }

    public function test_student_can_save_entire_what_if_scenario_as_official_grades(): void
    {
        $user = User::factory()->create(['grading_system' => 'cgpa']);
        $term = $user->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);

        $pendingCourse = $term->courses()->create([
            'code' => 'CSC 319',
            'title' => 'Data Structures',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_score' => 32,
            'exam_score' => null,
            'total_score' => null,
            'grade' => null,
            'grade_point' => null,
            'is_simulated' => false,
        ]);

        $response = $this->actingAs($user)->postJson(route('academics.simulator.commit-scenario'), [
            'updates' => [
                [
                    'course_id' => $pendingCourse->id,
                    'grade' => 'A',
                    'total_score' => 85,
                ],
            ],
            'new_courses' => [
                [
                    'academic_term_id' => $term->id,
                    'code' => 'CSC 221',
                    'title' => 'Algorithm Design',
                    'credit_hours' => 3,
                    'grade' => 'B+',
                    'total_score' => 77,
                ],
            ],
        ]);

        $response->assertOk()
            ->assertJsonPath('updated_count', 1)
            ->assertJsonPath('created_count', 1);

        $pendingCourse->refresh();
        $this->assertSame('A', $pendingCourse->grade);
        $this->assertSame(4.0, $pendingCourse->grade_point);

        $this->assertDatabaseHas('courses', [
            'academic_term_id' => $term->id,
            'code' => 'CSC 221',
            'grade' => 'B+',
            'grade_point' => 3.50,
            'is_simulated' => false,
        ]);

        $summary = app(GradeCalculationService::class)->buildAcademicSummary($user);
        $this->assertSame(3.75, $summary['cgpa']);
    }
}
