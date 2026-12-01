<?php

namespace App\Services;

class StudyPlanParserService
{
    /**
     * Split pasted topics cleanly by newline (zero external libraries),
     * mapping each non-empty line to Week 1, Week 2, etc.
     *
     * @return array<int, array{week_number: int, topic_title: string, notes: ?string}>
     */
    public function splitPastedTopics(string $text): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($text));
        if ($normalized === '') {
            return [];
        }

        $lines = explode("\n", $normalized);
        $milestones = [];
        $week = 1;

        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '') {
                continue;
            }

            // Strip leading bullets or list numbers
            $cleaned = trim((string) preg_replace('/^(?:[-*•▪◦●‣]|\d+[.)])\s+/', '', $line));
            if ($cleaned === '') {
                continue;
            }

            // Preserve explicit Week N number if typed, otherwise map sequentially to Week 1, 2, ...
            if (preg_match('/^(?:week|wk)\s*(\d{1,2})\s*[:.\-–—]?\s*(.*)$/i', $cleaned, $m)) {
                $weekNum = max(1, min(20, (int) $m[1]));
                $body = trim($m[2]);
                $title = $body !== '' ? $body : "Week {$weekNum} Study Topic";
                $week = $weekNum + 1;
            } else {
                $weekNum = min(20, $week);
                $title = $cleaned;
                $week++;
            }

            $milestones[] = [
                'week_number' => $weekNum,
                'topic_title' => mb_substr($title, 0, 240),
                'notes' => null,
            ];
        }

        return $milestones;
    }

    /**
     * Parse pasted outline text or instantly fall back to a 12-week or 14-week template.
     *
     * @return array<int, array{week_number: int, topic_title: string, notes: ?string}>
     */
    public function parseTextIntoMilestones(string $rawText, int $defaultWeeks = 12, ?string $courseLabel = null): array
    {
        $topics = $this->splitPastedTopics($rawText);

        if (! empty($topics)) {
            return $topics;
        }

        return $this->generateSemesterTemplate($defaultWeeks, $courseLabel);
    }

    /**
     * Instantly generate a clean 12-week or 14-week university semester template.
     *
     * @return array<int, array{week_number: int, topic_title: string, notes: ?string}>
     */
    public function generateSemesterTemplate(int $weeks = 12, ?string $courseLabel = null): array
    {
        $weekCount = $weeks === 14 ? 14 : 12;
        $prefix = $courseLabel ? "{$courseLabel}: " : '';

        $topics12 = [
            1 => 'Introduction & Foundational Concepts',
            2 => 'Core Theory & Principles I',
            3 => 'Core Theory & Principles II',
            4 => 'Applied Problem Solving I',
            5 => 'Applied Problem Solving II & Quiz Prep',
            6 => 'Mid-Semester Review & Consolidation',
            7 => 'Intermediate Topics & Methods I',
            8 => 'Intermediate Topics & Methods II',
            9 => 'Advanced Applications & Case Studies',
            10 => 'High-Weight Exam Themes & Practice',
            11 => 'Comprehensive Review & Past Questions',
            12 => 'Final Revision & Exam Readiness',
        ];

        $topics14 = [
            1 => 'Course Orientation & Foundational Concepts',
            2 => 'Core Principles & Theoretical Framework I',
            3 => 'Core Principles & Theoretical Framework II',
            4 => 'Applied Techniques & Problem Solving I',
            5 => 'Applied Techniques & Problem Solving II',
            6 => 'Intermediate Models & Case Analysis',
            7 => 'Mid-Semester Consolidation & Check-in',
            8 => 'Advanced Topics & Core Methods I',
            9 => 'Advanced Topics & Core Methods II',
            10 => 'Applied Synthesis & Practical Integration',
            11 => 'Special Topics & Edge-Case Mastery',
            12 => 'Mid-Sem Review & Full-Syllabus Integration',
            13 => 'Final Revision: Past Questions Sprint',
            14 => 'Final Revision: Mock Exam & Formula Review',
        ];

        $map = $weekCount === 14 ? $topics14 : $topics12;
        $milestones = [];

        foreach ($map as $week => $topic) {
            $milestones[] = [
                'week_number' => $week,
                'topic_title' => "{$prefix}{$topic}",
                'notes' => null,
            ];
        }

        return $milestones;
    }
}
