<?php

namespace Tests\Feature;

use App\Http\Controllers\Auth\DemoAuthController;
use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\Discussion;
use App\Models\SharedMaterial;
use App\Models\StudyMilestone;
use App\Models\StudyPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SimplicityMobileSearchDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_welcome_and_login_pages_display_one_click_live_demo_button(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Your grades, study plan, and resources.')
            ->assertSee('Try Live Demo')
            ->assertSee(route('demo.login'));

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Try Live Demo')
            ->assertSee(route('demo.login'));
    }

    public function test_demo_login_seeds_logs_in_demo_student_and_shows_dismissible_banner_with_register_link(): void
    {
        // Even on a completely empty database, /demo-login auto-seeds and logs in
        $this->assertDatabaseMissing('users', ['email' => DemoAuthController::DEMO_EMAIL]);

        $this->get(route('demo.login'))
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
        $this->assertSame(DemoAuthController::DEMO_EMAIL, auth()->user()->email);

        // Dashboard shows Demo Mode + Mobile Bottom Nav + 3 Minimal Cards
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Demo Mode')
            ->assertSee('Create Account')
            ->assertSee(route('register'))
            ->assertSee('What-If')
            ->assertSee("Today's Next Class", false)
            ->assertSee("This Week's Tasks", false)
            ->assertSee('Mobile Navigation');

        // Clicking Create My Own Account (/register) while in demo mode gracefully signs out demo and opens /register
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Create');

        $this->assertGuest();
    }

    public function test_global_course_search_returns_instant_grouped_matches_across_all_modules(): void
    {
        $student = User::factory()->create([
            'onboarding_completed' => true,
            'institution' => 'University of Cape Coast',
            'grading_system' => 'cgpa',
            'university_preset' => 'ucc',
            'current_level' => 300,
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
            'grade' => 'A',
            'grade_point' => 4.0,
            'total_score' => 86,
        ]);

        $plan = StudyPlan::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'title' => 'CSC 319 Weekly Checklist',
            'target_weekly_hours' => 5.0,
            'progress_percent' => 50,
        ]);

        CourseResource::create([
            'normalized_course_code' => 'CSC 319',
            'course_title' => 'Data Structures & Algorithms',
            'title' => 'Open Data Structures Textbook PDF',
            'resource_type' => 'textbook',
            'url' => 'https://example.org/ods.pdf',
            'source' => 'Open Library',
            'is_open_access' => true,
        ]);

        Discussion::create([
            'user_id' => $student->id,
            'normalized_course_code' => 'CSC 319',
            'tag' => 'question',
            'title' => 'AVL Tree Double Rotation Help',
            'body' => 'When do we do LR rotation?',
        ]);

        SharedMaterial::create([
            'user_id' => $student->id,
            'normalized_course_code' => 'CSC 319',
            'institution' => 'University of Cape Coast',
            'academic_year' => '2025/2026',
            'material_type' => 'past_question',
            'title' => 'CSC 319 2025 Past Exam Paper',
            'file_path' => 'shared_materials/csc319.pdf',
            'file_size_kb' => 15,
        ]);

        $response = $this->actingAs($student)
            ->getJson(route('search.course', ['q' => 'csc319']))
            ->assertOk();

        $response->assertJsonPath('courses.0.code', 'CSC 319')
            ->assertJsonPath('study_plans.0.id', $plan->id)
            ->assertJsonPath('resources.0.code', 'CSC 319');

        $this->assertGreaterThanOrEqual(2, count($response->json('hub')));
        $this->assertGreaterThanOrEqual(5, $response->json('total_count'));
    }

    public function test_silent_auto_save_endpoints_persist_milestone_edits_and_quick_official_grades(): void
    {
        $student = User::factory()->create([
            'onboarding_completed' => true,
            'institution' => 'University of Cape Coast',
            'grading_system' => 'cgpa',
            'university_preset' => 'ucc',
            'current_level' => 300,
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
            'code' => 'MAT 301',
            'title' => 'Advanced Calculus I',
            'credit_hours' => 3,
            'ca_weight' => 40,
        ]);

        $plan = StudyPlan::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'title' => 'MAT 301 Plan',
            'target_weekly_hours' => 4.0,
        ]);

        $milestone = StudyMilestone::create([
            'study_plan_id' => $plan->id,
            'week_number' => 1,
            'topic_title' => 'Real Sequences',
            'is_completed' => false,
            'sort_order' => 0,
        ]);

        // 1. Silent auto-save of inline topic title & revision note
        $this->actingAs($student)
            ->patchJson(route('study-milestones.update', $milestone), [
                'week_number' => 1,
                'topic_title' => 'Real Sequences & Cauchy Criterion',
                'notes' => 'Review Bolzano-Weierstrass theorem proof',
            ])
            ->assertOk()
            ->assertJsonPath('milestone.topic_title', 'Real Sequences & Cauchy Criterion')
            ->assertJsonPath('milestone.notes', 'Review Bolzano-Weierstrass theorem proof');

        // 2. Silent AJAX auto-save of official course grade on /academics
        $this->actingAs($student)
            ->patchJson(route('academics.courses.quick-grade', $course), [
                'grade' => 'A',
            ])
            ->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('course.grade', 'A')
            ->assertJsonPath('primary_score', 4);

        $course->refresh();
        $this->assertSame('A', $course->grade);
        $this->assertEquals(4.0, (float) $course->grade_point);
    }
}
