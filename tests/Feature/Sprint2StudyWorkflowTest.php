<?php

namespace Tests\Feature;

use App\Models\StudyPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Sprint2StudyWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function createStudentWithCourse(int $creditHours = 3): array
    {
        $user = User::factory()->create();
        $term = $user->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);

        $course = $term->courses()->create([
            'code' => 'CSC 319',
            'title' => 'Data Structures & Algorithms',
            'credit_hours' => $creditHours,
            'ca_weight' => 40,
            'ca_score' => 33,
            'exam_score' => null,
            'total_score' => null,
            'grade' => null,
            'grade_point' => null,
            'is_simulated' => false,
        ]);

        return [$user, $term, $course];
    }

    public function test_one_click_14_week_generator_with_instant_pdf_attachment_and_download(): void
    {
        Storage::fake('public');
        [$user, , $course] = $this->createStudentWithCourse(creditHours: 3);

        $pdfFile = UploadedFile::fake()->createWithContent('csc319_syllabus.pdf', '%PDF-1.4 sample outline');

        $response = $this->actingAs($user)->post(route('study-plans.store'), [
            'course_id' => $course->id,
            'title' => 'CSC 319 14-Week Roadmap',
            'target_weekly_hours' => 5.0,
            'template_weeks' => 14,
            'syllabus_file' => $pdfFile,
        ]);

        $plan = StudyPlan::firstOrFail();
        $response->assertRedirect(route('study-plans.show', $plan));

        $this->assertNotNull($plan->file_path);
        $this->assertSame('csc319_syllabus.pdf', $plan->original_filename);
        Storage::disk('public')->assertExists($plan->file_path);
        $this->assertSame(14, $plan->milestones()->count());

        // Download Syllabus button works cleanly
        $this->actingAs($user)
            ->get(route('study-plans.download', $plan))
            ->assertOk();

        // Tracker page displays clean header & Download Syllabus link
        $this->actingAs($user)
            ->get(route('study-plans.show', $plan))
            ->assertOk()
            ->assertSee('Download Syllabus')
            ->assertSee('Weeks Done');
    }

    public function test_quick_paste_topics_and_ajax_checklist_toggling_and_inline_editing(): void
    {
        [$user, , $course] = $this->createStudentWithCourse(creditHours: 3);

        $response = $this->actingAs($user)->post(route('study-plans.store'), [
            'course_id' => $course->id,
            'title' => 'CSC 319 Pasted Plan',
            'target_weekly_hours' => 4.0,
            'raw_text' => "Big-O Notation\nLinked Lists\nTrees & Heaps\nGraph Algorithms",
        ]);

        $plan = StudyPlan::firstOrFail();
        $response->assertRedirect(route('study-plans.show', $plan));
        $this->assertSame(4, $plan->milestones()->count());

        // Toggle 1 of 4 milestones via AJAX -> 25% progress + risk alert
        $firstMilestone = $plan->milestones()->firstOrFail();
        $this->actingAs($user)
            ->patchJson(route('study-milestones.toggle', $firstMilestone), [
                'is_completed' => true,
            ])
            ->assertOk()
            ->assertJsonPath('progress_percent', 25)
            ->assertJsonPath('risk.is_behind', true)
            ->assertJsonPath('risk.label', 'Behind Schedule — High Credit Impact');

        $this->assertSame(25, $plan->fresh()->progress_percent);

        // Inline edit topic title via AJAX
        $this->actingAs($user)
            ->patchJson(route('study-milestones.update', $firstMilestone), [
                'topic_title' => 'Big-O & Master Theorem',
                'notes' => 'Review recurrence trees.',
            ])
            ->assertOk()
            ->assertJsonPath('milestone.topic_title', 'Big-O & Master Theorem');

        // Inline "+ Add Topic / Week" via AJAX
        $this->actingAs($user)
            ->postJson(route('study-milestones.store', $plan), [
                'week_number' => 5,
                'topic_title' => 'Dynamic Programming',
            ])
            ->assertCreated()
            ->assertJsonPath('progress_percent', 20);

        // Another user cannot view this study plan
        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)
            ->get(route('study-plans.show', $plan))
            ->assertForbidden();
    }

    public function test_exam_schedule_and_pomodoro_study_session_logging(): void
    {
        [$user, , $course] = $this->createStudentWithCourse(creditHours: 3);

        $plan = $user->studyPlans()->create([
            'course_id' => $course->id,
            'title' => 'CSC 319 Plan',
            'target_weekly_hours' => 4.0,
            'progress_percent' => 0,
        ]);

        $milestone = $plan->milestones()->create([
            'week_number' => 1,
            'topic_title' => 'Recursion & Trees',
            'is_completed' => false,
            'minutes_logged' => 0,
            'sort_order' => 0,
        ]);

        $this->actingAs($user)->post(route('exam-schedules.store'), [
            'course_id' => $course->id,
            'exam_type' => 'midsem',
            'exam_date' => now()->addDays(5)->format('Y-m-d H:i:s'),
            'venue' => 'NLT 6',
        ])->assertRedirect();

        $this->assertDatabaseHas('exam_schedules', [
            'user_id' => $user->id,
            'course_id' => $course->id,
            'exam_type' => 'midsem',
            'venue' => 'NLT 6',
        ]);

        $this->actingAs($user)
            ->postJson(route('study-sessions.store'), [
                'course_id' => $course->id,
                'study_milestone_id' => $milestone->id,
                'duration_minutes' => 50,
            ])
            ->assertCreated()
            ->assertJsonPath('milestone_minutes_logged', 50)
            ->assertJsonPath('study_stats.streak_days', 1)
            ->assertJsonPath('study_stats.minutes_this_week', 50);

        $this->assertSame(50, $milestone->fresh()->minutes_logged);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee("This Week's Tasks", false)
            ->assertSee('CSC 319')
            ->assertSee('NLT 6');
    }

    public function test_post_too_large_exception_redirects_back_with_friendly_error(): void
    {
        [$user] = $this->createStudentWithCourse();

        $this->app->make('router')->post('/_test-post-too-large', function () {
            throw new \Illuminate\Http\Exceptions\PostTooLargeException('Content-Length exceeds limit');
        })->middleware('web');

        $this->actingAs($user)
            ->from(route('study-plans.index'))
            ->post('/_test-post-too-large')
            ->assertRedirect(route('study-plans.index'))
            ->assertSessionHasErrors([
                'syllabus_file' => 'The uploaded file is too large. Please upload a syllabus file under 20MB (or compress large PDFs first).',
            ]);
    }

    public function test_storage_directories_exist_and_files_over_20mb_are_rejected(): void
    {
        Storage::fake('public');
        [$user, , $course] = $this->createStudentWithCourse();

        $this->assertDirectoryExists(storage_path('framework/views'));
        $this->assertDirectoryExists(storage_path('app/public/study_plans'));

        $oversizedPdf = UploadedFile::fake()->create('huge.pdf', 21000, 'application/pdf');

        $this->actingAs($user)->post(route('study-plans.store'), [
            'course_id' => $course->id,
            'title' => 'Oversized Upload Test',
            'template_weeks' => 12,
            'syllabus_file' => $oversizedPdf,
        ])->assertSessionHasErrors('syllabus_file');
    }
}
