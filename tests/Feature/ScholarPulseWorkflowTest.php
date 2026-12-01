<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScholarPulseWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_unboarded_user_is_redirected_to_onboarding_wizard(): void
    {
        $user = User::factory()->needsOnboarding()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('onboarding.show'));

        $this->actingAs($user)
            ->get(route('academics.index'))
            ->assertRedirect(route('onboarding.show'));

        $this->actingAs($user)
            ->get(route('onboarding.show'))
            ->assertOk();
    }

    public function test_onboarding_saves_profile_and_uploads_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->needsOnboarding()->create();

        $file = UploadedFile::fake()->image('avatar.png', 200, 200);

        $response = $this->actingAs($user)->post(route('onboarding.store'), [
            'avatar' => $file,
            'institution' => 'University of Cape Coast',
            'program_of_study' => 'B.Sc. Computer Science',
            'grading_system' => 'cgpa',
            'current_level' => 200,
            'target_score' => 3.70,
            'create_initial_term' => true,
            'academic_year' => '2026/2027',
            'semester' => 1,
        ]);

        $response->assertRedirect(route('dashboard'));

        $user->refresh();
        $this->assertTrue($user->onboarding_completed);
        $this->assertSame('University of Cape Coast', $user->institution);
        $this->assertNotNull($user->avatar_path);
        Storage::disk('public')->assertExists($user->avatar_path);
        $this->assertSame(1, $user->academicTerms()->count());
    }

    public function test_replacing_and_removing_avatar_cleans_up_old_file(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $firstUpload = UploadedFile::fake()->image('first.jpg', 150, 150);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'grading_system' => 'cgpa',
            'current_level' => 300,
            'avatar' => $firstUpload,
        ])->assertRedirect(route('profile.edit'));

        $user->refresh();
        $firstPath = $user->avatar_path;
        $this->assertNotNull($firstPath);
        Storage::disk('public')->assertExists($firstPath);

        // Replace avatar
        $secondUpload = UploadedFile::fake()->image('second.webp', 150, 150);

        $this->actingAs($user)->patch(route('profile.update'), [
            'name' => $user->name,
            'email' => $user->email,
            'grading_system' => 'cwa',
            'current_level' => 300,
            'target_score' => 72.50,
            'avatar' => $secondUpload,
        ])->assertRedirect(route('profile.edit'));

        $user->refresh();
        $secondPath = $user->avatar_path;
        $this->assertNotSame($firstPath, $secondPath);
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
        $this->assertSame('cwa', $user->grading_system);

        // Remove avatar
        $this->actingAs($user)
            ->delete(route('profile.avatar.destroy'))
            ->assertRedirect(route('profile.edit'));

        $user->refresh();
        $this->assertNull($user->avatar_path);
        Storage::disk('public')->assertMissing($secondPath);
    }

    public function test_student_can_manage_terms_courses_and_commit_simulation(): void
    {
        $user = User::factory()->create(['grading_system' => 'cgpa']);
        $otherUser = User::factory()->create();

        // Create term
        $this->actingAs($user)->post(route('academics.terms.store'), [
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ])->assertRedirect();

        $term = $user->academicTerms()->firstOrFail();

        // Add completed course via CA + Exam
        $this->actingAs($user)->post(route('academics.courses.store', $term), [
            'code' => 'csc 319',
            'title' => 'Data Structures & Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_score' => 34,
            'exam_score' => 50,
        ])->assertRedirect(route('academics.index'));

        $course = $term->courses()->firstOrFail();
        $this->assertSame('CSC 319', $course->code);
        $this->assertSame(84.0, $course->total_score);
        $this->assertSame('A', $course->grade);
        $this->assertSame(4.0, $course->grade_point);

        // Authorization guard prevents another student from modifying course
        $this->actingAs($otherUser)
            ->delete(route('academics.courses.destroy', $course))
            ->assertForbidden();

        // Commit a simulated course
        $this->actingAs($user)->post(route('academics.simulator.commit'), [
            'academic_term_id' => $term->id,
            'code' => 'CSC 399',
            'title' => 'Applied Machine Learning',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'total_score' => 76,
            'commit_as_official' => true,
        ])->assertRedirect(route('academics.index'));

        $this->assertDatabaseHas('courses', [
            'academic_term_id' => $term->id,
            'code' => 'CSC 399',
            'grade' => 'B+',
            'grade_point' => 3.50,
            'is_simulated' => false,
        ]);

        // Dashboard renders cleanly with calculated metrics
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('3.75')
            ->assertSee('First Class');
    }

    public function test_roadmap_placeholder_routes_render_cleanly(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('study-plans.index'))
            ->assertOk()
            ->assertSee('Study Plan');

        $this->actingAs($user)->get(route('resources.index'))
            ->assertOk()
            ->assertSee('Resources');

        $this->actingAs($user)->get(route('hub.index'))
            ->assertOk()
            ->assertSee('Hub');

        $this->actingAs($user)->get(route('ai-tutor.index'))
            ->assertOk()
            ->assertSee('Tutor')
            ->assertSee('Quiz')
            ->assertSee('Map')
            ->assertSee('Audio');
    }
}
