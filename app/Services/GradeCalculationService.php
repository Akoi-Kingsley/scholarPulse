<?php

namespace App\Services;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\User;
use Illuminate\Support\Collection;

class GradeCalculationService
{
    /**
     * Default 4.0 grading scale (UCC / UEW).
     *
     * @var array<int, array{min: float, max: float, midpoint: float, grade: string, point: float}>
     */
    public const GRADE_SCALE = [
        ['min' => 80.0, 'max' => 100.0, 'midpoint' => 85.0, 'grade' => 'A',  'point' => 4.00],
        ['min' => 75.0, 'max' => 79.99, 'midpoint' => 77.0, 'grade' => 'B+', 'point' => 3.50],
        ['min' => 70.0, 'max' => 74.99, 'midpoint' => 72.0, 'grade' => 'B',  'point' => 3.00],
        ['min' => 65.0, 'max' => 69.99, 'midpoint' => 67.0, 'grade' => 'C+', 'point' => 2.50],
        ['min' => 60.0, 'max' => 64.99, 'midpoint' => 62.0, 'grade' => 'C',  'point' => 2.00],
        ['min' => 55.0, 'max' => 59.99, 'midpoint' => 57.0, 'grade' => 'D+', 'point' => 1.50],
        ['min' => 50.0, 'max' => 54.99, 'midpoint' => 52.0, 'grade' => 'D',  'point' => 1.00],
        ['min' => 0.0,  'max' => 49.99, 'midpoint' => 40.0, 'grade' => 'E',  'point' => 0.00],
    ];

    /**
     * 5.0 CGPA grading scale (UDS / Technical Universities).
     *
     * @var array<int, array{min: float, max: float, midpoint: float, grade: string, point: float}>
     */
    public const GRADE_SCALE_5 = [
        ['min' => 80.0, 'max' => 100.0, 'midpoint' => 85.0, 'grade' => 'A',  'point' => 5.00],
        ['min' => 75.0, 'max' => 79.99, 'midpoint' => 77.0, 'grade' => 'B+', 'point' => 4.50],
        ['min' => 70.0, 'max' => 74.99, 'midpoint' => 72.0, 'grade' => 'B',  'point' => 4.00],
        ['min' => 65.0, 'max' => 69.99, 'midpoint' => 67.0, 'grade' => 'C+', 'point' => 3.50],
        ['min' => 60.0, 'max' => 64.99, 'midpoint' => 62.0, 'grade' => 'C',  'point' => 3.00],
        ['min' => 55.0, 'max' => 59.99, 'midpoint' => 57.0, 'grade' => 'D+', 'point' => 2.50],
        ['min' => 50.0, 'max' => 54.99, 'midpoint' => 52.0, 'grade' => 'D',  'point' => 2.00],
        ['min' => 0.0,  'max' => 49.99, 'midpoint' => 40.0, 'grade' => 'F',  'point' => 0.00],
    ];

    /**
     * 4.0 grading scale with 'F' fail symbol (UG Legon, KNUST / UMaT letter display).
     *
     * @var array<int, array{min: float, max: float, midpoint: float, grade: string, point: float}>
     */
    public const GRADE_SCALE_F = [
        ['min' => 80.0, 'max' => 100.0, 'midpoint' => 85.0, 'grade' => 'A',  'point' => 4.00],
        ['min' => 75.0, 'max' => 79.99, 'midpoint' => 77.0, 'grade' => 'B+', 'point' => 3.50],
        ['min' => 70.0, 'max' => 74.99, 'midpoint' => 72.0, 'grade' => 'B',  'point' => 3.00],
        ['min' => 65.0, 'max' => 69.99, 'midpoint' => 67.0, 'grade' => 'C+', 'point' => 2.50],
        ['min' => 60.0, 'max' => 64.99, 'midpoint' => 62.0, 'grade' => 'C',  'point' => 2.00],
        ['min' => 55.0, 'max' => 59.99, 'midpoint' => 57.0, 'grade' => 'D+', 'point' => 1.50],
        ['min' => 50.0, 'max' => 54.99, 'midpoint' => 52.0, 'grade' => 'D',  'point' => 1.00],
        ['min' => 0.0,  'max' => 49.99, 'midpoint' => 40.0, 'grade' => 'F',  'point' => 0.00],
    ];

    public const INCOMPLETE_GRADES = ['IC', 'I'];

    public const FAIL_GRADES = ['E', 'F'];

