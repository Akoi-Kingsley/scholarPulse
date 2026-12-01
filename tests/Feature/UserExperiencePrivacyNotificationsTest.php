<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\Discussion;
use App\Models\DiscussionReply;
use App\Models\SharedMaterial;
use App\Models\StudyMilestone;
use App\Models\StudyPlan;
use App\Models\User;
use App\Models\UserNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UserExperiencePrivacyNotificationsTest extends TestCase
{
    use RefreshDatabase;

    private function createOnboardedStudent(array $attributes = []): User
    {
        $user = User::factory()->create(array_merge([
            'onboarding_completed' => true,
            'institution' => 'University of Cape Coast',
            'program_of_study' => 'B.Sc. Computer Science',
            'current_level' => 300,
            'grading_system' => 'cgpa',
            'university_preset' => 'ucc',
            'target_score' => 3.75,
            'show_level_publicly' => true,
            'share_progress_with_peers' => false,
            'study_streak_days' => 0,
        ], $attributes));

        return $user;
    }

    public function test_reply_and_verified_solution_create_notifications_and_can_be_marked_read(): void
    {
        $author = $this->createOnboardedStudent(['name' => 'Kwame Author']);
        $helper = $this->createOnboardedStudent(['name' => 'Ama Helper']);

        $discussion = $author->discussions()->create([
            'normalized_course_code' => 'CSC 319',
            'tag' => 'question',
            'title' => 'How does Red-Black tree recoloring work?',
            'body' => 'Need a quick summary of uncle red vs black cases.',
        ]);

        // Helper replies -> Author gets notified
        $this->actingAs($helper)
            ->post(route('hub.discussions.reply', $discussion), [
                'body' => 'When the uncle is red, recolor parent and uncle black and grandparent red.',
            ])
            ->assertRedirect();

        $replyNotification = UserNotification::where('user_id', $author->id)->first();
        $this->assertNotNull($replyNotification);
        $this->assertSame('discussion_reply', $replyNotification->type);
        $this->assertStringContainsString('CSC 319', $replyNotification->title);
        $this->assertStringContainsString('Ama Helper', $replyNotification->message);
        $this->assertTrue($replyNotification->isUnread());

        $reply = DiscussionReply::where('discussion_id', $discussion->id)->firstOrFail();

        // Author marks helper's reply as Verified Solution -> Helper gets notified
        $this->actingAs($author)
            ->patchJson(route('hub.replies.verify', $reply))
            ->assertOk()
            ->assertJson(['is_verified_solution' => true]);

        $verifiedNotification = UserNotification::where('user_id', $helper->id)->first();
        $this->assertNotNull($verifiedNotification);
        $this->assertSame('verified_solution', $verifiedNotification->type);
        $this->assertStringContainsString('Verified Solution', $verifiedNotification->title);
        $this->assertTrue($verifiedNotification->isUnread());

        // Mark single notification read
        $this->actingAs($author)
            ->postJson(route('notifications.read', $replyNotification))
            ->assertOk()
            ->assertJson(['unread_count' => 0]);

        $this->assertFalse($replyNotification->fresh()->isUnread());

        // Mark all read for helper
        $this->actingAs($helper)
            ->postJson(route('notifications.mark-all-read'))
            ->assertOk()
            ->assertJson(['unread_count' => 0]);

        $this->assertSame(0, $helper->userNotifications()->unread()->count());
    }

    public function test_public_student_profile_respects_privacy_and_never_exposes_grades_or_cgpa(): void
    {
        $viewer = $this->createOnboardedStudent(['name' => 'Viewer Student', 'current_level' => 200]);
        $target = $this->createOnboardedStudent([
            'name' => 'Private Scholar',
            'current_level' => 400,
            'bio' => 'Backend engineer & math lover',
            'show_level_publicly' => false,
            'share_progress_with_peers' => false,
            'study_streak_days' => 5,
            'last_studied_date' => Carbon::today()->toDateString(),
            'grading_system' => 'cgpa',
            'target_score' => 3.92,
        ]);

        $term = AcademicTerm::create([
            'user_id' => $target->id,
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);

        Course::create([
            'academic_term_id' => $term->id,
            'code' => 'SECRET 401',
            'title' => 'Confidential Course Title',
            'credit_hours' => 3,
            'ca_weight' => 40,
            'ca_score' => 35,
            'exam_score' => 52,
            'total_score' => 87,
            'grade' => 'A',
            'grade_point' => 4.0,
        ]);

        // Add verified reply and shared material
        $disc = $viewer->discussions()->create([
            'normalized_course_code' => 'CSC 319',
            'tag' => 'question',
            'title' => 'BST Deletion',
            'body' => 'Inorder successor vs predecessor?',
        ]);
        $disc->replies()->create([
            'user_id' => $target->id,
            'body' => 'Use the minimum node in the right subtree.',
            'is_verified_solution' => true,
        ]);
        SharedMaterial::create([
            'user_id' => $target->id,
            'normalized_course_code' => 'CSC 319',
            'institution' => 'University of Cape Coast',
            'academic_year' => '2025/2026',
            'material_type' => 'past_question',
            'title' => 'CSC 319 2025 Past Paper',
            'file_path' => 'shared_materials/test.txt',
            'file_size_kb' => 12,
        ]);

        // JSON response check (used by Hub profile modal)
        $jsonResponse = $this->actingAs($viewer)
            ->getJson(route('students.show', $target))
            ->assertOk()
            ->assertJsonPath('student.name', 'Private Scholar')
            ->assertJsonPath('student.bio', 'Backend engineer & math lover')
            ->assertJsonPath('student.level', null)
            ->assertJsonPath('student.show_level_publicly', false)
            ->assertJsonPath('student.study_streak_days', 5)
            ->assertJsonPath('student.verified_solutions_count', 1)
            ->assertJsonPath('student.uploaded_materials_count', 1)
            ->assertJsonPath('student.public_progress', null);

        $payload = $jsonResponse->json('student');
        $this->assertArrayNotHasKey('grading_system', $payload);
        $this->assertArrayNotHasKey('target_score', $payload);
        $this->assertArrayNotHasKey('academic_terms', $payload);
        $this->assertArrayNotHasKey('courses', $payload);

        // HTML page check
        $this->actingAs($viewer)
            ->get(route('students.show', $target))
            ->assertOk()
            ->assertSee('Private Scholar')
            ->assertSee('Backend engineer &amp; math lover', false)
            ->assertSee('5-Day Streak')
            ->assertDontSee('Level 400')
            ->assertDontSee('3.92')
            ->assertDontSee('SECRET 401')
            ->assertDontSee('Confidential Course Title');
    }

    public function test_profile_settings_save_bio_and_privacy_toggles_and_show_google_status(): void
    {
        $googleUser = $this->createOnboardedStudent([
            'google_id' => 'google-oauth-12345',
            'password' => null,
        ]);

        $this->actingAs($googleUser)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Privacy &amp; Campus Visibility', false)
            ->assertSee('Connected with Google')
            ->assertSee('Google-Managed Authentication');

        $this->actingAs($googleUser)
            ->patch(route('profile.update'), [
                'name' => $googleUser->name,
                'email' => $googleUser->email,
                'privacy_settings_submitted' => '1',
                'bio' => 'Level 300 CS • Building ScholarPulse',
                // omit show_level_publicly -> false
                'share_progress_with_peers' => '1',
            ])
            ->assertRedirect(route('profile.edit'));

        $googleUser->refresh();
        $this->assertSame('Level 300 CS • Building ScholarPulse', $googleUser->bio);
        $this->assertFalse((bool) $googleUser->show_level_publicly);
        $this->assertTrue((bool) $googleUser->share_progress_with_peers);
    }

    public function test_study_streak_increments_on_consecutive_day_pomodoro_and_milestone(): void
    {
        $student = $this->createOnboardedStudent([
            'study_streak_days' => 2,
            'last_studied_date' => Carbon::yesterday()->toDateString(),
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
            'title' => 'Data Structures',
            'credit_hours' => 3,
        ]);

        $plan = StudyPlan::create([
            'user_id' => $student->id,
            'course_id' => $course->id,
            'title' => 'CSC 319 Plan',
            'target_weekly_hours' => 4.0,
        ]);

        $milestone = StudyMilestone::create([
            'study_plan_id' => $plan->id,
            'week_number' => 1,
            'topic_title' => 'Big-O Analysis',
            'is_completed' => false,
            'sort_order' => 0,
        ]);

        // Logging a Pomodoro session today extends streak from 2 -> 3
        $this->actingAs($student)
            ->postJson(route('study-sessions.store'), [
                'course_id' => $course->id,
                'study_milestone_id' => $milestone->id,
                'duration_minutes' => 25,
                'session_date' => Carbon::today()->toDateString(),
            ])
            ->assertStatus(201);

        $student->refresh();
        $this->assertSame(3, $student->study_streak_days);
        $this->assertSame(Carbon::today()->toDateString(), $student->last_studied_date?->toDateString());

        // Completing a milestone on the same day keeps streak at 3 (doesn't double-increment)
        $this->actingAs($student)
            ->patchJson(route('study-milestones.toggle', $milestone))
            ->assertOk();

        $this->assertSame(3, $student->fresh()->study_streak_days);

        // Navbar displays active streak pill
        $this->actingAs($student)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('3-Day Streak');
    }

    public function test_admin_can_moderate_hub_posts_and_files_while_regular_students_cannot(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('shared_materials/spam.pdf', 'dummy');

        $author = $this->createOnboardedStudent(['name' => 'Student Author']);
        $regularPeer = $this->createOnboardedStudent(['name' => 'Regular Student']);
        $admin = $this->createOnboardedStudent(['name' => 'Hub Moderator']);
        $admin->is_admin = true;
        $admin->save();

        $discussion = $author->discussions()->create([
            'normalized_course_code' => 'CSC 319',
            'tag' => 'question',
            'title' => 'Off-topic thread',
            'body' => 'Should be moderated.',
        ]);

        $material = SharedMaterial::create([
            'user_id' => $author->id,
            'normalized_course_code' => 'CSC 319',
            'institution' => 'University of Cape Coast',
            'academic_year' => '2025/2026',
            'material_type' => 'lecture_notes',
            'title' => 'Broken upload',
            'file_path' => 'shared_materials/spam.pdf',
            'file_size_kb' => 2,
        ]);

        // Regular peer cannot see Remove buttons or delete someone else's post/file
        $this->actingAs($regularPeer)
            ->get(route('hub.index', ['tab' => 'discussions', 'scope' => 'all']))
            ->assertOk()
            ->assertDontSee('Remove Post');

        $this->actingAs($regularPeer)
            ->delete(route('hub.discussions.destroy', $discussion))
            ->assertForbidden();

        $this->actingAs($regularPeer)
            ->delete(route('hub.materials.destroy', $material))
            ->assertForbidden();

        // Admin sees Remove buttons and can delete both
        $this->actingAs($admin)
            ->get(route('hub.index', ['tab' => 'discussions', 'scope' => 'all']))
            ->assertOk()
            ->assertSee('Remove Post');

        $this->actingAs($admin)
            ->delete(route('hub.discussions.destroy', $discussion))
            ->assertRedirect();
        $this->assertDatabaseMissing('discussions', ['id' => $discussion->id]);

        $this->actingAs($admin)
            ->get(route('hub.index', ['tab' => 'vault']))
            ->assertOk()
            ->assertSee('Remove File');

        $this->actingAs($admin)
            ->delete(route('hub.materials.destroy', $material))
            ->assertRedirect();
        $this->assertDatabaseMissing('shared_materials', ['id' => $material->id]);
    }
}
