<?php

namespace Database\Seeders;

use App\Models\AiTutorSession;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Discussion;
use App\Models\SharedMaterial;
use App\Models\User;
use App\Services\GradeCalculationService;
use App\Services\StudyAnalyticsService;
use Carbon\Carbon;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with realistic ScholarPulse Sprint 1 & Sprint 2 data.
     */
    public function run(): void
    {
        $gradeService = app(GradeCalculationService::class);
        $analyticsService = app(StudyAnalyticsService::class);

        $student = User::updateOrCreate(
            ['email' => 'demo@scholarpulse.edu.gh'],
            [
                'name' => 'Kwame Asante',
                'password' => Hash::make('password'),
                'avatar_path' => null,
                'institution' => 'University of Cape Coast',
                'program_of_study' => 'B.Sc. Computer Science & Mathematics',
                'bio' => 'Level 300 CS & Math • Algorithms, Distributed Systems & Applied Calculus enthusiast.',
                'show_level_publicly' => true,
                'share_progress_with_peers' => true,
                'study_streak_days' => 4,
                'last_studied_date' => Carbon::today()->toDateString(),
                'grading_system' => 'cgpa',
                'current_level' => 300,
                'target_score' => 3.60,
                'onboarding_completed' => true,
            ]
        );
        $student->email_verified_at = now();
        $student->save();

        // Clear existing seeded records if re-running without migrate:fresh
        $student->aiTutorSessions()->delete();
        $student->classSchedules()->delete();
        $student->userNotifications()->delete();
        $student->studySessions()->delete();
        $student->examSchedules()->delete();
        $student->studyPlans()->delete();
        $student->academicTerms()->delete();

        $curriculum = [
            [
                'level' => 100,
                'semester' => 1,
                'academic_year' => '2024/2025',
                'is_current' => false,
                'courses' => [
                    ['code' => 'CSC 101', 'title' => 'Introduction to Computing', 'credits' => 3, 'ca_weight' => 40, 'ca' => 34.0, 'exam' => 49.0],
                    ['code' => 'MAT 101', 'title' => 'Algebra & Trigonometry', 'credits' => 3, 'ca_weight' => 40, 'ca' => 31.0, 'exam' => 46.0],
                    ['code' => 'STA 101', 'title' => 'Introductory Statistics', 'credits' => 3, 'ca_weight' => 40, 'ca' => 29.0, 'exam' => 43.0],
                    ['code' => 'PHY 101', 'title' => 'General Physics I', 'credits' => 3, 'ca_weight' => 40, 'ca' => 30.0, 'exam' => 46.0],
                    ['code' => 'CMS 107', 'title' => 'Communicative Skills I', 'credits' => 3, 'ca_weight' => 40, 'ca' => 35.0, 'exam' => 48.0],
                ],
            ],
            [
                'level' => 100,
                'semester' => 2,
                'academic_year' => '2024/2025',
                'is_current' => false,
                'courses' => [
                    ['code' => 'CSC 102', 'title' => 'Programming Fundamentals', 'credits' => 3, 'ca_weight' => 40, 'ca' => 36.0, 'exam' => 51.0],
                    ['code' => 'MAT 102', 'title' => 'Calculus I', 'credits' => 3, 'ca_weight' => 40, 'ca' => 33.0, 'exam' => 48.0],
                    ['code' => 'STA 102', 'title' => 'Probability Theory', 'credits' => 3, 'ca_weight' => 40, 'ca' => 31.0, 'exam' => 45.0],
                    ['code' => 'PHY 102', 'title' => 'General Physics II', 'credits' => 3, 'ca_weight' => 40, 'ca' => 28.0, 'exam' => 43.0],
                    ['code' => 'CMS 108', 'title' => 'Communicative Skills II', 'credits' => 3, 'ca_weight' => 40, 'ca' => 33.0, 'exam' => 49.0],
                ],
            ],
            [
                'level' => 200,
                'semester' => 1,
                'academic_year' => '2025/2026',
                'is_current' => false,
                'courses' => [
                    ['code' => 'CSC 201', 'title' => 'Object-Oriented Programming', 'credits' => 3, 'ca_weight' => 40, 'ca' => 35.0, 'exam' => 50.0],
                    ['code' => 'CSC 203', 'title' => 'Discrete Mathematics', 'credits' => 3, 'ca_weight' => 40, 'ca' => 32.0, 'exam' => 48.0],
                    ['code' => 'MAT 201', 'title' => 'Linear Algebra I', 'credits' => 3, 'ca_weight' => 40, 'ca' => 30.0, 'exam' => 46.0],
                    ['code' => 'CSC 205', 'title' => 'Computer Organization & Architecture', 'credits' => 3, 'ca_weight' => 40, 'ca' => 28.0, 'exam' => 45.0],
                    ['code' => 'STA 203', 'title' => 'Statistical Inference', 'credits' => 3, 'ca_weight' => 30, 'ca' => 24.0, 'exam' => 54.0],
                ],
            ],
            [
                'level' => 200,
                'semester' => 2,
                'academic_year' => '2025/2026',
                'is_current' => false,
                'courses' => [
                    ['code' => 'CSC 202', 'title' => 'Database Management Systems', 'credits' => 3, 'ca_weight' => 40, 'ca' => 36.0, 'exam' => 52.0],
                    ['code' => 'CSC 204', 'title' => 'Operating Systems', 'credits' => 3, 'ca_weight' => 40, 'ca' => 32.0, 'exam' => 49.0],
                    ['code' => 'MAT 202', 'title' => 'Differential Equations', 'credits' => 3, 'ca_weight' => 40, 'ca' => 29.0, 'exam' => 46.0],
                    ['code' => 'CSC 206', 'title' => 'Software Engineering I', 'credits' => 3, 'ca_weight' => 40, 'ca' => 34.0, 'exam' => 49.0],
                    ['code' => 'INF 208', 'title' => 'Human-Computer Interaction', 'credits' => 3, 'ca_weight' => 30, 'ca' => 25.0, 'exam' => 57.0],
                ],
            ],
            [
                'level' => 300,
                'semester' => 1,
                'academic_year' => '2026/2027',
                'is_current' => true,
                'courses' => [
                    ['code' => 'CSC 319', 'title' => 'Data Structures & Algorithms', 'credits' => 3, 'ca_weight' => 40, 'ca' => 34.0, 'exam' => null],
                    ['code' => 'MAT 301', 'title' => 'Advanced Calculus I', 'credits' => 3, 'ca_weight' => 40, 'ca' => 18.0, 'exam' => null],
                    ['code' => 'CSC 311', 'title' => 'Computer Networks & Security', 'credits' => 3, 'ca_weight' => 40, 'ca' => 31.0, 'exam' => null],
                    ['code' => 'CSC 315', 'title' => 'Artificial Intelligence Fundamentals', 'credits' => 3, 'ca_weight' => 30, 'ca' => 25.0, 'exam' => null],
                    ['code' => 'CSC 307', 'title' => 'Web Application Architecture', 'credits' => 3, 'ca_weight' => 40, 'ca' => 35.0, 'exam' => 50.0],
                ],
            ],
        ];

        /** @var array<string, Course> $seededCourses */
        $seededCourses = [];

        foreach ($curriculum as $termData) {
            $term = $student->academicTerms()->create([
                'level' => $termData['level'],
                'semester' => $termData['semester'],
                'academic_year' => $termData['academic_year'],
                'is_current' => $termData['is_current'],
            ]);

            foreach ($termData['courses'] as $c) {
                $resolved = $gradeService->resolveCourseScores(
                    $c['ca_weight'],
                    $c['ca'],
                    $c['exam'],
                    null
                );

                $course = $term->courses()->create([
                    'code' => $c['code'],
                    'title' => $c['title'],
                    'credit_hours' => $c['credits'],
                    'ca_weight' => $c['ca_weight'],
                    'ca_score' => $resolved['ca_score'],
                    'exam_score' => $resolved['exam_score'],
                    'total_score' => $resolved['total_score'],
                    'grade' => $resolved['grade'],
                    'grade_point' => $resolved['grade_point'],
                    'is_simulated' => false,
                ]);

                $seededCourses[$c['code']] = $course;
            }
        }

        // --- Sprint 2 Seed Data: Study Plans, Milestones, Exam Schedules & Study Sessions ---
        $csc319 = $seededCourses['CSC 319'];
        $mat301 = $seededCourses['MAT 301'];
        $csc311 = $seededCourses['CSC 311'];

        // Study Plan 1: CSC 319 - Data Structures & Algorithms (12 weekly milestones, ~42% completed -> triggers Behind Schedule risk badge)
        $cscPlan = $student->studyPlans()->create([
            'course_id' => $csc319->id,
            'title' => 'CSC 319 — Data Structures Semester Study Plan',
            'target_weekly_hours' => 5.0,
            'progress_percent' => 0,
        ]);

        $cscTopics = [
            [1, 'Week 1: Asymptotic Analysis & Big-O Notation', true, 75, 'Mastered O, Omega, Theta bounds and recurrence trees.'],
            [2, 'Week 2: Arrays, Dynamic Arrays & Linked Lists', true, 50, 'Implemented singly & doubly linked lists in C++/Python.'],
            [3, 'Week 3: Stacks, Queues & Priority Queues', true, 50, 'Reviewed infix-to-postfix conversion and circular buffers.'],
            [4, 'Week 4: Trees, Binary Search Trees & Heaps', true, 75, 'Completed BST insertion/deletion and binary heapify proofs.'],
            [5, 'Week 5: Balanced Trees (AVL & Red-Black Trees)', true, 50, 'Practiced LL, RR, LR, RL rotation cases.'],
            [6, 'Week 6: Hashing, Hash Tables & Collision Resolution', false, 25, 'Finish open addressing vs separate chaining complexity table.'],
            [7, 'Week 7: Mid-Semester Review & Algorithm Drills', false, 0, 'Timed past mid-sem questions from 2023–2025.'],
            [8, 'Week 8: Graph Representations, BFS & DFS', false, 0, 'Adjacency list vs matrix trade-offs and topological sort.'],
            [9, 'Week 9: Shortest Paths (Dijkstra & Bellman-Ford)', false, 0, 'Focus on priority queue relaxation steps.'],
            [10, 'Week 10: Minimum Spanning Trees (Kruskal & Prim)', false, 0, 'Review Union-Find with path compression.'],
            [11, 'Week 11: Divide & Conquer and Dynamic Programming', false, 0, 'Knapsack, LCS, and memoization vs tabulation.'],
            [12, 'Week 12: Final Revision & Past Exam Synthesis', false, 0, 'Full 2-hour mock exam under timed conditions.'],
        ];

        $cscMilestones = [];
        foreach ($cscTopics as $idx => [$week, $title, $done, $mins, $notes]) {
            $cscMilestones[$week] = $cscPlan->milestones()->create([
                'week_number' => $week,
                'topic_title' => $title,
                'notes' => $notes,
                'is_completed' => $done,
                'completed_at' => $done ? now()->subDays(14 - $week) : null,
                'minutes_logged' => $mins,
                'sort_order' => $idx,
            ]);
        }
        $cscPlan->recalculateProgress();

        // Study Plan 2: MAT 301 - Advanced Calculus I (12 weekly milestones, 7/12 = 58% completed)
        $matPlan = $student->studyPlans()->create([
            'course_id' => $mat301->id,
            'title' => 'MAT 301 — Advanced Calculus I Study Plan',
            'target_weekly_hours' => 4.5,
            'progress_percent' => 0,
        ]);

        $matTopics = [
            [1, 'Week 1: Real Number System & Completeness Axiom', true, 50, 'Supremum, infimum, and Archimedean property proofs.'],
            [2, 'Week 2: Sequences, Limits & Bolzano-Weierstrass', true, 50, 'Cauchy sequences and monotone convergence theorem.'],
            [3, 'Week 3: Infinite Series & Convergence Tests', true, 50, 'Ratio, root, integral, and alternating series tests.'],
            [4, 'Week 4: Continuity & Uniform Continuity', true, 25, 'Epsilon-delta proofs and Heine-Cantor theorem.'],
            [5, 'Week 5: Differentiability & Mean Value Theorems', true, 50, 'Rolle, Lagrange, Cauchy MVT, and Taylor expansions.'],
            [6, 'Week 6: Multivariable Functions & Partial Derivatives', true, 25, 'Directional derivatives, gradients, and chain rule.'],
            [7, 'Week 7: Mid-Semester Problem Set & Consolidation', true, 50, 'Completed mid-sem revision sheet.'],
            [8, 'Week 8: Jacobians, Implicit & Inverse Function Theorems', false, 0, 'Practice Jacobian determinant transformations.'],
            [9, 'Week 9: Multiple Integrals & Change of Variables', false, 0, 'Fubini theorem, polar, cylindrical, and spherical coordinates.'],
            [10, 'Week 10: Line Integrals & Green’s Theorem', false, 0, 'Conservative vector fields and path independence.'],
            [11, 'Week 11: Surface Integrals, Stokes & Divergence Theorems', false, 0, 'Flux computations across closed surfaces.'],
            [12, 'Week 12: Final Exam Past Papers & Theorem Drill', false, 0, 'Compile one-page theorem summary and complete 3 past papers.'],
        ];

        $matMilestones = [];
        foreach ($matTopics as $idx => [$week, $title, $done, $mins, $notes]) {
            $matMilestones[$week] = $matPlan->milestones()->create([
                'week_number' => $week,
                'topic_title' => $title,
                'notes' => $notes,
                'is_completed' => $done,
                'completed_at' => $done ? now()->subDays(12 - $week) : null,
                'minutes_logged' => $mins,
                'sort_order' => $idx,
            ]);
        }
        $matPlan->recalculateProgress();

        // Three Upcoming Exam Schedules (Mid-Sem & Finals)
        $upcomingExams = [
            [
                'course' => $csc319,
                'exam_type' => 'midsem',
                'exam_date' => Carbon::now()->addDays(4)->setTime(9, 0),
                'venue' => 'NLT 6',
            ],
            [
                'course' => $mat301,
                'exam_type' => 'midsem',
                'exam_date' => Carbon::now()->addDays(6)->setTime(14, 0),
                'venue' => 'Science Lecture Theatre (SLT)',
            ],
            [
                'course' => $csc311,
                'exam_type' => 'final',
                'exam_date' => Carbon::now()->addDays(24)->setTime(8, 30),
                'venue' => 'New Examination Centre (NEC)',
            ],
        ];

        foreach ($upcomingExams as $ex) {
            $student->examSchedules()->create([
                'course_id' => $ex['course']->id,
                'exam_type' => $ex['exam_type'],
                'exam_date' => $ex['exam_date'],
                'venue' => $ex['venue'],
                'priority_score' => $analyticsService->computeExamPriorityScore(
                    $ex['exam_date'],
                    $ex['course']->credit_hours,
                    $ex['exam_type']
                ),
            ]);
        }

        // Sample Pomodoro Study Sessions over recent days (builds a live 4-day streak + weekly chart)
        $sampleSessions = [
            [$csc319->id, $cscMilestones[6]->id, 25, Carbon::today()],
            [$mat301->id, $matMilestones[7]->id, 50, Carbon::today()],
            [$csc319->id, $cscMilestones[5]->id, 50, Carbon::today()->subDay()],
            [$csc319->id, $cscMilestones[4]->id, 25, Carbon::today()->subDays(2)],
            [$mat301->id, $matMilestones[6]->id, 25, Carbon::today()->subDays(2)],
            [$csc319->id, $cscMilestones[4]->id, 50, Carbon::today()->subDays(3)],
            [$mat301->id, $matMilestones[5]->id, 50, Carbon::today()->subDays(5)],
        ];

        foreach ($sampleSessions as [$courseId, $milestoneId, $mins, $date]) {
            $student->studySessions()->create([
                'course_id' => $courseId,
                'study_milestone_id' => $milestoneId,
                'duration_minutes' => $mins,
                'session_date' => $date->toDateString(),
            ]);
        }

        // --- Sprint 3 Seed Data: Cached Course Resources, Peer Discussions & Past Questions Vault ---
        $peer = User::updateOrCreate(
            ['email' => 'ama.mensah@scholarpulse.edu.gh'],
            [
                'name' => 'Ama Mensah',
                'password' => Hash::make('password'),
                'institution' => 'University of Cape Coast',
                'program_of_study' => 'B.Sc. Computer Science & Mathematics',
                'bio' => 'Level 300 CS & Math • Loves Real Analysis proofs, AVL trees, and peer study groups.',
                'show_level_publicly' => true,
                'share_progress_with_peers' => false,
                'study_streak_days' => 7,
                'last_studied_date' => Carbon::today()->toDateString(),
                'grading_system' => 'cgpa',
                'current_level' => 300,
                'target_score' => 3.70,
                'onboarding_completed' => true,
            ]
        );
        $peer->email_verified_at = now();
        $peer->save();

        CourseResource::whereIn('normalized_course_code', ['CSC 319', 'MAT 301'])->delete();
        Discussion::whereIn('normalized_course_code', ['CSC 319', 'MAT 301', 'CSC 311'])->delete();
        SharedMaterial::whereIn('normalized_course_code', ['CSC 319', 'MAT 301'])->delete();

        $seededResources = [
            [
                'normalized_course_code' => 'CSC 319',
                'course_title' => 'Data Structures & Algorithms',
                'title' => 'Open Data Structures (An Introduction) — Full Open-Access Textbook PDF',
                'description' => 'Author: Pat Morin • Complete university textbook covering arrays, linked lists, trees, heaps, hash tables, and graph algorithms.',
                'resource_type' => 'textbook',
                'url' => 'https://opendatastructures.org/ods-cpp.pdf',
                'youtube_video_id' => null,
                'thumbnail_url' => null,
                'source' => 'Internet Archive / Open Library',
                'is_open_access' => true,
                'upvotes' => 18,
            ],
            [
                'normalized_course_code' => 'CSC 319',
                'course_title' => 'Data Structures & Algorithms',
                'title' => 'MIT 6.006 Introduction to Algorithms — Lecture 1: Algorithms & Computation',
                'description' => 'Full MIT OpenCourseWare university lecture on asymptotic complexity, data structures, and algorithmic efficiency.',
                'resource_type' => 'video',
                'url' => 'https://www.youtube.com/watch?v=ZA-tUyM_y7s',
                'youtube_video_id' => 'ZA-tUyM_y7s',
                'thumbnail_url' => 'https://img.youtube.com/vi/ZA-tUyM_y7s/hqdefault.jpg',
                'source' => 'MIT OpenCourseWare',
                'is_open_access' => true,
                'upvotes' => 24,
            ],
            [
                'normalized_course_code' => 'CSC 319',
                'course_title' => 'Data Structures & Algorithms',
                'title' => 'Data Structures Easy to Advanced Course — Full University Lecture',
                'description' => 'Comprehensive lecture covering dynamic arrays, linked lists, binary search trees, AVL rotations, and Dijkstra.',
                'resource_type' => 'video',
                'url' => 'https://www.youtube.com/watch?v=RBSGKlAvoiM',
                'youtube_video_id' => 'RBSGKlAvoiM',
                'thumbnail_url' => 'https://img.youtube.com/vi/RBSGKlAvoiM/hqdefault.jpg',
                'source' => 'freeCodeCamp.org',
                'is_open_access' => true,
                'upvotes' => 16,
            ],
            [
                'normalized_course_code' => 'MAT 301',
                'course_title' => 'Advanced Calculus I',
                'title' => 'Basic Analysis I: Introduction to Real Analysis — Open-Access PDF',
                'description' => 'Author: Jiří Lebl • Open-access textbook on completeness, sequences, series convergence tests, uniform continuity, and differentiability.',
                'resource_type' => 'textbook',
                'url' => 'https://www.jirka.org/ra/realanal.pdf',
                'youtube_video_id' => null,
                'thumbnail_url' => null,
                'source' => 'OpenAlex Open Access',
                'is_open_access' => true,
                'upvotes' => 15,
            ],
            [
                'normalized_course_code' => 'MAT 301',
                'course_title' => 'Advanced Calculus I',
                'title' => 'Real Analysis & Advanced Calculus — Full University Lecture Series',
                'description' => 'Rigorous university lectures on completeness, sequences, Cauchy convergence, and multivariable calculus.',
                'resource_type' => 'video',
                'url' => 'https://www.youtube.com/watch?v=sqEyWLGvvdw',
                'youtube_video_id' => 'sqEyWLGvvdw',
                'thumbnail_url' => 'https://img.youtube.com/vi/sqEyWLGvvdw/hqdefault.jpg',
                'source' => 'Harvey Mudd Math',
                'is_open_access' => true,
                'upvotes' => 11,
            ],
        ];

        $createdResources = [];
        foreach ($seededResources as $res) {
            $createdResources[] = CourseResource::create($res);
        }

        // Bookmark first two resources for demo student & link them to Week 1 of CSC 319 Study Plan
        $student->bookmarkedResources()->sync([$createdResources[0]->id, $createdResources[1]->id]);
        $cscMilestones[1]->resources()->syncWithoutDetaching([$createdResources[0]->id, $createdResources[1]->id]);

        // Three realistic Discussions with Replies (one Verified Solution)
        $disc1 = $student->discussions()->create([
            'normalized_course_code' => 'CSC 319',
            'tag' => 'question',
            'title' => 'When do we use Left-Right (LR) vs Single Right rotation in AVL trees?',
            'body' => 'I keep mixing up the balance factor signs during AVL insertion. If a node has balance factor +2 and its left child has balance factor -1, which two rotations restore balance?',
            'upvotes' => 14,
            'is_resolved' => true,
        ]);

        $disc1->replies()->create([
            'user_id' => $peer->id,
            'body' => "Great question! When the parent has balance factor +2 (left-heavy) and the left child has balance factor -1 (right-heavy), you have a Left-Right (LR) zig-zag case:\n1. Perform a Left Rotation on the left child first (turns it into a straight Left-Left line).\n2. Perform a Right Rotation on the unbalanced parent.\nQuick memory tip: opposite signs (+2, -1 or -2, +1) ALWAYS need a double rotation!",
            'upvotes' => 19,
            'is_verified_solution' => true,
        ]);

        $disc2 = $peer->discussions()->create([
            'normalized_course_code' => 'MAT 301',
            'tag' => 'exam_tip',
            'title' => 'High-yield Mid-Sem Checklist: Sequences, Cauchy Criterion & Uniform Continuity',
            'body' => 'Based on the last 3 UCC MAT 301 mid-semester papers, expect at least one epsilon-delta uniform continuity proof and one Ratio vs Root test comparison. Make sure you know why f(x) = x^2 is NOT uniformly continuous on R!',
            'upvotes' => 21,
            'is_resolved' => false,
        ]);

        $disc2->replies()->create([
            'user_id' => $student->id,
            'body' => 'Thanks Ama! Also worth memorizing the exact statement of Bolzano-Weierstrass since lecturers love asking for the bounded-sequence proof in Section B.',
            'upvotes' => 7,
            'is_verified_solution' => false,
        ]);

        $disc3 = $student->discussions()->create([
            'normalized_course_code' => 'CSC 311',
            'tag' => 'study_group',
            'title' => 'Saturday Subnetting & TCP Congestion Control Study Session at Main Library',
            'body' => 'Forming a 2-hour group drill on VLSM subnetting and TCP Reno slow-start / AIMD graphs before next week’s quiz. Drop a reply if you want to join at 10:00 AM!',
            'upvotes' => 8,
            'is_resolved' => false,
        ]);

        $disc3->replies()->create([
            'user_id' => $peer->id,
            'body' => 'Count me in! I will bring the worked VLSM worksheet from last semester.',
            'upvotes' => 4,
            'is_verified_solution' => false,
        ]);

        // Two Sample Shared Materials in the Past Questions Vault (with real downloadable files)
        $cscPqPath = 'shared_materials/csc319_2025_past_questions.txt';
        $matNotesPath = 'shared_materials/mat301_2025_summary_sheet.txt';

        $cscContent = "UNIVERSITY OF CAPE COAST — CSC 319: DATA STRUCTURES & ALGORITHMS (2025/2026)\n"
            ."SECTION A (Answer All):\n1. Derive the worst-case time complexity of Quicksort vs Mergesort.\n"
            ."2. Insert [30, 10, 20, 40, 50, 25] sequentially into an initially empty AVL tree.\n"
            ."3. Trace Dijkstra's shortest-path algorithm from vertex S using a binary min-heap.\n";

        $matContent = "UNIVERSITY OF CAPE COAST — MAT 301: ADVANCED CALCULUS I SUMMARY SHEET\n"
            ."- Completeness Axiom: Every non-empty subset of R bounded above has a supremum.\n"
            ."- Cauchy Criterion: A sequence in R converges iff it is Cauchy.\n"
            ."- Heine-Cantor: Every continuous function on a compact interval [a, b] is uniformly continuous.\n";

        Storage::disk('public')->put($cscPqPath, $cscContent);
        Storage::disk('public')->put($matNotesPath, $matContent);

        SharedMaterial::create([
            'user_id' => $peer->id,
            'normalized_course_code' => 'CSC 319',
            'institution' => 'University of Cape Coast',
            'academic_year' => '2025/2026',
            'material_type' => 'past_question',
            'title' => 'CSC 319 End-of-Semester Examination Past Questions (2025/2026)',
            'file_path' => $cscPqPath,
            'file_size_kb' => max(1, (int) ceil(strlen($cscContent) / 1024)),
            'downloads_count' => 42,
            'upvotes' => 17,
        ]);

        SharedMaterial::create([
            'user_id' => $student->id,
            'normalized_course_code' => 'MAT 301',
            'institution' => 'University of Cape Coast',
            'academic_year' => '2025/2026',
            'material_type' => 'summary_sheet',
            'title' => 'MAT 301 Mid-Sem Theorems & Convergence Tests Summary Sheet',
            'file_path' => $matNotesPath,
            'file_size_kb' => max(1, (int) ceil(strlen($matContent) / 1024)),
            'downloads_count' => 29,
            'upvotes' => 13,
        ]);

        // Sample In-App Notifications for Demo Student
        $student->userNotifications()->createMany([
            [
                'type' => 'discussion_reply',
                'title' => 'Ama Mensah replied to your CSC 311 thread',
                'message' => 'Count me in! I will bring the worked VLSM worksheet from last semester.',
                'action_url' => '/hub?tab=discussions&course=CSC+311',
                'read_at' => null,
            ],
            [
                'type' => 'verified_solution',
                'title' => 'Your MAT 301 tip was appreciated by classmates',
                'message' => 'Your Bolzano-Weierstrass note on MAT 301 received 7 upvotes from peers.',
                'action_url' => '/hub?tab=discussions&course=MAT+301',
                'read_at' => null,
            ],
        ]);

        // --- Sprint 4 Seed Data: Weekly Timetable, Weekend Catch-Up Queue & Saved AI Tutor Sessions ---
        $csc315 = $seededCourses['CSC 315'];
        $csc307 = $seededCourses['CSC 307'];

        $timetableSlots = [
            ['course_id' => $csc319->id, 'day_of_week' => 'Monday', 'start_time' => '08:30:00', 'end_time' => '10:30:00', 'venue' => 'NLT 6', 'lecturer_name' => 'Dr. K. Boateng', 'class_type' => 'Lecture', 'color_tag' => 'teal'],
            ['course_id' => $mat301->id, 'day_of_week' => 'Monday', 'start_time' => '13:30:00', 'end_time' => '15:30:00', 'venue' => 'LT 20', 'lecturer_name' => 'Prof. E. Owusu', 'class_type' => 'Lecture', 'color_tag' => 'navy'],
            ['course_id' => $csc311->id, 'day_of_week' => 'Tuesday', 'start_time' => '09:30:00', 'end_time' => '11:30:00', 'venue' => 'NLT 4', 'lecturer_name' => 'Dr. A. Tetteh', 'class_type' => 'Lecture', 'color_tag' => 'indigo'],
            ['course_id' => $csc319->id, 'day_of_week' => 'Tuesday', 'start_time' => '14:00:00', 'end_time' => '16:00:00', 'venue' => 'CS Lab 1', 'lecturer_name' => 'TA Kwesi Mensah', 'class_type' => 'Lab', 'color_tag' => 'teal'],
            ['course_id' => $csc315->id, 'day_of_week' => 'Wednesday', 'start_time' => '08:30:00', 'end_time' => '10:30:00', 'venue' => 'LT 20', 'lecturer_name' => 'Dr. S. Appiah', 'class_type' => 'Lecture', 'color_tag' => 'emerald'],
            ['course_id' => $mat301->id, 'day_of_week' => 'Wednesday', 'start_time' => '15:30:00', 'end_time' => '17:00:00', 'venue' => 'Science Block 14', 'lecturer_name' => 'TA Abena Osei', 'class_type' => 'Tutorial', 'color_tag' => 'amber'],
            ['course_id' => $csc307->id, 'day_of_week' => 'Thursday', 'start_time' => '10:30:00', 'end_time' => '12:30:00', 'venue' => 'NLT 6', 'lecturer_name' => 'Dr. F. Addo', 'class_type' => 'Lecture', 'color_tag' => 'navy'],
            ['course_id' => $csc311->id, 'day_of_week' => 'Thursday', 'start_time' => '14:30:00', 'end_time' => '16:30:00', 'venue' => 'CS Lab 1', 'lecturer_name' => 'TA Samuel Nkrumah', 'class_type' => 'Lab', 'color_tag' => 'indigo'],
            ['course_id' => $csc319->id, 'day_of_week' => 'Friday', 'start_time' => '09:00:00', 'end_time' => '10:30:00', 'venue' => 'NLT 6', 'lecturer_name' => 'Dr. K. Boateng', 'class_type' => 'Tutorial', 'color_tag' => 'teal'],
            ['course_id' => $csc315->id, 'day_of_week' => 'Friday', 'start_time' => '13:00:00', 'end_time' => '14:30:00', 'venue' => 'LT 20', 'lecturer_name' => 'Dr. S. Appiah', 'class_type' => 'Discussion', 'color_tag' => 'emerald'],
        ];

        foreach ($timetableSlots as $slot) {
            ClassSchedule::create(array_merge(['user_id' => $student->id], $slot));
        }

        // Two Deferred Milestones in the Weekend Catch-Up Queue
        $weekendDate = Carbon::now()->next(Carbon::SATURDAY)->toDateString();
        $cscMilestones[6]->update([
            'is_catchup' => true,
            'catchup_target_date' => $weekendDate,
        ]);
        $matMilestones[8]->update([
            'is_catchup' => true,
            'catchup_target_date' => $weekendDate,
        ]);

        // Two Saved AI Tutor Sessions (1 Step-by-Step Tutor Thread + 1 Completed Quiz Drill)
        $sampleQuizQuestions = [
            [
                'id' => 1,
                'type' => 'mcq',
                'type_label' => 'Conceptual MCQ',
                'question' => 'In MAT 301, which axiom guarantees that every non-empty subset of R bounded above has a least upper bound?',
                'options' => ['Commutative Axiom', 'Completeness Axiom', 'Triangle Inequality', 'Chain Rule'],
                'correct_index' => 1,
                'correct_answer' => 'Completeness Axiom',
                'explanation' => 'The Completeness Axiom of R guarantees a supremum exists for every non-empty bounded-above set.',
            ],
            [
                'id' => 2,
                'type' => 'mcq',
                'type_label' => 'Conceptual MCQ',
                'question' => 'In R, a sequence converges if and only if it is:',
                'options' => ['Strictly increasing', 'A Cauchy sequence', 'Unbounded above', 'Alternating in sign'],
                'correct_index' => 1,
                'correct_answer' => 'A Cauchy sequence',
                'explanation' => 'In the complete metric space R, convergence is equivalent to the Cauchy criterion.',
            ],
            [
                'id' => 3,
                'type' => 'mcq',
                'type_label' => 'Conceptual MCQ',
                'question' => 'Every continuous function on a closed and bounded interval [a, b] is:',
                'options' => ['Constant', 'Linear', 'Uniformly continuous', 'Differentiable everywhere'],
                'correct_index' => 2,
                'correct_answer' => 'Uniformly continuous',
                'explanation' => 'By the Heine-Cantor theorem, continuity on a compact interval implies uniform continuity.',
            ],
            [
                'id' => 4,
                'type' => 'problem',
                'type_label' => 'Problem Solving',
                'question' => 'Evaluate lim(n->inf) (3n^2 + 5n - 1) / (2n^2 + 7).',
                'options' => ['0', '5/7', '3/2', 'Infinity'],
                'correct_index' => 2,
                'correct_answer' => '3/2',
                'explanation' => 'Divide numerator and denominator by n^2 to get (3 + 5/n - 1/n^2) / (2 + 7/n^2) -> 3/2.',
            ],
            [
                'id' => 5,
                'type' => 'problem',
                'type_label' => 'Problem Solving',
                'question' => 'What does the Bolzano-Weierstrass theorem guarantee for every bounded sequence in R?',
                'options' => ['The sequence converges', 'It contains a convergent subsequence', 'All terms are rational', 'Its limit is zero'],
                'correct_index' => 1,
                'correct_answer' => 'It contains a convergent subsequence',
                'explanation' => 'Boundedness always guarantees at least one convergent subsequence.',
            ],
        ];

        AiTutorSession::create([
            'user_id' => $student->id,
            'course_id' => $csc319->id,
            'topic_title' => 'Balanced Trees (AVL & Red-Black Trees)',
            'mode' => 'tutor',
            'messages_json' => [
                [
                    'role' => 'user',
                    'content' => 'Walk through a solved exam question on AVL Left-Right rotation.',
                    'timestamp' => '10:15 AM',
                ],
                [
                    'role' => 'assistant',
                    'content' => "### Solved Exam Walkthrough — AVL Left-Right Rotation (CSC 319)\n\n**Problem:** Insert `[30, 10, 20]` into an empty AVL tree.\n- **Step 1:** Insert `30`, then `10` (left of 30), then `20` (right of 10). Node `30` now has balance factor `+2`, and left child `10` has balance factor `-1` (Left-Right zig-zag).\n- **Step 2:** Left-rotate at node `10` so `20` moves above `10`, then Right-rotate at node `30` so `20` becomes the balanced root with children `10` and `30`.\n- **Step 3:** Height stays `O(log n)`, keeping search, insert, and delete guaranteed `O(log n)`.",
                    'timestamp' => '10:15 AM',
                ],
            ],
            'last_quiz_score' => null,
        ]);

        AiTutorSession::create([
            'user_id' => $student->id,
            'course_id' => $mat301->id,
            'topic_title' => 'Sequences, Limits & Bolzano-Weierstrass',
            'mode' => 'quiz',
            'messages_json' => [
                'questions' => $sampleQuizQuestions,
                'answers' => [1, 1, 2, 2, 0],
            ],
            'last_quiz_score' => 80,
        ]);
    }
}