    /**
     * Authoritative catalog of supported university grading presets.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function presets(): array
    {
        return [
            'ucc' => [
                'key' => 'ucc',
                'name' => 'University of Cape Coast (UCC)',
                'short_name' => 'UCC',
                'institution_default' => 'University of Cape Coast',
                'badge' => 'UCC 4.0 CGPA Scale',
                'grading_system' => 'cgpa',
                'scale_label' => '4.0 CGPA Scale',
                'scale_max' => 4.0,
                'suggested_target' => 3.60,
                'first_class_cutoff' => '3.60+',
                'formula_summary' => 'Credit-weighted 4.0 CGPA (A=4.00 down to E=0.00, IC excluded). Equal level weighting.',
                'level_weighting_label' => 'Equal credit weighting across Levels 100–400',
                'level_weights' => null,
                'weighted_metric_label' => null,
                'fail_grade' => 'E',
                'incomplete_grade' => 'IC',
                'grade_scale' => self::GRADE_SCALE,
                'cutoffs' => [
                    ['min' => 3.60, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                    ['min' => 3.00, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                    ['min' => 2.50, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                    ['min' => 2.00, 'label' => 'Third Class', 'short_label' => '3rd Class', 'tone' => 'amber'],
                    ['min' => 1.00, 'label' => 'Pass', 'short_label' => 'Pass', 'tone' => 'orange'],
                    ['min' => 0.00, 'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
                ],
            ],
            'ug' => [
                'key' => 'ug',
                'name' => 'University of Ghana (UG, Legon)',
                'short_name' => 'UG Legon',
                'institution_default' => 'University of Ghana, Legon',
                'badge' => 'UG 1:1:2:2 Weighted FGPA',
                'grading_system' => 'cgpa',
                'scale_label' => '4.0 FGPA Weighted Scale',
                'scale_max' => 4.0,
                'suggested_target' => 3.60,
                'first_class_cutoff' => '3.60+ FGPA',
                'formula_summary' => '4.0 scale (A=4.00 down to F=0.00, I excluded) with UG 1:1:2:2 Level Weighting for Final Graduating GPA (FGPA).',
                'level_weighting_label' => '1 : 1 : 2 : 2 Level Weighting (L100×1, L200×1, L300×2, L400×2)',
                'level_weights' => [100 => 1, 200 => 1, 300 => 2, 400 => 2],
                'weighted_metric_label' => 'Weighted FGPA',
                'fail_grade' => 'F',
                'incomplete_grade' => 'I',
                'grade_scale' => self::GRADE_SCALE_F,
                'cutoffs' => [
                    ['min' => 3.60, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                    ['min' => 3.00, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                    ['min' => 2.50, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                    ['min' => 2.00, 'label' => 'Third Class', 'short_label' => '3rd Class', 'tone' => 'amber'],
                    ['min' => 1.50, 'label' => 'Pass', 'short_label' => 'Pass', 'tone' => 'orange'],
                    ['min' => 0.00, 'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
                ],
            ],
            'knust' => [
                'key' => 'knust',
                'name' => 'KNUST (Kumasi)',
                'short_name' => 'KNUST',
                'institution_default' => 'Kwame Nkrumah University of Science and Technology (KNUST)',
                'badge' => 'KNUST Weighted CWA',
                'grading_system' => 'cwa',
                'scale_label' => '100% Percentage CWA Scale',
                'scale_max' => 100.0,
                'suggested_target' => 70.00,
                'first_class_cutoff' => '70.00%+',
                'formula_summary' => 'Exact raw percentage scores (0–100%) weighted by credit hours, plus 10%/20%/30%/40% Graduating Weighted CWA.',
                'level_weighting_label' => '10% L100 • 20% L200 • 30% L300 • 40% L400',
                'level_weights' => [100 => 10, 200 => 20, 300 => 30, 400 => 40],
                'weighted_metric_label' => 'Graduating Weighted CWA',
                'fail_grade' => 'F',
                'incomplete_grade' => 'IC',
                'grade_scale' => self::GRADE_SCALE_F,
                'cutoffs' => [
                    ['min' => 70.00, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                    ['min' => 60.00, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                    ['min' => 50.00, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                    ['min' => 45.00, 'label' => 'Pass', 'short_label' => 'Pass', 'tone' => 'amber'],
                    ['min' => 0.00,  'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
                ],
            ],
            'uew' => [
                'key' => 'uew',
                'name' => 'University of Education, Winneba (UEW)',
                'short_name' => 'UEW',
                'institution_default' => 'University of Education, Winneba',
                'badge' => 'UEW 4.0 CGPA Scale',
                'grading_system' => 'cgpa',
                'scale_label' => '4.0 CGPA Scale',
                'scale_max' => 4.0,
                'suggested_target' => 3.50,
                'first_class_cutoff' => '3.50+',
                'formula_summary' => 'Credit-weighted 4.0 CGPA (A=4.00 down to E=0.00, IC excluded) with First Class starting at 3.50.',
                'level_weighting_label' => 'Equal credit weighting across Levels 100–400',
                'level_weights' => null,
                'weighted_metric_label' => null,
                'fail_grade' => 'E',
                'incomplete_grade' => 'IC',
                'grade_scale' => self::GRADE_SCALE,
                'cutoffs' => [
                    ['min' => 3.50, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                    ['min' => 3.00, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                    ['min' => 2.50, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                    ['min' => 2.00, 'label' => 'Third Class', 'short_label' => '3rd Class', 'tone' => 'amber'],
                    ['min' => 1.00, 'label' => 'Pass', 'short_label' => 'Pass', 'tone' => 'orange'],
                    ['min' => 0.00, 'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
                ],
            ],
            'uds_5' => [
                'key' => 'uds_5',
                'name' => 'UDS / Technical Universities (5.0 Scale)',
                'short_name' => 'UDS / Tech Univ.',
                'institution_default' => 'University for Development Studies (UDS)',
                'badge' => 'UDS / Tech Univ. 5.0 CGPA',
                'grading_system' => 'cgpa',
                'scale_label' => '5.0 CGPA Scale',
                'scale_max' => 5.0,
                'suggested_target' => 4.50,
                'first_class_cutoff' => '4.50+ / 5.00',
                'formula_summary' => '5.0 CGPA scale (A=5.00, B+=4.50, B=4.00, C+=3.50, C=3.00, D+=2.50, D=2.00, F=0.00). First Class ≥ 4.50.',
                'level_weighting_label' => 'Equal credit weighting across all levels (5.00 max)',
                'level_weights' => null,
                'weighted_metric_label' => null,
                'fail_grade' => 'F',
                'incomplete_grade' => 'IC',
                'grade_scale' => self::GRADE_SCALE_5,
                'cutoffs' => [
                    ['min' => 4.50, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                    ['min' => 3.50, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                    ['min' => 2.50, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                    ['min' => 2.00, 'label' => 'Third Class', 'short_label' => '3rd Class', 'tone' => 'amber'],
                    ['min' => 1.50, 'label' => 'Pass', 'short_label' => 'Pass', 'tone' => 'orange'],
                    ['min' => 0.00, 'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
                ],
            ],
            'umat' => [
                'key' => 'umat',
                'name' => 'UMaT (Tarkwa)',
                'short_name' => 'UMaT',
                'institution_default' => 'University of Mines and Technology (UMaT)',
                'badge' => 'UMaT Percentage CWA Scale',
                'grading_system' => 'cwa',
                'scale_label' => '100% Percentage CWA Scale',
                'scale_max' => 100.0,
                'suggested_target' => 70.00,
                'first_class_cutoff' => '70.00%+',
                'formula_summary' => 'Credit-weighted raw percentage CWA (0–100%) with UMaT 50.00% pass floor.',
                'level_weighting_label' => 'Credit-weighted cumulative percentage (50.00% pass floor)',
                'level_weights' => null,
                'weighted_metric_label' => null,
                'fail_grade' => 'F',
                'incomplete_grade' => 'IC',
                'grade_scale' => self::GRADE_SCALE_F,
                'cutoffs' => [
                    ['min' => 70.00, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                    ['min' => 60.00, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                    ['min' => 50.00, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                    ['min' => 0.00,  'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
                ],
            ],
            'custom' => [
                'key' => 'custom',
                'name' => 'Other / Custom Institutional Scale',
                'short_name' => 'Custom',
                'institution_default' => '',
                'badge' => 'Custom Institutional Scale',
                'grading_system' => 'cgpa',
                'scale_label' => '4.0 CGPA or 100% CWA',
                'scale_max' => 4.0,
                'suggested_target' => 3.60,
                'first_class_cutoff' => '3.60+ / 70.00%+',
                'formula_summary' => 'Choose either standard 4.0 CGPA or Percentage CWA weighting for any university.',
                'level_weighting_label' => 'Standard credit-weighted cumulative average',
                'level_weights' => null,
                'weighted_metric_label' => null,
                'fail_grade' => 'E',
                'incomplete_grade' => 'IC',
                'grade_scale' => self::GRADE_SCALE,
                'cutoffs' => [
                    ['min' => 3.60, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                    ['min' => 3.00, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                    ['min' => 2.50, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                    ['min' => 2.00, 'label' => 'Third Class', 'short_label' => '3rd Class', 'tone' => 'amber'],
                    ['min' => 1.00, 'label' => 'Pass', 'short_label' => 'Pass', 'tone' => 'orange'],
                    ['min' => 0.00, 'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
                ],
            ],
        ];
    }

    /**
     * Resolve a single university preset configuration, accounting for custom CGPA/CWA override.
     *
     * @return array<string, mixed>
     */
    public function getPreset(?string $presetKey, ?string $gradingSystemOverride = null): array
    {
        $all = self::presets();
        $key = ($presetKey && isset($all[$presetKey])) ? $presetKey : 'ucc';
        $preset = $all[$key];

        if ($key === 'custom' && $gradingSystemOverride === 'cwa') {
            $preset['grading_system'] = 'cwa';
            $preset['scale_max'] = 100.0;
            $preset['scale_label'] = '100% Percentage CWA Scale';
            $preset['badge'] = 'Custom CWA Scale';
            $preset['suggested_target'] = 70.00;
            $preset['first_class_cutoff'] = '70.00%+';
            $preset['cutoffs'] = [
                ['min' => 70.00, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                ['min' => 60.00, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                ['min' => 50.00, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                ['min' => 40.00, 'label' => 'Pass', 'short_label' => 'Pass', 'tone' => 'amber'],
                ['min' => 0.00,  'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
            ];
        } elseif ($key === 'custom') {
            $preset['badge'] = 'Custom 4.0 CGPA Scale';
        }

        // Preserve backwards compatibility if a user manually has grading_system='cwa' under default ucc preset
        if ($key === 'ucc' && $gradingSystemOverride === 'cwa') {
            $preset['grading_system'] = 'cwa';
            $preset['scale_max'] = 100.0;
            $preset['scale_label'] = '100% Percentage CWA Scale';
            $preset['cutoffs'] = [
                ['min' => 70.00, 'label' => 'First Class', 'short_label' => '1st Class', 'tone' => 'emerald'],
                ['min' => 60.00, 'label' => 'Second Class Upper', 'short_label' => '2nd Upper', 'tone' => 'teal'],
                ['min' => 50.00, 'label' => 'Second Class Lower', 'short_label' => '2nd Lower', 'tone' => 'blue'],
                ['min' => 40.00, 'label' => 'Pass', 'short_label' => 'Pass', 'tone' => 'amber'],
                ['min' => 0.00,  'label' => 'Fail', 'short_label' => 'Fail', 'tone' => 'rose'],
            ];
        }

        return $preset;
    }

    /**
     * Resolve effective preset configuration for a User model.
     *
     * @return array<string, mixed>
     */
    public function getPresetForUser(User $user): array
    {
        return $this->getPreset($user->university_preset ?: 'ucc', $user->grading_system);
    }

    /**
     * Determine whether a grade string represents an Incomplete (IC / I) course.
     */
    public function isIncompleteGrade(?string $grade): bool
    {
        if ($grade === null) {
            return false;
        }

        return in_array(strtoupper(trim($grade)), self::INCOMPLETE_GRADES, true);
    }

    /**
     * Determine whether a grade string represents a failed (E / F) course.
     */
    public function isFailGrade(?string $grade): bool
    {
        if ($grade === null) {
            return false;
        }

        return in_array(strtoupper(trim($grade)), self::FAIL_GRADES, true);
    }

    /**
     * Convert a numeric percentage score (0-100) into letter grade and grade point for the active preset.
     *
     * @return array{grade: string, grade_point: float}
     */
    public function scoreToGradeAndPoint(float $score, string $presetKey = 'ucc'): array
    {
        $preset = $this->getPreset($presetKey);
        $scale = $preset['grade_scale'];
        $clamped = max(0.0, min(100.0, round($score, 2)));

        foreach ($scale as $band) {
            if ($clamped >= $band['min']) {
                return [
                    'grade' => $band['grade'],
                    'grade_point' => $band['point'],
                ];
            }
        }

        return [
            'grade' => $preset['fail_grade'],
            'grade_point' => 0.00,
        ];
    }

    /**
     * Convert a letter grade to its grade point value under the active preset (null for IC / I).
     */
    public function gradeToPoint(?string $grade, string $presetKey = 'ucc'): ?float
    {
        if ($grade === null || $this->isIncompleteGrade($grade)) {
            return null;
        }

        $normalized = strtoupper(trim($grade));
        if ($this->isFailGrade($normalized)) {
            return 0.00;
        }

        $preset = $this->getPreset($presetKey);

        foreach ($preset['grade_scale'] as $band) {
            if ($band['grade'] === $normalized) {
                return $band['point'];
            }
        }

        return null;
    }

    /**
     * Return a representative midpoint percentage score for a letter grade.
     */
    public function gradeToMidpointScore(?string $grade, string $presetKey = 'ucc'): ?float
    {
        if ($grade === null || $this->isIncompleteGrade($grade)) {
            return null;
        }

        $normalized = strtoupper(trim($grade));
        if ($this->isFailGrade($normalized)) {
            return 40.0;
        }

        $preset = $this->getPreset($presetKey);

        foreach ($preset['grade_scale'] as $band) {
            if ($band['grade'] === $normalized) {
                return $band['midpoint'];
            }
        }

        return null;
    }

    /**
     * Resolve total_score, grade, and grade_point from CA/Exam, manual score, or direct grade selection.
     *
     * @return array{ca_score: ?float, exam_score: ?float, total_score: ?float, grade: ?string, grade_point: ?float}
     */
    public function resolveCourseScores(
        int $caWeight,
        ?float $caScore,
        ?float $examScore,
        ?float $manualTotalScore = null,
        ?string $directGrade = null,
        string $presetKey = 'ucc'
    ): array {
        $examWeight = 100 - $caWeight;

        $caScore = $caScore !== null ? max(0.0, min((float) $caWeight, round($caScore, 2))) : null;
        $examScore = $examScore !== null ? max(0.0, min((float) $examWeight, round($examScore, 2))) : null;

        $normalizedDirect = $directGrade !== null && trim($directGrade) !== ''
            ? strtoupper(trim($directGrade))
            : null;

        if ($normalizedDirect !== null && $this->isIncompleteGrade($normalizedDirect)) {
            return [
                'ca_score' => $caScore,
                'exam_score' => null,
                'total_score' => null,
                'grade' => $normalizedDirect === 'I' ? 'I' : 'IC',
                'grade_point' => null,
            ];
        }

        $totalScore = null;

        if ($caScore !== null && $examScore !== null) {
            $totalScore = round(min(100.0, $caScore + $examScore), 2);
        } elseif ($manualTotalScore !== null) {
            $totalScore = max(0.0, min(100.0, round($manualTotalScore, 2)));
        }

        if ($normalizedDirect !== null) {
            $directPoint = $this->gradeToPoint($normalizedDirect, $presetKey);
            if ($directPoint !== null) {
                return [
                    'ca_score' => $caScore,
                    'exam_score' => $examScore,
                    'total_score' => $totalScore,
                    'grade' => $normalizedDirect,
                    'grade_point' => $directPoint,
                ];
            }
        }

        if ($totalScore === null) {
            return [
                'ca_score' => $caScore,
                'exam_score' => $examScore,
                'total_score' => null,
                'grade' => null,
                'grade_point' => null,
            ];
        }

        $resolved = $this->scoreToGradeAndPoint($totalScore, $presetKey);

        return [
            'ca_score' => $caScore,
            'exam_score' => $examScore,
            'total_score' => $totalScore,
            'grade' => $resolved['grade'],
            'grade_point' => $resolved['grade_point'],
        ];
    }

    /**
     * Identify IDs/indices of failed (E / F) courses superseded by a completed Retake / Resit attempt.
     *
     * @param  iterable<int, Course|array<string, mixed>>  $courses
     * @return array<int, int|string>
     */
    public function findSupersededCourseIds(iterable $courses, bool $includeSimulated = false, string $presetKey = 'ucc'): array
    {
        $list = [];
        foreach ($courses as $idx => $course) {
            $isSimulated = (bool) data_get($course, 'is_simulated', false);
            if (! $includeSimulated && $isSimulated) {
                continue;
            }
            $list[] = ['key' => data_get($course, 'id') ?? "idx_{$idx}", 'course' => $course];
        }

        $superseded = [];

        foreach ($list as $entry) {
            $course = $entry['course'];
            $isResitAttempt = (bool) data_get($course, 'is_retake', false) || (bool) data_get($course, 'is_resit', false);
            if (! $isResitAttempt) {
                continue;
            }

            $grade = data_get($course, 'grade');
            $gradePoint = data_get($course, 'grade_point');
            $totalScore = data_get($course, 'total_score');

            if ($this->isIncompleteGrade($grade)) {
                continue;
            }
            if ($gradePoint === null && $totalScore === null && $this->gradeToPoint($grade, $presetKey) === null) {
                continue;
            }

            $explicitTargetId = data_get($course, 'replaces_course_id');
            if ($explicitTargetId !== null) {
                $superseded[$explicitTargetId] = true;

                continue;
            }

            $retakeCode = strtoupper(trim((string) data_get($course, 'code', '')));
            if ($retakeCode === '') {
                continue;
            }

            foreach ($list as $candidate) {
                if ($candidate['key'] === $entry['key'] || isset($superseded[$candidate['key']])) {
                    continue;
                }

                $candCourse = $candidate['course'];
                $candCode = strtoupper(trim((string) data_get($candCourse, 'code', '')));
                $candGrade = strtoupper(trim((string) data_get($candCourse, 'grade', '')));
                $candPoint = data_get($candCourse, 'grade_point');

                $isFailed = $this->isFailGrade($candGrade) || ($candPoint !== null && (float) $candPoint === 0.0);

                if ($candCode === $retakeCode && $isFailed) {
                    $superseded[$candidate['key']] = true;
                    break;
                }
            }
        }

        return array_keys($superseded);
    }

    /**
     * Calculate credit-weighted GPA (4.0 or 5.0 scale depending on preset) over a collection of courses.
     * Dynamically maps course scores/grades to the active preset's point scale so switching universities works seamlessly.
     *
     * @param  iterable<int, Course|array<string, mixed>>  $courses
     */
    public function calculateGpa(
        iterable $courses,
        bool $includeSimulated = false,
        bool $applyRetakeReplacement = true,
        string $presetKey = 'ucc'
    ): ?float {
        $supersededLookup = $applyRetakeReplacement
            ? array_flip($this->findSupersededCourseIds($courses, $includeSimulated, $presetKey))
            : [];

        $totalWeightedPoints = 0.0;
        $totalCredits = 0;

        foreach ($courses as $idx => $course) {
            $key = data_get($course, 'id') ?? "idx_{$idx}";
            if (isset($supersededLookup[$key])) {
                continue;
            }

            if (! $includeSimulated && (bool) data_get($course, 'is_simulated', false)) {
                continue;
            }

            $grade = data_get($course, 'grade');
            if ($this->isIncompleteGrade($grade)) {
                continue;
            }

            $credits = (int) data_get($course, 'credit_hours', 0);
            if ($credits <= 0) {
                continue;
            }

            $totalScore = data_get($course, 'total_score');
            $storedPoint = data_get($course, 'grade_point');

            // Re-evaluate grade point dynamically for the active university preset
            $gradePoint = null;
            if ($totalScore !== null) {
                $gradePoint = $this->scoreToGradeAndPoint((float) $totalScore, $presetKey)['grade_point'];
            } elseif ($grade !== null) {
                $gradePoint = $this->gradeToPoint((string) $grade, $presetKey);
            } elseif ($storedPoint !== null) {
                $gradePoint = (float) $storedPoint;
            }

            if ($gradePoint === null) {
                continue;
            }

            $totalWeightedPoints += $credits * $gradePoint;
            $totalCredits += $credits;
        }

        if ($totalCredits === 0) {
            return null;
        }

        return round($totalWeightedPoints / $totalCredits, 2);
    }

    /**
     * Calculate credit-weighted CWA (percentage scale, raw 0-100% scores) over a collection of courses.
     *
     * @param  iterable<int, Course|array<string, mixed>>  $courses
     */
    public function calculateCwa(
        iterable $courses,
        bool $includeSimulated = false,
        bool $applyRetakeReplacement = true,
        string $presetKey = 'knust'
    ): ?float {
        $supersededLookup = $applyRetakeReplacement
            ? array_flip($this->findSupersededCourseIds($courses, $includeSimulated, $presetKey))
            : [];

        $totalWeightedScore = 0.0;
        $totalCredits = 0;

        foreach ($courses as $idx => $course) {
            $key = data_get($course, 'id') ?? "idx_{$idx}";
            if (isset($supersededLookup[$key])) {
                continue;
            }

            if (! $includeSimulated && (bool) data_get($course, 'is_simulated', false)) {
                continue;
            }

            $grade = data_get($course, 'grade');
            if ($this->isIncompleteGrade($grade)) {
                continue;
            }

            $credits = (int) data_get($course, 'credit_hours', 0);
            if ($credits <= 0) {
                continue;
            }

            $totalScore = data_get($course, 'total_score');
            if ($totalScore === null && $grade !== null) {
                $totalScore = $this->gradeToMidpointScore((string) $grade, $presetKey);
            }

            if ($totalScore === null) {
                continue;
            }

            $totalWeightedScore += $credits * (float) $totalScore;
            $totalCredits += $credits;
        }

        if ($totalCredits === 0) {
            return null;
        }

        return round($totalWeightedScore / $totalCredits, 2);
    }

    /**
     * Compute institutional level-weighted average (e.g. UG 1:1:2:2 FGPA or KNUST 10/20/30/40 Weighted CWA).
     *
     * @param  array<int, float|null>  $levelScores  Map of level (100, 200, 300, 400...) => level GPA or CWA
     */
    public function calculateLevelWeightedScore(array $levelScores, string $presetKey): ?float
    {
        $preset = $this->getPreset($presetKey);
        $weights = $preset['level_weights'] ?? null;

        if (! is_array($weights) || empty($weights)) {
            return null;
        }

        $weightedSum = 0.0;
        $totalWeight = 0.0;

        foreach ($levelScores as $level => $score) {
            if ($score === null) {
                continue;
            }

            $lvl = (int) $level;
            $weight = $weights[$lvl] ?? ($lvl >= 400 ? end($weights) : reset($weights));

            $weightedSum += $weight * $score;
            $totalWeight += $weight;
        }

        if ($totalWeight <= 0) {
            return null;
        }

        return round($weightedSum / $totalWeight, 2);
    }

    /**
     * Determine degree classification using university-specific cutoff boundaries.
     *
     * @return array{label: string, short_label: string, tone: string}
     */
    public function classify(?float $score, string $gradingSystem = 'cgpa', string $presetKey = 'ucc'): array
    {
        if ($score === null) {
            return [
                'label' => 'No Grades Yet',
                'short_label' => 'Pending',
                'tone' => 'slate',
            ];
        }

        $preset = $this->getPreset($presetKey, $gradingSystem);

        foreach ($preset['cutoffs'] as $band) {
            if ($score >= $band['min']) {
                return [
                    'label' => $band['label'],
                    'short_label' => $band['short_label'],
                    'tone' => $band['tone'],
                ];
            }
        }

        return [
            'label' => 'Fail',
            'short_label' => 'Fail',
            'tone' => 'rose',
        ];
    }

    /**
     * Calculate minimum Final Exam score needed to achieve target grades (A, B+, B).
     *
     * @return array{
     *     ca_score: float,
     *     ca_weight: int,
     *     exam_weight: int,
     *     targets: array<int, array{
     *         grade: string,
     *         target_total: int,
     *         needed_exam_score: float,
     *         exam_weight: int,
     *         needed_exam_percent: float,
     *         reachable: bool,
     *         status: string
     *     }>
     * }
     */
    public function calculateTargetExamScores(float $caScore, int $caWeight = 40): array
    {
        $examWeight = max(1, 100 - $caWeight);
        $clampedCa = max(0.0, min((float) $caWeight, round($caScore, 2)));

        $targetGrades = [
            ['grade' => 'A',  'target_total' => 80],
            ['grade' => 'B+', 'target_total' => 75],
            ['grade' => 'B',  'target_total' => 70],
        ];

        $targets = [];

        foreach ($targetGrades as $item) {
            $needed = round($item['target_total'] - $clampedCa, 2);

            if ($needed <= 0) {
                $status = 'secured';
                $reachable = true;
                $neededDisplay = 0.0;
                $neededPercent = 0.0;
            } elseif ($needed > $examWeight) {
                $status = 'unreachable';
                $reachable = false;
                $neededDisplay = $needed;
                $neededPercent = round(($needed / $examWeight) * 100, 1);
            } else {
                $status = 'reachable';
                $reachable = true;
                $neededDisplay = $needed;
                $neededPercent = round(($needed / $examWeight) * 100, 1);
            }

            $targets[] = [
                'grade' => $item['grade'],
                'target_total' => $item['target_total'],
                'needed_exam_score' => $neededDisplay,
                'exam_weight' => $examWeight,
                'needed_exam_percent' => $neededPercent,
                'reachable' => $reachable,
                'status' => $status,
            ];
        }

        return [
            'ca_score' => $clampedCa,
            'ca_weight' => $caWeight,
            'exam_weight' => $examWeight,
            'targets' => $targets,
        ];
    }

    /**
     * Compute target progress metrics for dashboard KPI display.
     *
     * @return array{
     *     target: ?float,
     *     current: ?float,
     *     progress_percent: float,
     *     delta: ?float,
     *     achieved: bool,
     *     scale_max: float
     * }
     */
    public function calculateTargetProgress(?float $currentScore, ?float $targetScore, string $gradingSystem = 'cgpa', string $presetKey = 'ucc'): array
    {
        $preset = $this->getPreset($presetKey, $gradingSystem);
        $scaleMax = (float) $preset['scale_max'];

        if ($targetScore === null || $targetScore <= 0) {
            return [
                'target' => null,
                'current' => $currentScore,
                'progress_percent' => $currentScore !== null ? min(100.0, round(($currentScore / $scaleMax) * 100, 1)) : 0.0,
                'delta' => null,
                'achieved' => false,
                'scale_max' => $scaleMax,
            ];
        }

        if ($currentScore === null) {
            return [
                'target' => round($targetScore, 2),
                'current' => null,
                'progress_percent' => 0.0,
                'delta' => round(-$targetScore, 2),
                'achieved' => false,
                'scale_max' => $scaleMax,
            ];
        }

        $delta = round($currentScore - $targetScore, 2);
        $progress = min(100.0, max(0.0, round(($currentScore / $targetScore) * 100, 1)));

        return [
            'target' => round($targetScore, 2),
            'current' => round($currentScore, 2),
            'progress_percent' => $progress,
            'delta' => $delta,
            'achieved' => $currentScore >= $targetScore,
            'scale_max' => $scaleMax,
        ];
    }

    /**
     * Build a complete multi-level academic summary tailored to the student's university preset.
     *
     * @return array<string, mixed>
     */
    public function buildAcademicSummary(User $user, bool $includeSimulated = false): array
    {
        $preset = $this->getPresetForUser($user);
        $presetKey = $preset['key'];
        $gradingSystem = $preset['grading_system'];

        /** @var Collection<int, AcademicTerm> $terms */
        $terms = $user->academicTerms()
            ->with(['courses' => fn ($query) => $query->orderBy('code')->orderBy('id')])
            ->orderBy('level')
            ->orderBy('semester')
            ->get();

        $allCourses = $terms->flatMap(fn (AcademicTerm $term) => $term->courses);
        $filteredCourses = $includeSimulated
            ? $allCourses
            : $allCourses->filter(fn (Course $course) => ! $course->is_simulated);

        $supersededIds = $this->findSupersededCourseIds($filteredCourses, $includeSimulated, $presetKey);
        $supersededLookup = array_flip($supersededIds);

        $effectiveCourses = $filteredCourses->reject(fn (Course $course) => isset($supersededLookup[$course->id]));

        $completedCourses = $effectiveCourses->filter(fn (Course $course) => $course->isCompleted());
        $incompleteCourses = $effectiveCourses->filter(fn (Course $course) => $course->isIncomplete());
        $inProgressCourses = $effectiveCourses->filter(fn (Course $course) => $course->isInProgress());

        $rawCgpa = $this->calculateGpa($filteredCourses, $includeSimulated, true, $presetKey);
        $rawCwa = $this->calculateCwa($filteredCourses, $includeSimulated, true, $presetKey);

        $completedCreditsFromCourses = (int) $completedCourses->sum('credit_hours');

        // Determine which levels already have logged completed course rows
        $loggedCompletedLevels = [];
        foreach ($terms->groupBy('level') as $lvlKey => $lvlTerms) {
            $lvlFiltered = $lvlTerms
                ->flatMap(fn (AcademicTerm $t) => $t->courses)
                ->filter(fn (Course $c) => ($includeSimulated || ! $c->is_simulated) && ! isset($supersededLookup[$c->id]) && $c->isCompleted());
            if ($lvlFiltered->isNotEmpty()) {
                $loggedCompletedLevels[(int) $lvlKey] = true;
            }
        }

        $priorBaseline = $this->resolvePriorBaseline($user, $loggedCompletedLevels, $gradingSystem);
        $priorCredits = $priorBaseline['credits'];
        $priorNumerator = $priorBaseline['numerator'];

        if ($priorCredits > 0) {
            if ($gradingSystem === 'cwa') {
                $courseWeighted = $rawCwa !== null ? ($rawCwa * $completedCreditsFromCourses) : 0.0;
                $rawCwa = round(($priorNumerator + $courseWeighted) / ($priorCredits + $completedCreditsFromCourses), 2);
            } else {
                $courseWeighted = $rawCgpa !== null ? ($rawCgpa * $completedCreditsFromCourses) : 0.0;
                $rawCgpa = round(($priorNumerator + $courseWeighted) / ($priorCredits + $completedCreditsFromCourses), 2);
            }
        }

        $cumulativeCoursesSoFar = collect();
        $levels = [];
        $levelPrimaryScoresMap = [];

        foreach ($terms->groupBy('level') as $level => $levelTerms) {
            $levelCourses = $levelTerms->flatMap(fn (AcademicTerm $term) => $term->courses);
            $levelFiltered = $includeSimulated
                ? $levelCourses
                : $levelCourses->filter(fn (Course $course) => ! $course->is_simulated);

            $cumulativeCoursesSoFar = $cumulativeCoursesSoFar->merge($levelFiltered);

            $levelGpa = $this->calculateGpa($levelFiltered, $includeSimulated, true, $presetKey);
            $levelCwa = $this->calculateCwa($levelFiltered, $includeSimulated, true, $presetKey);
            $levelPrimary = $gradingSystem === 'cwa' ? $levelCwa : $levelGpa;
            $levelPrimaryScoresMap[(int) $level] = $levelPrimary;

            $cumulativeGpa = $this->calculateGpa($cumulativeCoursesSoFar, $includeSimulated, true, $presetKey);
            $cumulativeCwa = $this->calculateCwa($cumulativeCoursesSoFar, $includeSimulated, true, $presetKey);
            $cumulativeCompletedCreditsSoFar = (int) $cumulativeCoursesSoFar
                ->reject(fn (Course $c) => isset($supersededLookup[$c->id]))
                ->filter(fn (Course $c) => $c->isCompleted())
                ->sum('credit_hours');

            if ($priorCredits > 0) {
                if ($gradingSystem === 'cwa') {
                    $soFarWeighted = $cumulativeCwa !== null ? ($cumulativeCwa * $cumulativeCompletedCreditsSoFar) : 0.0;
                    $cumulativeCwa = round(($priorNumerator + $soFarWeighted) / ($priorCredits + $cumulativeCompletedCreditsSoFar), 2);
                } else {
                    $soFarWeighted = $cumulativeGpa !== null ? ($cumulativeGpa * $cumulativeCompletedCreditsSoFar) : 0.0;
                    $cumulativeGpa = round(($priorNumerator + $soFarWeighted) / ($priorCredits + $cumulativeCompletedCreditsSoFar), 2);
                }
            }

            $cumulativePrimary = $gradingSystem === 'cwa' ? $cumulativeCwa : $cumulativeGpa;

            $termSummaries = $levelTerms->map(function (AcademicTerm $term) use ($gradingSystem, $includeSimulated, $supersededLookup, $presetKey) {
                $courses = $includeSimulated
                    ? $term->courses
                    : $term->courses->filter(fn (Course $course) => ! $course->is_simulated);

                $termGpa = $this->calculateGpa($courses, $includeSimulated, false, $presetKey);
                $termCwa = $this->calculateCwa($courses, $includeSimulated, false, $presetKey);
                $termPrimary = $gradingSystem === 'cwa' ? $termCwa : $termGpa;

                $completed = $courses->filter(fn (Course $course) => $course->isCompleted());
                $inProgress = $courses->filter(fn (Course $course) => $course->isInProgress());

                $courseItems = $term->courses->map(function (Course $course) use ($supersededLookup, $presetKey) {
                    $targetHelper = null;
                    if ($course->isInProgress() && ! $course->isIncomplete() && $course->ca_score !== null) {
                        $targetHelper = $this->calculateTargetExamScores(
                            (float) $course->ca_score,
                            (int) $course->ca_weight
                        );
                    }

                    $displayPoint = $course->isCompleted()
                        ? ($course->total_score !== null
                            ? $this->scoreToGradeAndPoint((float) $course->total_score, $presetKey)['grade_point']
                            : $this->gradeToPoint($course->grade, $presetKey))
                        : null;

                    return [
                        'model' => $course,
                        'display_grade_point' => $displayPoint,
                        'target_helper' => $targetHelper,
                        'is_superseded' => isset($supersededLookup[$course->id]),
                    ];
                })->values();

                return [
                    'term' => $term,
                    'gpa' => $termGpa,
                    'cwa' => $termCwa,
                    'primary_score' => $termPrimary,
                    'classification' => $this->classify($termPrimary, $gradingSystem, $presetKey),
                    'credits_completed' => (int) $completed->sum('credit_hours'),
                    'credits_in_progress' => (int) $inProgress->sum('credit_hours'),
                    'total_credits' => (int) $courses->reject(fn (Course $c) => $c->isIncomplete())->sum('credit_hours'),
                    'completed_count' => $completed->count(),
                    'in_progress_count' => $inProgress->count(),
                    'courses' => $courseItems,
                ];
            })->values();

            $levels[] = [
                'level' => (int) $level,
                'label' => "Level {$level}",
                'weight' => is_array($preset['level_weights']) ? ($preset['level_weights'][(int) $level] ?? end($preset['level_weights'])) : null,
                'gpa' => $levelGpa,
                'cwa' => $levelCwa,
                'primary_score' => $levelPrimary,
                'cumulative_gpa' => $cumulativeGpa,
                'cumulative_cwa' => $cumulativeCwa,
                'cumulative_primary_score' => $cumulativePrimary,
                'classification' => $this->classify($levelPrimary, $gradingSystem, $presetKey),
                'credits_completed' => (int) $levelFiltered->reject(fn (Course $c) => isset($supersededLookup[$c->id]))->filter(fn (Course $c) => $c->isCompleted())->sum('credit_hours'),
                'credits_in_progress' => (int) $levelFiltered->filter(fn (Course $c) => $c->isInProgress())->sum('credit_hours'),
                'total_courses' => $levelFiltered->count(),
                'terms' => $termSummaries,
            ];
        }

        // Inject prior Level 100 / Level 200 averages into weighted presets (UG 1:1:2:2 FGPA, KNUST 10:20:30:40 CWA)
        // automatically whenever individual course rows for those past levels have not been logged
        foreach ($priorBaseline['level_scores'] as $priorLevel => $priorLevelScore) {
            if (! isset($levelPrimaryScoresMap[$priorLevel]) || $levelPrimaryScoresMap[$priorLevel] === null) {
                $levelPrimaryScoresMap[$priorLevel] = $priorLevelScore;
            }
        }
        ksort($levelPrimaryScoresMap);

        // Level-weighted score (UG 1:1:2:2 FGPA or KNUST 10/20/30/40 Weighted CWA)
        $weightedScore = $this->calculateLevelWeightedScore($levelPrimaryScoresMap, $presetKey);
        $rawPrimaryScore = $gradingSystem === 'cwa' ? $rawCwa : $rawCgpa;
        $primaryScore = $weightedScore ?? $rawPrimaryScore;

        $classification = $this->classify($primaryScore, $gradingSystem, $presetKey);
        $targetProgress = $this->calculateTargetProgress(
            $primaryScore,
            $user->target_score !== null ? (float) $user->target_score : null,
            $gradingSystem,
            $presetKey
        );

        $currentTermModel = $terms->firstWhere('is_current', true) ?? $terms->last();
        $currentTermSummary = null;

        if ($currentTermModel) {
            foreach ($levels as $lvl) {
                foreach ($lvl['terms'] as $tSummary) {
                    if ($tSummary['term']->id === $currentTermModel->id) {
                        $currentTermSummary = $tSummary;
                        break 2;
                    }
                }
            }
        }

        return [
            'preset' => $preset,
            'university_preset' => $presetKey,
            'grading_system' => $gradingSystem,
            'scale_label' => $preset['scale_label'],
            'scale_max' => (float) $preset['scale_max'],
            'cgpa' => $rawCgpa,
            'cwa' => $rawCwa,
            'raw_primary_score' => $rawPrimaryScore,
            'weighted_score' => $weightedScore,
            'weighted_metric_label' => $preset['weighted_metric_label'],
            'primary_score' => $primaryScore,
            'classification' => $classification,
            'total_credits_earned' => $completedCreditsFromCourses + $priorCredits,
            'prior_credits' => $priorCredits,
            'prior_baseline' => $priorBaseline,
            'in_progress_credits' => (int) $inProgressCourses->sum('credit_hours'),
            'incomplete_courses_count' => $incompleteCourses->count(),
            'superseded_course_ids' => $supersededIds,
            'total_courses_completed' => $completedCourses->count(),
            'in_progress_courses_count' => $inProgressCourses->count(),
            'target_progress' => $targetProgress,
            'current_term' => $currentTermSummary,
            'levels' => $levels,
            'terms' => $terms,
        ];
    }

    /**
     * Resolve effective prior academic baseline (credits, numerator, and per-level averages)
     * without double-counting past levels that already have individual completed course rows.
     *
     * @param  array<int, bool>  $loggedCompletedLevels
     * @return array{
     *     has_baseline: bool,
     *     credits: int,
     *     numerator: float,
     *     average_score: ?float,
     *     level_scores: array<int, float>,
     *     prior_credits: ?int,
     *     prior_cumulative_score: ?float,
     *     level_100_gpa: ?float,
     *     level_100_credits: ?int,
     *     level_200_gpa: ?float,
     *     level_200_credits: ?int
     * }
     */
    public function resolvePriorBaseline(User $user, array $loggedCompletedLevels, string $gradingSystem = 'cgpa'): array
    {
        $levelScores = [];
        $numerator = 0.0;
        $credits = 0;

        $hasL100Courses = ! empty($loggedCompletedLevels[100]);
        $hasL200Courses = ! empty($loggedCompletedLevels[200]);

        $l100Score = $user->level_100_gpa !== null ? (float) $user->level_100_gpa : null;
        $l100Credits = $user->level_100_credits !== null ? (int) $user->level_100_credits : 0;
        $l200Score = $user->level_200_gpa !== null ? (float) $user->level_200_gpa : null;
        $l200Credits = $user->level_200_credits !== null ? (int) $user->level_200_credits : 0;

        if (! $hasL100Courses && $l100Score !== null) {
            $levelScores[100] = $l100Score;
            if ($l100Credits > 0) {
                $numerator += $l100Score * $l100Credits;
                $credits += $l100Credits;
            }
        }

        if (! $hasL200Courses && $l200Score !== null) {
            $levelScores[200] = $l200Score;
            if ($l200Credits > 0) {
                $numerator += $l200Score * $l200Credits;
                $credits += $l200Credits;
            }
        }

        // Quick Summary fallback (prior_credits + prior_cumulative_score) when past levels are not logged as individual courses
        $priorCreditsRaw = $user->prior_credits !== null ? (int) $user->prior_credits : 0;
        $priorScoreRaw = $user->prior_cumulative_score !== null ? (float) $user->prior_cumulative_score : null;

        $currentLevel = max(100, (int) ($user->current_level ?: 100));
        $hasLoggedAnyPriorLevel = false;
        foreach ($loggedCompletedLevels as $lvl => $present) {
            if ($present && $lvl < $currentLevel) {
                $hasLoggedAnyPriorLevel = true;
                break;
            }
        }

        if ($credits === 0 && ! $hasLoggedAnyPriorLevel && $priorCreditsRaw > 0 && $priorScoreRaw !== null) {
            $numerator = $priorScoreRaw * $priorCreditsRaw;
            $credits = $priorCreditsRaw;

            // Populate weighted level slots when student entered only Quick Summary for Level 200+
            if ($currentLevel >= 200 && ! $hasL100Courses && ! isset($levelScores[100])) {
                $levelScores[100] = $priorScoreRaw;
            }
            if ($currentLevel >= 300 && ! $hasL200Courses && ! isset($levelScores[200])) {
                $levelScores[200] = $priorScoreRaw;
            }
        }

        $avgScore = $credits > 0 ? round($numerator / $credits, 2) : ($priorScoreRaw ?? null);

        return [
            'has_baseline' => $credits > 0 || ! empty($levelScores),
            'credits' => $credits,
            'numerator' => round($numerator, 4),
            'average_score' => $avgScore,
            'level_scores' => $levelScores,
            'prior_credits' => $user->prior_credits !== null ? (int) $user->prior_credits : null,
            'prior_cumulative_score' => $priorScoreRaw,
            'level_100_gpa' => $l100Score,
            'level_100_credits' => $user->level_100_credits !== null ? (int) $user->level_100_credits : null,
            'level_200_gpa' => $l200Score,
            'level_200_credits' => $user->level_200_credits !== null ? (int) $user->level_200_credits : null,
        ];
    }
}
