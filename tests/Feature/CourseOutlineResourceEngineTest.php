<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\CourseResource;
use App\Models\StudyPlan;
use App\Models\User;
use App\Services\CourseOutlineParserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CourseOutlineResourceEngineTest extends TestCase
{
    use RefreshDatabase;

    protected function createStudentWithCourse(string $code = 'CSC 319', string $title = 'Data Structures & Algorithms'): array
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'institution' => 'University of Ghana',
            'grading_system' => 'cgpa',
            'current_level' => 300,
        ]);

        $term = AcademicTerm::create([
            'user_id' => $user->id,
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2025/2026',
            'is_current' => true,
        ]);

        $course = Course::withoutEvents(fn () => Course::create([
            'academic_term_id' => $term->id,
            'code' => $code,
            'title' => $title,
            'credit_hours' => 3,
            'ca_weight' => 40,
            'is_simulated' => false,
            'is_retake' => false,
        ]));

        return [$user, $term, $course];
    }

    public function test_pasted_course_outline_extracts_topics_and_books_and_matches_syllabus_resources(): void
    {
        [$user, , $course] = $this->createStudentWithCourse('CSC 319', 'Data Structures & Algorithms');

        Http::fake([
            'https://open.umn.edu/opentextbooks/textbooks.json*' => Http::response([
                'data' => [
                    [
                        'title' => 'Introduction to Algorithms Open Companion',
                        'copyright_year' => 2022,
                        'pdf_url' => 'https://open.umn.edu/books/introduction-to-algorithms.pdf',
                        'contributors' => [['name' => 'Thomas Cormen']],
                    ],
                ],
            ], 200),
            'https://api.openalex.org/works*' => Http::response([
                'results' => [
                    [
                        'display_name' => 'Balanced AVL Trees and Rotations Lecture Notes',
                        'publication_year' => 2021,
                        'type' => 'book-chapter',
                        'best_oa_location' => [
                            'pdf_url' => 'https://ocw.mit.edu/courses/avl-trees-notes.pdf',
                        ],
                        'authorships' => [['author' => ['display_name' => 'Erik Demaine']]],
                    ],
                ],
            ], 200),
            'https://api.semanticscholar.org/graph/v1/paper/search*' => Http::response([
                'data' => [
                    [
                        'title' => 'Graph Traversal and Dijkstra Shortest Path Algorithms',
                        'year' => 2023,
                        'venue' => 'MIT CS Lecture Series',
                        'authors' => [['name' => 'Srini Devadas']],
                        'openAccessPdf' => [
                            'url' => 'https://people.csail.mit.edu/graph-traversal-dijkstra.pdf',
                        ],
                    ],
                ],
            ], 200),
            'https://gutendex.com/books*' => Http::response(['results' => []], 200),
            'https://www.youtube.com/results*' => Http::response(
                '<script>var ytInitialData = {"contents":{"videoRenderer":{"videoId":"abcDEF12345","title":{"runs":[{"text":"Asymptotic Analysis & Big-O Notation University Lecture"}]},"ownerText":{"runs":[{"text":"MIT OpenCourseWare"}]},"lengthText":{"simpleText":"48:15"}}}};</script>',
                200
            ),
            'https://www.googleapis.com/books/v1/volumes*' => Http::response(['items' => []], 200),
        ]);

        $syllabus = <<<'TXT'
CSC 319: Data Structures & Algorithms
Course Outline

Week 1: Asymptotic Analysis & Big-O Notation
Week 2: Linked Lists, Stacks & Queues
Week 3: AVL Trees and Rotations
Week 4: Hashing & Priority Queues
Week 5: Graph Traversal and Dijkstra Shortest Path

Recommended Reading:
- Introduction to Algorithms by Cormen, Leiserson, Rivest & Stein
TXT;

        $response = $this->actingAs($user)
            ->postJson(route('courses.outline.store', $course), [
                'outline_text' => $syllabus,
                'sync_study_plan' => true,
            ]);

        $response->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('course_id', $course->id)
            ->assertJsonPath('has_outline', true);

        $course->refresh();
        $this->assertNotEmpty($course->extracted_topics);
        $this->assertGreaterThanOrEqual(5, count($course->extracted_topics));
        $this->assertNotEmpty($course->recommended_books);
        $this->assertStringContainsString('Introduction to Algorithms', $course->recommended_books[0]);

        // Assert syllabus-matched resources were persisted with syllabus_match_label
        $resources = CourseResource::where('normalized_course_code', 'CSC 319')->get();
        $this->assertTrue($resources->contains(fn (CourseResource $r) => $r->syllabus_match_label === 'Syllabus Reference Book'));
        $this->assertTrue($resources->contains(fn (CourseResource $r) => str_starts_with((string) $r->syllabus_match_label, 'Matches Week')));

        // Assert Study Plan was synced automatically
        $plan = StudyPlan::where('user_id', $user->id)->where('course_id', $course->id)->first();
        $this->assertNotNull($plan);
        $this->assertGreaterThanOrEqual(5, $plan->milestones()->count());
    }

    public function test_uploading_txt_outline_stores_via_public_disk_stream_and_updates_course(): void
    {
        Storage::fake('public');
        Http::fake(['*' => Http::response([], 200)]);

        [$user, , $course] = $this->createStudentWithCourse('MATH 204', 'Linear Algebra');

        $content = "Week 1: Systems of Linear Equations\nWeek 2: Vector Spaces and Subspaces\nWeek 3: Eigenvalues and Eigenvectors\n\nRecommended Textbooks:\n- Linear Algebra Done Right by Sheldon Axler\n";
        $file = UploadedFile::fake()->createWithContent('math204-outline.txt', $content);

        $response = $this->actingAs($user)
            ->postJson(route('courses.outline.store', $course), [
                'outline_file' => $file,
                'sync_study_plan' => false,
            ]);

        $response->assertOk()
            ->assertJsonPath('saved', true)
            ->assertJsonPath('has_outline', true);

        $course->refresh();
        $this->assertNotNull($course->outline_path);
        $this->assertStringStartsWith('outlines/', $course->outline_path);
        Storage::disk('public')->assertExists($course->outline_path);
        $this->assertNotNull($course->outline_url);
        $this->assertCount(3, $course->extracted_topics);
        $this->assertCount(1, $course->recommended_books);
    }

    public function test_gemini_structured_json_parser_extracts_topics_books_and_queries(): void
    {
        config(['services.gemini.key' => 'fake-gemini-key']);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                [
                                    'text' => json_encode([
                                        'topics' => [
                                            'Process Scheduling & Threads',
                                            'Deadlocks & Synchronization',
                                            'Virtual Memory & Paging',
                                        ],
                                        'recommended_books' => [
                                            'Operating System Concepts by Silberschatz',
                                        ],
                                        'search_queries' => [
                                            'Virtual Memory and Paging lecture notes',
                                            'Operating System Concepts Silberschatz',
                                        ],
                                    ]),
                                ],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $parser = app(CourseOutlineParserService::class);
        $parsed = $parser->parseOutline('Operating Systems syllabus covering scheduling, deadlocks, and paging.', 'CSC 301', 'Operating Systems');

        $this->assertSame([
            'Process Scheduling & Threads',
            'Deadlocks & Synchronization',
            'Virtual Memory & Paging',
        ], $parsed['topics']);
        $this->assertSame(['Operating System Concepts by Silberschatz'], $parsed['recommended_books']);
        $this->assertCount(2, $parsed['search_queries']);
    }

    public function test_clicking_syllabus_topic_pill_fetches_targeted_pdfs_and_videos(): void
    {
        [$user, , $course] = $this->createStudentWithCourse('CSC 319', 'Data Structures');
        $course->update([
            'extracted_topics' => [
                'Asymptotic Analysis',
                'Linked Lists and Stacks',
                'AVL Trees',
            ],
            'recommended_books' => ['Introduction to Algorithms'],
        ]);

        Http::fake([
            'https://api.semanticscholar.org/graph/v1/paper/search*' => Http::response([
                'data' => [
                    [
                        'title' => 'AVL Trees Height Balancing Analysis',
                        'year' => 2022,
                        'authors' => [['name' => 'Jane Doe']],
                        'openAccessPdf' => ['url' => 'https://arxiv.org/pdf/2201.99999.pdf'],
                    ],
                ],
            ], 200),
            'https://api.openalex.org/works*' => Http::response(['results' => []], 200),
            'https://www.youtube.com/results*' => Http::response(
                '<script>var ytInitialData = {"contents":{"videoRenderer":{"videoId":"avlTree1234","title":{"runs":[{"text":"AVL Trees Rotation Tutorial Lecture"}]},"ownerText":{"runs":[{"text":"Abdul Bari"}]},"lengthText":{"simpleText":"24:10"}}}};</script>',
                200
            ),
            'https://www.googleapis.com/books/v1/volumes*' => Http::response(['items' => []], 200),
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('resources.fetch.ajax', $course), [
                'topic' => 'AVL Trees',
                'force' => true,
            ]);

        $response->assertOk()
            ->assertJsonPath('active_topic', 'AVL Trees')
            ->assertJsonPath('textbooks.0.syllabus_match_label', 'Matches Week 3: AVL Trees')
            ->assertJsonPath('videos.0.syllabus_match_label', 'Matches Week 3: AVL Trees');
    }

    public function test_one_click_sync_to_study_plan_is_idempotent_and_preserves_completed_milestones(): void
    {
        [$user, , $course] = $this->createStudentWithCourse('ECON 211', 'Microeconomics');
        $course->update([
            'extracted_topics' => [
                'Consumer Choice & Utility Theory',
                'Production Functions & Costs',
                'Perfect Competition & Monopoly',
            ],
        ]);

        $first = $this->actingAs($user)
            ->postJson(route('courses.outline.sync-study-plan', $course));

        $first->assertOk()
            ->assertJsonPath('synced', true)
            ->assertJsonPath('milestones_count', 3);

        $plan = StudyPlan::where('user_id', $user->id)->where('course_id', $course->id)->firstOrFail();
        $firstMilestone = $plan->milestones()->firstOrFail();
        $firstMilestone->update(['is_completed' => true]);

        // Add a 4th topic and re-sync: existing 3 should NOT duplicate and milestone 1 stays completed
        $course->update([
            'extracted_topics' => [
                'Consumer Choice & Utility Theory',
                'Production Functions & Costs',
                'Perfect Competition & Monopoly',
                'Game Theory & Oligopoly',
            ],
        ]);

        $second = $this->actingAs($user)
            ->postJson(route('courses.outline.sync-study-plan', $course));

        $second->assertOk()
            ->assertJsonPath('synced', true)
            ->assertJsonPath('milestones_count', 4);

        $this->assertTrue($firstMilestone->fresh()->is_completed);
        $this->assertSame(25, $plan->fresh()->progress_percent);
    }

    public function test_other_students_cannot_modify_course_outline_or_sync_plan_and_views_render_cleanly(): void
    {
        [$owner, , $course] = $this->createStudentWithCourse('CSC 319', 'Data Structures');
        $course->update([
            'outline_path' => 'outlines/sample.pdf',
            'extracted_topics' => ['Asymptotic Analysis', 'AVL Trees'],
            'recommended_books' => ['Introduction to Algorithms'],
        ]);

        $intruder = User::factory()->create(['onboarding_completed' => true]);

        $this->actingAs($intruder)
            ->postJson(route('courses.outline.store', $course), ['outline_text' => 'Week 1: Hacked'])
            ->assertForbidden();

        $this->actingAs($intruder)
            ->postJson(route('courses.outline.sync-study-plan', $course))
            ->assertForbidden();

        $this->actingAs($owner)
            ->get(route('resources.index'))
            ->assertOk()
            ->assertSee('Upload Course Outline')
            ->assertSee('View Outline')
            ->assertSee('Sync to Plan');

        $this->actingAs($owner)
            ->get(route('academics.index'))
            ->assertOk()
            ->assertSee('View Outline')
            ->assertSee('Upload Course Outline');
    }
}
