<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GradeCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UniversityPresetsTest extends TestCase
{
    use RefreshDatabase;

    private function seedMultiLevelStudent(string $preset, string $gradingSystem = 'cgpa'): User
    {
        $user = User::factory()->create([
            'university_preset' => $preset,
            'grading_system' => $gradingSystem,
        ]);

        // Level 100: 1 course with score 70 (B -> 3.00 on 4.0, 4.00 on 5.0, 70% CWA)
        $t100 = $user->academicTerms()->create(['level' => 100, 'semester' => 1, 'academic_year' => '2023/2024', 'is_current' => false]);
        $t100->courses()->create([
            'code' => 'CSC 101', 'title' => 'Intro', 'credit_hours' => 3, 'ca_weight' => 40,
            'total_score' => 70.0, 'grade' => 'B', 'grade_point' => 3.00,
        ]);

        // Level 200: 1 course with score 76 (B+ -> 3.50 on 4.0, 4.50 on 5.0, 76% CWA)
        $t200 = $user->academicTerms()->create(['level' => 200, 'semester' => 1, 'academic_year' => '2024/2025', 'is_current' => false]);
        $t200->courses()->create([
            'code' => 'CSC 201', 'title' => 'OOP', 'credit_hours' => 3, 'ca_weight' => 40,
            'total_score' => 76.0, 'grade' => 'B+', 'grade_point' => 3.50,
        ]);

        // Level 300: 1 course with score 84 (A -> 4.00 on 4.0, 5.00 on 5.0, 84% CWA)
        $t300 = $user->academicTerms()->create(['level' => 300, 'semester' => 1, 'academic_year' => '2025/2026', 'is_current' => true]);
        $t300->courses()->create([
            'code' => 'CSC 301', 'title' => 'Algorithms', 'credit_hours' => 3, 'ca_weight' => 40,
            'total_score' => 84.0, 'grade' => 'A', 'grade_point' => 4.00,
        ]);

        return $user;
    }

    public function test_ug_applies_1_1_2_2_level_weighting_for_fgpa_and_pass_cutoff(): void
    {
        $user = $this->seedMultiLevelStudent('ug', 'cgpa');
        $service = app(GradeCalculationService::class);
        $summary = $service->buildAcademicSummary($user);

        // Raw CGPA = (3.00 + 3.50 + 4.00) / 3 = 3.50
        // Weighted FGPA (weights 1, 1, 2) = (1*3.00 + 1*3.50 + 2*4.00) / 4 = 14.50 / 4 = 3.625 -> 3.63
        $this->assertSame(3.50, $summary['cgpa']);
        $this->assertSame(3.63, $summary['weighted_score']);
        $this->assertSame(3.63, $summary['primary_score']);
        $this->assertSame('First Class', $summary['classification']['label']);
        $this->assertSame('UG 1:1:2:2 Weighted FGPA', $summary['preset']['badge']);

        // UG Pass starts at 1.50 (1.49 is Fail)
        $this->assertSame('Pass', $service->classify(1.50, 'cgpa', 'ug')['label']);
        $this->assertSame('Fail', $service->classify(1.49, 'cgpa', 'ug')['label']);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('UG 1:1:2:2 Weighted FGPA')
            ->assertSee('3.63');
    }

    public function test_knust_computes_raw_cwa_and_10_20_30_40_graduating_weighted_cwa(): void
    {
        $user = $this->seedMultiLevelStudent('knust', 'cwa');
        $service = app(GradeCalculationService::class);
        $summary = $service->buildAcademicSummary($user);

        // Raw CWA = (70 + 76 + 84) / 3 = 76.67
        // Weighted CWA (10%, 20%, 30% -> sum 60) = (10*70 + 20*76 + 30*84) / 60 = 4740 / 60 = 79.00
        $this->assertSame(76.67, $summary['cwa']);
        $this->assertSame(79.00, $summary['weighted_score']);
        $this->assertSame(79.00, $summary['primary_score']);
        $this->assertSame('First Class', $summary['classification']['label']);

        // KNUST Pass is 45.00–49.99
        $this->assertSame('Pass', $service->classify(45.00, 'cwa', 'knust')['label']);
        $this->assertSame('Fail', $service->classify(44.99, 'cwa', 'knust')['label']);
    }

    public function test_uds_5_scale_maps_grades_to_5_point_scale_and_4_50_first_class(): void
    {
        $user = $this->seedMultiLevelStudent('uds_5', 'cgpa');
        $service = app(GradeCalculationService::class);
        $summary = $service->buildAcademicSummary($user);

        // On 5.0 scale: B=4.00, B+=4.50, A=5.00 -> CGPA = (4.00 + 4.50 + 5.00) / 3 = 4.50 (First Class!)
        $this->assertSame(4.50, $summary['cgpa']);
        $this->assertSame('First Class', $summary['classification']['label']);
        $this->assertSame('Second Class Upper', $service->classify(4.49, 'cgpa', 'uds_5')['label']);
        $this->assertSame('Pass', $service->classify(1.50, 'cgpa', 'uds_5')['label']);
        $this->assertSame('Fail', $service->classify(1.49, 'cgpa', 'uds_5')['label']);

        $this->actingAs($user)
            ->get(route('academics.index'))
            ->assertOk()
            ->assertSee('UDS / Tech Univ. 5.0 CGPA')
            ->assertSee('A (5.00)');
    }

    public function test_uew_and_umat_cutoffs_and_profile_preset_switching(): void
    {
        $service = app(GradeCalculationService::class);

        // UEW: First Class starts at 3.50
        $this->assertSame('First Class', $service->classify(3.50, 'cgpa', 'uew')['label']);
        $this->assertSame('Second Class Upper', $service->classify(3.49, 'cgpa', 'uew')['label']);

        // UMaT: 50.00% pass floor
        $this->assertSame('Second Class Lower', $service->classify(50.00, 'cwa', 'umat')['label']);
        $this->assertSame('Fail', $service->classify(49.99, 'cwa', 'umat')['label']);

        // Switching preset in Profile updates user and allows 5.0 target score
        $user = User::factory()->create(['university_preset' => 'ucc', 'grading_system' => 'cgpa']);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'university_preset' => 'uds_5',
            'institution' => 'University for Development Studies (UDS)',
            'current_level' => 300,
            'target_score' => 4.65,
        ])->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertSame('uds_5', $user->university_preset);
        $this->assertSame('cgpa', $user->grading_system);
        $this->assertSame('4.65', (string) $user->target_score);
    }
}
