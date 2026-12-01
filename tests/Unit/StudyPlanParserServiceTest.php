<?php

namespace Tests\Unit;

use App\Services\StudyAnalyticsService;
use App\Services\StudyPlanParserService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class StudyPlanParserServiceTest extends TestCase
{
    private StudyPlanParserService $parser;

    private StudyAnalyticsService $analytics;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parser = new StudyPlanParserService;
        $this->analytics = new StudyAnalyticsService;
    }

    public function test_splits_pasted_topics_by_newline_into_sequential_weeks(): void
    {
        $outline = <<<'TXT'
- Asymptotic Complexity & Big-O
- Arrays and Linked Lists

3. Trees, Binary Search Trees & Heaps
TXT;

        $milestones = $this->parser->splitPastedTopics($outline);

        $this->assertCount(3, $milestones);
        $this->assertSame(1, $milestones[0]['week_number']);
        $this->assertSame('Asymptotic Complexity & Big-O', $milestones[0]['topic_title']);
        $this->assertSame(2, $milestones[1]['week_number']);
        $this->assertSame('Arrays and Linked Lists', $milestones[1]['topic_title']);
        $this->assertSame(3, $milestones[2]['week_number']);
        $this->assertSame('Trees, Binary Search Trees & Heaps', $milestones[2]['topic_title']);
    }

    public function test_generates_12_and_14_week_semester_templates(): void
    {
        $t12 = $this->parser->generateSemesterTemplate(12, 'CSC 319');
        $t14 = $this->parser->generateSemesterTemplate(14, 'MAT 301');

        $this->assertCount(12, $t12);
        $this->assertCount(14, $t14);
        $this->assertSame(1, $t12[0]['week_number']);
        $this->assertSame(12, $t12[11]['week_number']);
        $this->assertSame(14, $t14[13]['week_number']);
        $this->assertStringContainsString('CSC 319', $t12[0]['topic_title']);
        $this->assertStringContainsString('Final Revision', $t14[13]['topic_title']);
    }

    public function test_exam_priority_ranks_higher_credit_courses_above_lower_credit_at_equal_days(): void
    {
        $fiveDays = Carbon::now()->addDays(5)->setTime(9, 0);

        $threeCreditPriority = $this->analytics->computeExamPriorityScore($fiveDays, 3, 'final');
        $oneCreditPriority = $this->analytics->computeExamPriorityScore($fiveDays, 1, 'final');

        $this->assertGreaterThan($oneCreditPriority, $threeCreditPriority);

        $twoDays = Carbon::now()->addDays(2)->setTime(9, 0);
        $soonerPriority = $this->analytics->computeExamPriorityScore($twoDays, 3, 'final');
        $this->assertGreaterThan($threeCreditPriority, $soonerPriority);
    }
}
