<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GradeCalculationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BrandLogoAndCampusPolishTest extends TestCase
{
    use RefreshDatabase;

    public function test_pulse_cap_brand_logo_favicon_and_pwa_icons_exist_and_render(): void
    {
        $this->assertFileExists(public_path('images/icons/favicon.svg'));
        $this->assertFileExists(public_path('images/icons/icon-192.png'));
        $this->assertFileExists(public_path('images/icons/icon-512.png'));

        // Verify valid PNG magic header on regenerated 192 & 512 icons
        $this->assertSame("\x89PNG", substr((string) file_get_contents(public_path('images/icons/icon-192.png')), 0, 4));
        $this->assertSame("\x89PNG", substr((string) file_get_contents(public_path('images/icons/icon-512.png')), 0, 4));
        $this->assertStringContainsString('<svg', (string) file_get_contents(public_path('images/icons/favicon.svg')));

        $manifest = json_decode((string) file_get_contents(public_path('manifest.json')), true);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim($icon['src'], '/')));
        }

        // Guest pages render Pulse Cap logo + favicon
        foreach (['/', '/login', '/register', '/offline'] as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('/images/icons/favicon.svg')
                ->assertSee('Scholar')
                ->assertSee('Pulse');
        }

        $student = User::factory()->create(['onboarding_completed' => true]);
        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('/images/icons/favicon.svg');
    }

    public function test_incomplete_ic_excluded_is_resit_replaces_failed_grade_and_new_semester_rollover_works(): void
    {
        $student = User::factory()->create([
            'university_preset' => 'ucc',
            'grading_system' => 'cgpa',
            'current_level' => 200,
            'onboarding_completed' => true,
        ]);

        $sem1 = $student->academicTerms()->create([
            'level' => 200,
            'semester' => 1,
            'academic_year' => '2025/2026',
            'is_current' => true,
        ]);

        // Failed E course (3 cr) + Incomplete IC course (3 cr) + A course (3 cr)
        $sem1->courses()->create([
            'code' => 'MAT 201',
            'title' => 'Real Analysis',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_max' => 40,
            'ca_score' => 18,
            'total_score' => 42,
            'grade' => 'E',
            'grade_point' => 0.00,
        ]);
        $sem1->courses()->create([
            'code' => 'CSC 205',
            'title' => 'Systems Programming',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_max' => 40,
            'grade' => 'IC',
            'grade_point' => null,
        ]);
        $sem1->courses()->create([
            'code' => 'CSC 201',
            'title' => 'Data Structures',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_max' => 40,
            'ca_score' => 35,
            'total_score' => 86,
            'grade' => 'A',
            'grade_point' => 4.00,
        ]);

        $gradeService = app(GradeCalculationService::class);
        $beforeResit = $gradeService->buildAcademicSummary($student);

        // IC excluded -> only MAT 201 (0.0) and CSC 201 (4.0) count -> CGPA = 2.00, earned = 6 cr
        $this->assertSame(2.00, $beforeResit['cgpa']);
        $this->assertSame(6, $beforeResit['total_credits_earned']);
        $this->assertSame(1, $beforeResit['incomplete_courses_count']);

        // 1-Click Start New Semester Rollover (Sem 1 -> Sem 2, archives Sem 1 without deleting)
        $this->actingAs($student)
            ->post(route('academics.new-semester'))
            ->assertRedirect(route('academics.index', ['level' => 200]));

        $this->assertFalse($sem1->fresh()->is_current);
        $sem2 = $student->academicTerms()->where('level', 200)->where('semester', 2)->firstOrFail();
        $this->assertTrue($sem2->is_current);
        $this->assertSame(3, $sem1->courses()->count());

        // Add Resit course with is_resit = true replacing earlier failed MAT 201
        $sem2->courses()->create([
            'code' => 'MAT 201',
            'title' => 'Real Analysis',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_max' => 40,
            'total_score' => 76,
            'grade' => 'B+',
            'grade_point' => 3.50,
            'is_resit' => true,
        ]);

        $afterResit = $gradeService->buildAcademicSummary($student->fresh());
        // Earlier MAT 201 (E) replaced -> CSC 201 (4.00, 3cr) + MAT 201 Resit (3.50, 3cr) -> (12 + 10.5)/6 = 3.75, NOT 9 cr!
        $this->assertSame(3.75, $afterResit['cgpa']);
        $this->assertSame(6, $afterResit['total_credits_earned']);

        // Rollover from Sem 2 -> Level 300 Sem 1 (2026/2027) and updates user current_level
        $this->actingAs($student)
            ->post(route('academics.new-semester'))
            ->assertRedirect(route('academics.index', ['level' => 300]));

        $this->assertSame(300, $student->fresh()->current_level);
        $this->assertDatabaseHas('academic_terms', [
            'user_id' => $student->id,
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);
    }

    public function test_exam_target_modal_exam_date_scheduling_and_dashboard_countdown_pill(): void
    {
        $student = User::factory()->create([
            'university_preset' => 'ucc',
            'grading_system' => 'cgpa',
            'current_level' => 300,
            'onboarding_completed' => true,
        ]);

        $term = $student->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);

        $course = $term->courses()->create([
            'code' => 'CSC 319',
            'title' => 'Data Structures & Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_max' => 40,
            'ca_score' => 27,
        ]);

        // /academics renders Exam Target modal, Not Reachable label, + Exam Date modal, and New Semester button
        $this->actingAs($student)
            ->get(route('academics.index'))
            ->assertOk()
            ->assertSee('Exam Target')
            ->assertSee('Not Reachable')
            ->assertSee('+ Exam Date')
            ->assertSee('Practical')
            ->assertSee('New Semester');

        // Schedule a Mid-Sem exam 3 days from now with start_time & venue
        $targetDate = now()->addDays(3)->addHours(4);
        $this->actingAs($student)
            ->post(route('exam-schedules.store'), [
                'course_id' => $course->id,
                'exam_type' => 'midsem',
                'exam_date' => $targetDate->toDateString(),
                'start_time' => $targetDate->format('H:i'),
                'venue' => 'NLT 6',
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('exam_schedules', [
            'user_id' => $student->id,
            'course_id' => $course->id,
            'exam_type' => 'midsem',
            'venue' => 'NLT 6',
        ]);

        // Dashboard displays the crisp upcoming exam countdown pill
        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('CSC 319 Mid-Sem')
            ->assertSee('In 3 Days')
            ->assertSee('NLT 6');
    }

    public function test_custom_add_link_on_resources_and_whatsapp_share_on_resources_and_study_plans(): void
    {
        $student = User::factory()->create(['onboarding_completed' => true]);
        $otherUser = User::factory()->create(['onboarding_completed' => true]);

        $term = $student->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);
        $course = $term->courses()->create([
            'code' => 'CSC 319',
            'title' => 'Data Structures & Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_max' => 40,
        ]);

        // Ownership enforced
        $this->actingAs($otherUser)
            ->postJson(route('resources.custom-link.store', $course), [
                'title' => 'Unauthorized Link',
                'url' => 'https://drive.google.com/file/d/abc/view',
                'type' => 'pdf',
            ])
            ->assertForbidden();

        // Pin lecturer Google Drive handout link (PDF)
        $this->actingAs($student)
            ->postJson(route('resources.custom-link.store', $course), [
                'title' => 'Dr. Mensah Slides (Drive)',
                'url' => 'https://drive.google.com/file/d/lecture123/view',
                'type' => 'pdf',
            ])
            ->assertCreated()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('type', 'pdf')
            ->assertJsonPath('resource.title', 'Dr. Mensah Slides (Drive)');

        // Pin custom YouTube lecture link (auto-extracts 11-char video ID)
        $this->actingAs($student)
            ->postJson(route('resources.custom-link.store', $course), [
                'title' => 'MIT Trees Lecture',
                'url' => 'https://youtu.be/ZA-tUyM_y7s',
                'type' => 'video',
            ])
            ->assertCreated()
            ->assertJsonPath('resource.youtube_video_id', 'ZA-tUyM_y7s');

        // Pinned links survive resources:refresh-pdfs cleanup!
        $this->artisan('resources:refresh-pdfs')->assertExitCode(0);
        $this->assertDatabaseHas('course_resources', [
            'normalized_course_code' => 'CSC 319',
            'url' => 'https://drive.google.com/file/d/lecture123/view',
            'source' => 'Pinned Link',
        ]);

        // /resources renders + Add Link and WhatsApp Share
        $this->actingAs($student)
            ->get(route('resources.index'))
            ->assertOk()
            ->assertSee('+ Add Link')
            ->assertSee('https://wa.me/?text=');

        // Study plan checklists render 1-tap WhatsApp Share on both index and show pages
        $plan = $student->studyPlans()->create([
            'course_id' => $course->id,
            'title' => 'CSC 319 Study Checklist',
            'target_weekly_hours' => 5.0,
        ]);
        $plan->milestones()->create([
            'week_number' => 1,
            'topic_title' => 'Asymptotic Analysis',
            'sort_order' => 0,
        ]);

        $this->actingAs($student)
            ->get(route('study-plans.index'))
            ->assertOk()
            ->assertSee('https://wa.me/?text=', false);

        $this->actingAs($student)
            ->get(route('study-plans.show', $plan))
            ->assertOk()
            ->assertSee('WhatsApp Share')
            ->assertSee('https://wa.me/?text=', false);
    }

    public function test_all_inner_routes_share_unified_pulse_cap_layout_favicon_and_upgraded_features(): void
    {
        $this->assertFileExists(public_path('favicon.svg'));

        $student = User::factory()->create([
            'name' => 'Kofi Boateng',
            'current_level' => 300,
            'onboarding_completed' => true,
        ]);

        $term = $student->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);
        $term->courses()->create([
            'code' => 'CSC 319',
            'title' => 'Data Structures & Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_max' => 40,
        ]);

        $innerRoutes = [
            '/dashboard',
            '/academics',
            '/resources',
            '/study-plans',
            '/timetable',
            '/ai-tutor',
            '/hub',
            '/profile',
        ];

        foreach ($innerRoutes as $uri) {
            $this->actingAs($student)
                ->get($uri)
                ->assertOk()
                ->assertSee('/favicon.svg')
                ->assertSee('Scholar')
                ->assertSee('Pulse')
                ->assertSee('aria-label="Mobile Navigation"', false)
                ->assertSee('rounded-2xl border border-slate-200/80 bg-white');
        }
    }
}
