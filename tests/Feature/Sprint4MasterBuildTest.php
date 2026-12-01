<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\AiTutorSession;
use App\Models\ClassSchedule;
use App\Models\Course;
use App\Models\StudyMilestone;
use App\Models\StudyPlan;
use App\Models\User;
use App\Services\TimetableService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class Sprint4MasterBuildTest extends TestCase
{
    use RefreshDatabase;

    private function createStudentWithCourse(): array
    {
        $student = User::factory()->create([
            'onboarding_completed' => true,
            'institution' => 'University of Cape Coast',
            'program_of_study' => 'B.Sc. Computer Science',
            'current_level' => 300,
            'grading_system' => 'cgpa',
            'university_preset' => 'ucc',
            'target_score' => 3.60,
        ]);

        $term = AcademicTerm::create([
            'user_id' => $student->id,
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);

        $course = Course::create([
            'academic_term_id' => $term->id,
            'code' => 'CSC 319',
            'title' => 'Data Structures & Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
        ]);

        return [$student, $course];
    }

    public function test_weekly_timetable_crud_conflict_detection_and_live_up_next_tracker(): void
    {
        [$student, $course] = $this->createStudentWithCourse();

        // Add class slot via POST /timetable
        $this->actingAs($student)
            ->post(route('timetable.store'), [
                'course_id' => $course->id,
                'day_of_week' => 'Monday',
                'start_time' => '08:30',
                'end_time' => '10:30',
                'venue' => 'NLT 6',
                'lecturer_name' => 'Dr. Boateng',
                'class_type' => 'Lecture',
                'color_tag' => 'teal',
            ])
            ->assertRedirect(route('timetable.index'));

        $slot = ClassSchedule::firstOrFail();
        $this->assertSame('NLT 6', $slot->venue);

        // Overlap check detects conflict (09:30–11:00 overlaps 08:30–10:30)
        $this->actingAs($student)
            ->getJson(route('timetable.check-conflict', [
                'day_of_week' => 'Monday',
                'start_time' => '09:30',
                'end_time' => '11:00',
            ]))
            ->assertOk()
            ->assertJsonPath('has_conflict', true)
            ->assertJsonPath('conflicts.0.course_code', 'CSC 319');

        // Back-to-back class (10:30–12:30) is NOT a conflict
        $this->actingAs($student)
            ->getJson(route('timetable.check-conflict', [
                'day_of_week' => 'Monday',
                'start_time' => '10:30',
                'end_time' => '12:30',
            ]))
            ->assertOk()
            ->assertJsonPath('has_conflict', false);

        // Verify TimetableService live status ("Up Next" and "Happening Now")
        $service = app(TimetableService::class);
        $mondayBefore = Carbon::parse('next Monday 07:55:00');
        $upNext = $service->getTodayLiveStatus($student, $mondayBefore);
        $this->assertSame('up_next', $upNext['status']);
        $this->assertStringContainsString('Starts in 35 mins at NLT 6', $upNext['countdown_label']);

        $mondayDuring = Carbon::parse('next Monday 09:00:00');
        $nowStatus = $service->getTodayLiveStatus($student, $mondayDuring);
        $this->assertSame('happening_now', $nowStatus['status']);
        $this->assertSame($slot->id, $nowStatus['active_class']->id);

        // Timetable page & Dashboard render cleanly
        $this->actingAs($student)
            ->get(route('timetable.index'))
            ->assertOk()
            ->assertSee('Timetable')
            ->assertSee('NLT 6');

        // Delete slot
        $this->actingAs($student)
            ->delete(route('timetable.destroy', $slot))
            ->assertRedirect(route('timetable.index'));
        $this->assertDatabaseMissing('class_schedules', ['id' => $slot->id]);
    }

    public function test_weekend_catchup_queue_toggle_display_and_mark_cleared(): void
    {
        [$student, $course] = $this->createStudentWithCourse();

        $plan = StudyPlan::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'title' => 'CSC 319 Study Plan',
            'target_weekly_hours' => 5.0,
            'progress_percent' => 0,
        ]);

        $m1 = StudyMilestone::create([
            'study_plan_id' => $plan->id,
            'week_number' => 1,
            'topic_title' => 'Asymptotic Analysis',
            'is_completed' => false,
            'sort_order' => 0,
        ]);

        $m2 = StudyMilestone::create([
            'study_plan_id' => $plan->id,
            'week_number' => 2,
            'topic_title' => 'Hashing & Collision Resolution',
            'is_completed' => false,
            'sort_order' => 1,
        ]);

        // Move m2 to Weekend Catch-Up Queue
        $this->actingAs($student)
            ->patchJson(route('study-milestones.catchup', $m2), [
                'is_catchup' => true,
                'catchup_target_date' => '2026-12-05',
            ])
            ->assertOk()
            ->assertJsonPath('milestone.is_catchup', true)
            ->assertJsonPath('milestone.catchup_target_date', '2026-12-05');

        // Appears in Catch-Up tab on /study-plans and dashboard renders cleanly
        $this->actingAs($student)
            ->get(route('study-plans.index'))
            ->assertOk()
            ->assertSee('Weekend Catch-Up Queue')
            ->assertSee('Collision Resolution');

        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee("This Week's Tasks", false);

        // Mark Cleared ✓ completes milestone, removes from catch-up, updates progress to 50%
        $this->actingAs($student)
            ->patchJson(route('study-milestones.clear-catchup', $m2))
            ->assertOk()
            ->assertJsonPath('cleared', true)
            ->assertJsonPath('progress_percent', 50);

        $m2->refresh();
        $this->assertTrue($m2->is_completed);
        $this->assertFalse($m2->is_catchup);
        $this->assertSame(50, $plan->fresh()->progress_percent);
    }

    public function test_pwa_manifest_service_worker_and_offline_fallback_are_served(): void
    {
        $this->assertFileExists(public_path('manifest.json'));
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('images/icons/icon-192.png'));
        $this->assertFileExists(public_path('images/icons/icon-512.png'));

        $manifest = json_decode((string) file_get_contents(public_path('manifest.json')), true);
        $this->assertSame('ScholarPulse — Student Academic OS', $manifest['name']);
        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertSame('#0D9488', $manifest['theme_color']);

        $this->get(route('offline'))
            ->assertOk()
            ->assertSee('Offline Mode');

        [$student] = $this->createStudentWithCourse();
        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('/manifest.json')
            ->assertSee('/sw.js');
    }

    public function test_ai_tutor_studio_all_four_modes_work_and_persist_sessions(): void
    {
        config(['services.gemini.key' => '']); // Explicitly verify Zero-Config Mode out of the box
        [$student, $course] = $this->createStudentWithCourse();

        $this->actingAs($student)
            ->get(route('ai-tutor.index'))
            ->assertOk()
            ->assertSee('AI Tutor')
            ->assertSee('Tutor')
            ->assertSee('Quiz')
            ->assertSee('Map')
            ->assertSee('Audio');

        // 1. Step-by-Step Tutor mode
        $tutorRes = $this->actingAs($student)
            ->postJson(route('ai-tutor.ask'), [
                'course_id' => $course->id,
                'topic_title' => 'AVL Trees & Rotations',
                'prompt' => 'Walk through a solved exam question',
            ])
            ->assertOk()
            ->assertJsonPath('provider', 'zero-config');

        $sessionId = $tutorRes->json('session.id');
        $this->assertDatabaseHas('ai_tutor_sessions', [
            'id' => $sessionId,
            'user_id' => $student->id,
            'mode' => 'tutor',
        ]);

        // 2. Practice Quiz Drill mode (5 questions + score submission)
        $quizRes = $this->actingAs($student)
            ->postJson(route('ai-tutor.quiz'), [
                'course_id' => $course->id,
                'topic_title' => 'Binary Search Trees',
                'variant' => 0,
            ])
            ->assertOk();

        $questions = $quizRes->json('questions');
        $this->assertCount(5, $questions);
        $quizSessionId = $quizRes->json('session.id');

        $correctAnswers = array_map(fn ($q) => $q['correct_index'], $questions);
        $this->actingAs($student)
            ->postJson(route('ai-tutor.quiz.submit', $quizSessionId), [
                'answers' => $correctAnswers,
            ])
            ->assertOk()
            ->assertJsonPath('score_percent', 100)
            ->assertJsonPath('correct_count', 5);

        $this->assertSame(100, AiTutorSession::findOrFail($quizSessionId)->last_quiz_score);

        // 3. Concept Map & Visual Breakdown mode
        $this->actingAs($student)
            ->postJson(route('ai-tutor.diagram'), [
                'course_id' => $course->id,
                'topic_title' => 'AVL Trees & Rotations',
            ])
            ->assertOk()
            ->assertJsonStructure([
                'diagram' => [
                    'core_definition',
                    'key_components',
                    'step_by_step_process',
                    'real_world_application',
                    'summary_text',
                ],
            ]);

        // 4. Quick Audio Recap mode
        $this->actingAs($student)
            ->postJson(route('ai-tutor.audio'), [
                'course_id' => $course->id,
                'topic_title' => 'AVL Trees & Rotations',
            ])
            ->assertOk()
            ->assertJsonStructure([
                'audio' => ['headline', 'estimated_duration', 'sections', 'full_script'],
            ]);

        $this->assertSame(4, $student->aiTutorSessions()->count());
    }

    public function test_ai_tutor_handles_custom_questions_in_offline_mode_and_live_gemini_mode(): void
    {
        [$student, $course] = $this->createStudentWithCourse();

        // 1. Offline Demo Tutor Mode: shows banner + echoes student's actual custom question (not Week 1 dropdown)
        config(['services.gemini.key' => '']);

        $this->actingAs($student)
            ->get(route('ai-tutor.index'))
            ->assertOk()
            ->assertSee('AI Tutor')
            ->assertSee('formatMessage(msg.content', false);

        $offlineRes = $this->actingAs($student)
            ->postJson(route('ai-tutor.ask'), [
                'course_id' => $course->id,
                'topic_title' => 'Week 1: Asymptotic Analysis & Big-O Notation',
                'prompt' => 'How does photosynthesis convert sunlight into glucose?',
            ])
            ->assertOk()
            ->assertJsonPath('provider', 'zero-config');

        $reply = (string) $offlineRes->json('reply');
        $this->assertStringContainsString('How does photosynthesis convert sunlight into glucose?', $reply);
        $this->assertStringNotContainsString('Week 1: Asymptotic Analysis & Big-O Notation', $reply);

        // 2. Live Gemini Mode: calls gemini-2.5-flash with student's exact custom question
        config(['services.gemini.key' => 'test-gemini-key', 'services.gemini.model' => 'gemini-2.5-flash']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => "### Photosynthesis Explained\n\n**Step 1:** Chlorophyll absorbs light energy."],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $liveRes = $this->actingAs($student)
            ->postJson(route('ai-tutor.ask'), [
                'course_id' => $course->id,
                'topic_title' => 'Week 1: Asymptotic Analysis & Big-O Notation',
                'prompt' => 'How does photosynthesis convert sunlight into glucose?',
            ])
            ->assertOk()
            ->assertJsonPath('provider', 'gemini');

        $this->assertStringContainsString('Photosynthesis Explained', (string) $liveRes->json('reply'));

        Http::assertSent(function ($request) {
            $body = json_encode($request->data());

            return str_contains($request->url(), 'gemini-2.5-flash:generateContent?key=test-gemini-key')
                && str_contains((string) $body, 'How does photosynthesis convert sunlight into glucose?');
        });
    }

    public function test_all_core_routes_render_cleanly_without_broken_components(): void
    {
        [$student] = $this->createStudentWithCourse();

        // Guest routes
        foreach (['/', '/login', '/register', '/offline'] as $guestUri) {
            $response = $this->get($guestUri)->assertOk();
            $this->assertStringNotContainsString('<x-heroicon', $response->getContent());
        }

        // Demo login flow
        $this->get('/demo-login')->assertRedirect(route('dashboard'));

        // Authenticated core routes
        $coreRoutes = [
            '/dashboard',
            '/academics',
            '/study-plans',
            '/resources',
            '/timetable',
            '/ai-tutor',
            '/hub',
            '/profile',
        ];

        foreach ($coreRoutes as $uri) {
            $response = $this->actingAs($student)->get($uri)->assertOk();
            $html = $response->getContent();
            $this->assertStringNotContainsString('<x-heroicon', $html);
            $this->assertStringNotContainsString('Unable to locate a class or view for component', $html);
        }
    }
}
