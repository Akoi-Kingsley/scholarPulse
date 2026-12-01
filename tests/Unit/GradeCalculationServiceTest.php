<?php

namespace Tests\Unit;

use App\Services\GradeCalculationService;
use PHPUnit\Framework\TestCase;

class GradeCalculationServiceTest extends TestCase
{
    private GradeCalculationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new GradeCalculationService;
    }

    public function test_ucc_score_to_grade_and_point_boundaries(): void
    {
        $cases = [
            [100.0, 'A', 4.00],
            [80.0, 'A', 4.00],
            [79.5, 'B+', 3.50],
            [75.0, 'B+', 3.50],
            [70.0, 'B', 3.00],
            [65.0, 'C+', 2.50],
            [60.0, 'C', 2.00],
            [55.0, 'D+', 1.50],
            [50.0, 'D', 1.00],
            [49.9, 'E', 0.00],
            [0.0, 'E', 0.00],
        ];

        foreach ($cases as [$score, $expectedGrade, $expectedPoint]) {
            $result = $this->service->scoreToGradeAndPoint($score);
            $this->assertSame($expectedGrade, $result['grade'], "Failed grade for score {$score}");
            $this->assertSame($expectedPoint, $result['grade_point'], "Failed grade point for score {$score}");
        }
    }

    public function test_credit_weighted_gpa_and_cwa_calculations(): void
    {
        $courses = [
            ['credit_hours' => 3, 'total_score' => 84.0, 'grade_point' => 4.00, 'is_simulated' => false],
            ['credit_hours' => 4, 'total_score' => 76.0, 'grade_point' => 3.50, 'is_simulated' => false],
            ['credit_hours' => 2, 'total_score' => 70.0, 'grade_point' => 3.00, 'is_simulated' => false],
            // Simulated course should be ignored by default
            ['credit_hours' => 3, 'total_score' => 40.0, 'grade_point' => 0.00, 'is_simulated' => true],
        ];

        // GPA = (3*4.0 + 4*3.5 + 2*3.0) / 9 = 32 / 9 = 3.56
        $this->assertSame(3.56, $this->service->calculateGpa($courses));

        // CWA = (3*84 + 4*76 + 2*70) / 9 = (252 + 304 + 140) / 9 = 696 / 9 = 77.33
        $this->assertSame(77.33, $this->service->calculateCwa($courses));

        // Including simulated: GPA = 32 / 12 = 2.67
        $this->assertSame(2.67, $this->service->calculateGpa($courses, includeSimulated: true));
    }

    public function test_degree_classifications_for_cgpa_and_cwa(): void
    {
        $this->assertSame('First Class', $this->service->classify(3.60, 'cgpa')['label']);
        $this->assertSame('Second Class Upper', $this->service->classify(3.59, 'cgpa')['label']);
        $this->assertSame('Second Class Lower', $this->service->classify(2.50, 'cgpa')['label']);
        $this->assertSame('Third Class', $this->service->classify(2.00, 'cgpa')['label']);
        $this->assertSame('Pass', $this->service->classify(1.00, 'cgpa')['label']);
        $this->assertSame('Fail', $this->service->classify(0.99, 'cgpa')['label']);

        $this->assertSame('First Class', $this->service->classify(70.00, 'cwa')['label']);
        $this->assertSame('Second Class Upper', $this->service->classify(69.99, 'cwa')['label']);
        $this->assertSame('Second Class Lower', $this->service->classify(50.00, 'cwa')['label']);
        $this->assertSame('Pass', $this->service->classify(40.00, 'cwa')['label']);
        $this->assertSame('Fail', $this->service->classify(39.99, 'cwa')['label']);
    }

    public function test_ca_target_exam_helper_reachable_and_unreachable_cases(): void
    {
        // CA = 32/40 (Exam out of 60): needs 48/60 for A, 43/60 for B+, 38/60 for B
        $reachable = $this->service->calculateTargetExamScores(32.0, 40);
        $this->assertSame(60, $reachable['exam_weight']);
        $this->assertSame(48.0, $reachable['targets'][0]['needed_exam_score']);
        $this->assertTrue($reachable['targets'][0]['reachable']);
        $this->assertSame(43.0, $reachable['targets'][1]['needed_exam_score']);
        $this->assertSame(38.0, $reachable['targets'][2]['needed_exam_score']);

        // CA = 18/40 (Exam out of 60): needs 62/60 for A -> Unreachable! B+ needs 57/60 -> Reachable
        $unreachable = $this->service->calculateTargetExamScores(18.0, 40);
        $this->assertFalse($unreachable['targets'][0]['reachable']);
        $this->assertSame('unreachable', $unreachable['targets'][0]['status']);
        $this->assertTrue($unreachable['targets'][1]['reachable']);
        $this->assertSame(57.0, $unreachable['targets'][1]['needed_exam_score']);
    }
}
