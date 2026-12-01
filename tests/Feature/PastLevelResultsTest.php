<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GradeCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PastLevelResultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_quick_prior_cgpa_and_credits_combine_accurately_with_active_level_courses(): void
    {
        $student = User::factory()->create([
            'university_preset' => 'ucc',
            'grading_system' => 'cgpa',
            'current_level' => 300,
            'prior_credits' => 60,
            'prior_cumulative_score' => 3.50,
            'onboarding_completed' => true,
        ]);

        $l300Term = $student->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);

        $l300Term->courses()->create([
            'code' => 'CSC 319',
            'title' => 'Data Structures & Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'total_score' => 86,
            'grade' => 'A',
            'grade_point' => 4.00,
        ]);

        $summary = app(GradeCalculationService::class)->buildAcademicSummary($student);

        // (60 * 3.50 + 3 * 4.00) / (60 + 3) = 222 / 63 = 3.52
        $this->assertSame(3.52, $summary['cgpa']);
        $this->assertSame(3.52, $summary['primary_score']);
        $this->assertSame(63, $summary['total_credits_earned']);
        $this->assertSame(60, $summary['prior_credits']);
    }

    public function test_weighted_ug_fgpa_and_knust_cwa_use_level_100_and_200_baselines_when_no_past_courses_exist(): void
    {
        $gradeService = app(GradeCalculationService::class);

        // 1. UG 1:1:2:2 FGPA
        $ugStudent = User::factory()->create([
            'university_preset' => 'ug',
            'grading_system' => 'cgpa',
            'current_level' => 300,
            'level_100_gpa' => 3.20,
            'level_100_credits' => 30,
            'level_200_gpa' => 3.40,
            'level_200_credits' => 30,
            'onboarding_completed' => true,
        ]);

        $ugL300 = $ugStudent->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);

        // Level 300 GPA = (3*4.0 + 3*3.5 + 3*4.0) / 9 = 34.5 / 9 = 3.83 -> let's use exact 3.80 via 15 credits
        $ugL300->courses()->create([
            'code' => 'DCIT 301',
            'title' => 'Operating Systems',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'total_score' => 85,
            'grade' => 'A',
            'grade_point' => 4.00,
        ]);
        $ugL300->courses()->create([
            'code' => 'DCIT 303',
            'title' => 'Computer Networks',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'total_score' => 76,
            'grade' => 'B+',
            'grade_point' => 3.50,
        ]);
        $ugL300->courses()->create([
            'code' => 'DCIT 305',
            'title' => 'Database Systems',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'total_score' => 82,
            'grade' => 'A',
            'grade_point' => 4.00,
        ]);
        $ugL300->courses()->create([
            'code' => 'DCIT 307',
            'title' => 'Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'total_score' => 84,
            'grade' => 'A',
            'grade_point' => 4.00,
        ]);
        $ugL300->courses()->create([
            'code' => 'DCIT 309',
            'title' => 'Software Engineering',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'total_score' => 77,
            'grade' => 'B+',
            'grade_point' => 3.50,
        ]);

        // L300 GPA = (4 + 3.5 + 4 + 4 + 3.5) / 5 = 3.80
        // UG 1:1:2:2 FGPA = (1*3.20 + 1*3.40 + 2*3.80) / (1+1+2) = 14.20 / 4 = 3.55
        $ugSummary = $gradeService->buildAcademicSummary($ugStudent);
        $this->assertSame(3.55, $ugSummary['weighted_score']);
        $this->assertSame(3.55, $ugSummary['primary_score']);
        $this->assertSame(75, $ugSummary['total_credits_earned']);

        // 2. KNUST 10:20:30:40 Weighted CWA
        $knustStudent = User::factory()->create([
            'university_preset' => 'knust',
            'grading_system' => 'cwa',
            'current_level' => 300,
            'level_100_gpa' => 65.00,
            'level_100_credits' => 36,
            'level_200_gpa' => 70.00,
            'level_200_credits' => 36,
            'onboarding_completed' => true,
        ]);

        $knustL300 = $knustStudent->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);
        $knustL300->courses()->create([
            'code' => 'CSM 351',
            'title' => 'Computer Architecture',
            'credit_hours' => 3,
            'ca_weight' => 30,
            'total_score' => 75.00,
            'grade' => 'B+',
            'grade_point' => 3.50,
        ]);

        // KNUST Weighted CWA = (10*65 + 20*70 + 30*75) / 60 = 4300 / 60 = 71.67
        $knustSummary = $gradeService->buildAcademicSummary($knustStudent);
        $this->assertSame(71.67, $knustSummary['weighted_score']);
        $this->assertSame(71.67, $knustSummary['primary_score']);
        $this->assertSame(75, $knustSummary['total_credits_earned']);
    }

    public function test_student_can_save_prior_baseline_and_bulk_paste_past_semester_on_academics(): void
    {
        $student = User::factory()->create([
            'university_preset' => 'ucc',
            'grading_system' => 'cgpa',
            'current_level' => 300,
            'onboarding_completed' => true,
        ]);

        // 1. Academics renders Level Filter Tabs and Add Past Results modal tabs
        $this->actingAs($student)
            ->get(route('academics.index'))
            ->assertOk()
            ->assertSee('Level 100')
            ->assertSee('Level 200')
            ->assertSee('Level 300')
            ->assertSee('Level 400')
            ->assertSee('Add Past Results')
            ->assertSee('Quick Summary (Recommended)')
            ->assertSee('Bulk Paste Results');

        // 2. Save Quick Prior Summary
        $this->actingAs($student)
            ->post(route('academics.prior-baseline.save'), [
                'prior_credits' => 72,
                'prior_cumulative_score' => 3.65,
                'level_100_gpa' => 3.60,
                'level_100_credits' => 36,
                'level_200_gpa' => 3.70,
                'level_200_credits' => 36,
            ])
            ->assertRedirect(route('academics.index'));

        $student->refresh();
        $this->assertSame(72, $student->prior_credits);
        $this->assertEquals(3.65, (float) $student->prior_cumulative_score);
        $this->assertEquals(3.60, (float) $student->level_100_gpa);
        $this->assertEquals(3.70, (float) $student->level_200_gpa);

        // 3. Bulk Paste an entire Level 100 Semester 1 in one click
        $pasted = implode("\n", [
            'Course Code | Title | Credits | Grade',
            'CSC 101 | Introduction to Computing | 3 | A',
            'MAT 101 | Calculus I | 3 | B+',
            'PHY 103 | Classical Mechanics | 3 | 74',
        ]);

        $this->actingAs($student)
            ->post(route('academics.bulk-paste'), [
                'level' => 100,
                'semester' => 1,
                'academic_year' => '2024/2025',
                'pasted_lines' => $pasted,
            ])
            ->assertRedirect(route('academics.index', ['level' => 100]));

        $this->assertDatabaseHas('academic_terms', [
            'user_id' => $student->id,
            'level' => 100,
            'semester' => 1,
            'academic_year' => '2024/2025',
        ]);
        $this->assertDatabaseHas('courses', ['code' => 'CSC 101', 'grade' => 'A', 'credit_hours' => 3]);
        $this->assertDatabaseHas('courses', ['code' => 'MAT 101', 'grade' => 'B+', 'credit_hours' => 3]);
        $this->assertDatabaseHas('courses', ['code' => 'PHY 103', 'grade' => 'B', 'total_score' => 74.0]);
    }

    public function test_onboarding_saves_prior_baseline_for_level_200_plus_students(): void
    {
        $student = User::factory()->create([
            'onboarding_completed' => false,
        ]);

        $this->actingAs($student)
            ->get(route('onboarding.show'))
            ->assertOk()
            ->assertSee('Past Results (Optional)')
            ->assertSee('Quick Summary');

        $this->actingAs($student)
            ->post(route('onboarding.store'), [
                'university_preset' => 'ug',
                'institution' => 'University of Ghana, Legon',
                'program_of_study' => 'B.Sc. Computer Science',
                'grading_system' => 'cgpa',
                'current_level' => 300,
                'target_score' => 3.70,
                'prior_credits' => 60,
                'prior_cumulative_score' => 3.45,
                'level_100_gpa' => 3.35,
                'level_100_credits' => 30,
                'level_200_gpa' => 3.55,
                'level_200_credits' => 30,
                'create_initial_term' => true,
            ])
            ->assertRedirect(route('dashboard'));

        $student->refresh();
        $this->assertTrue($student->onboarding_completed);
        $this->assertSame(60, $student->prior_credits);
        $this->assertEquals(3.45, (float) $student->prior_cumulative_score);
        $this->assertEquals(3.35, (float) $student->level_100_gpa);
        $this->assertEquals(3.55, (float) $student->level_200_gpa);
    }
}
