<?php

namespace Tests\Feature;

use App\Models\CourseResource;
use App\Models\Discussion;
use App\Models\SharedMaterial;
use App\Models\User;
use App\Observers\CourseObserver;
use App\Services\CourseResourceFetcherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Sprint3ResourcesAndHubTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        CourseObserver::$disableAutoFetchInTests = true;
        parent::tearDown();
    }

    public function test_course_code_normalization(): void
    {
        $this->assertSame('CSC 319', CourseResourceFetcherService::normalizeCourseCode('  csc   319 '));
        $this->assertSame('CSC 319', CourseResourceFetcherService::normalizeCourseCode('csc319'));
        $this->assertSame('MAT 301', CourseResourceFetcherService::normalizeCourseCode('mat 301'));
    }

    public function test_fetcher_pulls_modern_open_textbooks_with_covers_and_rejects_old_or_non_pdf_results(): void
    {
        config()->set('services.youtube.api_key', '');

        $fakeYtHtml = '<script>var ytInitialData = {"contents":{"videoRenderer":{"videoId":"ZA-tUyM_y7s","title":{"runs":[{"text":"MIT 6.006 Lecture 1: Algorithms"}]},"ownerText":{"runs":[{"text":"MIT OpenCourseWare"}]}}}};</script>';

        Http::fake([
            'open.umn.edu/opentextbooks/textbooks.json*' => Http::response([
                'data' => [
                    [
                        'title' => 'Open Data Structures (Modern Edition)',
                        'copyright_year' => 2022,
                        'ISBN13' => '978-1927356388',
                        'contributors' => [['first_name' => 'Pat', 'last_name' => 'Morin']],
                        'formats' => [
                            ['format' => 'PDF', 'url' => 'https://opendatastructures.org/ods-cpp.pdf'],
                        ],
                    ],
                ],
            ], 200),
            'api.openalex.org/*' => Http::response([
                'results' => [
                    [
                        'display_name' => 'Algorithms & Data Structures Open Monograph',
                        'publication_year' => 2024,
                        'type' => 'monograph',
                        'open_access' => ['oa_url' => 'https://arxiv.org/abs/2401.00001'],
                        'best_oa_location' => ['pdf_url' => 'https://arxiv.org/pdf/2401.00001.pdf'],
                        'authorships' => [['author' => ['display_name' => 'Ada Lovelace']]],
                    ],
                    [
                        // Rejected: pre-2005 scan
                        'display_name' => 'Outdated 1984 Scan',
                        'publication_year' => 1984,
                        'type' => 'book',
                        'best_oa_location' => ['pdf_url' => 'https://example.org/old-1984.pdf'],
                    ],
                    [
                        // Rejected: no direct pdf_url
                        'display_name' => 'Landing Page Only Without Direct PDF',
                        'publication_year' => 2024,
                        'type' => 'book',
                        'open_access' => ['oa_url' => 'https://example.org/landing-page-only'],
                        'best_oa_location' => ['pdf_url' => null],
                        'primary_location' => ['pdf_url' => null],
                    ],
                ],
            ], 200),
            'directory.doabooks.org/rest/search*' => Http::response([
                [
                    'name' => 'Algorithms & Data Structures Workbook',
                    'metadata' => [
                        ['key' => 'dc.contributor.author', 'value' => 'Al Aho'],
                        ['key' => 'dc.date.issued', 'value' => '2023'],
                        ['key' => 'oapen.relation.isbn', 'value' => '9780131103627'],
                    ],
                    'bitstreams' => [
                        [
                            'name' => 'algorithms-workbook.pdf',
                            'mimeType' => 'application/pdf',
                            'retrieveLink' => '/bitstream/20.500.12854/99999/1/algorithms-workbook.pdf',
                        ],
                    ],
                ],
                [
                    // Rejected: unrelated topic title
                    'name' => 'Modern Art History Survey',
                    'metadata' => [
                        ['key' => 'dc.date.issued', 'value' => '2023'],
                    ],
                    'bitstreams' => [
                        [
                            'name' => 'art-history.pdf',
                            'mimeType' => 'application/pdf',
                            'retrieveLink' => '/bitstream/20.500.12854/88888/1/art-history.pdf',
                        ],
                    ],
                ],
            ], 200),
            'www.googleapis.com/books/v1/volumes*' => Http::response([
                'items' => [
                    [
                        'volumeInfo' => [
                            'imageLinks' => [
                                'thumbnail' => 'http://books.google.com/books/content?id=algo_cover&printsec=frontcover&img=1',
                            ],
                        ],
                    ],
                ],
            ], 200),
            'www.youtube.com/*' => Http::response($fakeYtHtml, 200),
        ]);

        $fetcher = app(CourseResourceFetcherService::class);
        $items = $fetcher->fetchForCourse('csc 319', 'Data Structures & Algorithms', forceRefresh: true);

        $this->assertCount(4, $items);

        // 1. Open Textbook Library book + ISBN Open Library cover URL
        $this->assertDatabaseHas('course_resources', [
            'normalized_course_code' => 'CSC 319',
            'resource_type' => 'textbook',
            'url' => 'https://opendatastructures.org/ods-cpp.pdf',
            'cover_url' => 'https://covers.openlibrary.org/b/isbn/9781927356388-M.jpg?default=false',
        ]);

        // 2. OpenAlex modern monograph accepted + Google Books HTTPS cover hydrated; pre-2005 & non-PDF rejected
        $this->assertDatabaseHas('course_resources', [
            'normalized_course_code' => 'CSC 319',
            'resource_type' => 'textbook',
            'url' => 'https://arxiv.org/pdf/2401.00001.pdf',
            'cover_url' => 'https://books.google.com/books/content?id=algo_cover&printsec=frontcover&img=1',
        ]);
        $this->assertDatabaseMissing('course_resources', ['url' => 'https://example.org/old-1984.pdf']);
        $this->assertDatabaseMissing('course_resources', ['url' => 'https://example.org/landing-page-only']);

        // 3. DOAB strictly relevant modern textbook + ISBN cover URL; unrelated topic discarded
        $this->assertDatabaseHas('course_resources', [
            'normalized_course_code' => 'CSC 319',
            'resource_type' => 'textbook',
            'url' => 'https://directory.doabooks.org/bitstream/20.500.12854/99999/1/algorithms-workbook.pdf',
            'cover_url' => 'https://covers.openlibrary.org/b/isbn/9780131103627-M.jpg?default=false',
        ]);
        $this->assertDatabaseMissing('course_resources', [
            'url' => 'https://directory.doabooks.org/bitstream/20.500.12854/88888/1/art-history.pdf',
        ]);

        // 4. YouTube lecture video
        $this->assertDatabaseHas('course_resources', [
            'normalized_course_code' => 'CSC 319',
            'resource_type' => 'video',
            'youtube_video_id' => 'ZA-tUyM_y7s',
        ]);

        // Verify OpenAlex query enforces quoted core title, publication_year:>2005 and book|book-chapter|monograph filter
        Http::assertSent(function ($request) {
            $decodedUrl = rawurldecode($request->url());

            return str_contains($decodedUrl, 'api.openalex.org/works')
                && str_contains($decodedUrl, 'publication_year:>2005')
                && str_contains($decodedUrl, 'book|book-chapter|monograph');
        });
    }

    public function test_strict_course_relevance_caps_at_3_pdfs_4_videos_filters_shorts_and_renders_minimal_ui(): void
    {
        $this->assertSame('Data Structures', CourseResourceFetcherService::extractCoreTitle('Introduction to Data Structures II'));
        $this->assertSame('Advanced Calculus', CourseResourceFetcherService::extractCoreTitle('Principles of Advanced Calculus I'));
        $this->assertTrue(CourseResourceFetcherService::titleMatchesCourse('Open Data Structures Textbook', 'Introduction to Data Structures II'));
        $this->assertFalse(CourseResourceFetcherService::titleMatchesCourse('Introduction to World History', 'Introduction to Data Structures II'));

        config()->set('services.youtube.api_key', 'test-key');

        Http::fake([
            'open.umn.edu/opentextbooks/textbooks.json*' => Http::response([
                'data' => [
                    ['title' => 'Data Structures Volume 1', 'copyright_year' => 2024, 'formats' => [['format' => 'PDF', 'url' => 'https://open.umn.edu/ds1.pdf']]],
                    ['title' => 'Data Structures Volume 2', 'copyright_year' => 2023, 'formats' => [['format' => 'PDF', 'url' => 'https://open.umn.edu/ds2.pdf']]],
                    ['title' => 'Data Structures Volume 3', 'copyright_year' => 2022, 'formats' => [['format' => 'PDF', 'url' => 'https://open.umn.edu/ds3.pdf']]],
                    ['title' => 'Data Structures Volume 4', 'copyright_year' => 2021, 'formats' => [['format' => 'PDF', 'url' => 'https://open.umn.edu/ds4.pdf']]],
                    ['title' => 'Unrelated Organic Chemistry', 'copyright_year' => 2024, 'formats' => [['format' => 'PDF', 'url' => 'https://open.umn.edu/chem.pdf']]],
                ],
            ], 200),
            'api.openalex.org/*' => Http::response(['results' => []], 200),
            'directory.doabooks.org/rest/search*' => Http::response([], 200),
            'www.googleapis.com/books/v1/volumes*' => Http::response(['items' => []], 200),
            'www.googleapis.com/youtube/v3/*' => Http::response([
                'items' => [
                    ['id' => ['videoId' => 'AAAAAAAAAAA'], 'snippet' => ['title' => 'Data Structures Lecture 1', 'channelTitle' => 'MIT']],
                    ['id' => ['videoId' => 'BBBBBBBBBBB'], 'snippet' => ['title' => 'Data Structures Lecture 2', 'channelTitle' => 'MIT']],
                    ['id' => ['videoId' => 'CCCCCCCCCCC'], 'snippet' => ['title' => 'Data Structures Lecture 3', 'channelTitle' => 'MIT']],
                    ['id' => ['videoId' => 'DDDDDDDDDDD'], 'snippet' => ['title' => 'Data Structures Lecture 4', 'channelTitle' => 'MIT']],
                    ['id' => ['videoId' => 'EEEEEEEEEEE'], 'snippet' => ['title' => 'Data Structures Lecture 5 (Over Cap)', 'channelTitle' => 'MIT']],
                    ['id' => ['videoId' => 'FFFFFFFFFFF'], 'snippet' => ['title' => 'Data Structures Quick Tip #shorts', 'channelTitle' => 'ShortsCh']],
                    ['id' => ['videoId' => 'GGGGGGGGGGG'], 'snippet' => ['title' => 'Cooking Pasta in 10 Minutes', 'channelTitle' => 'FoodCh']],
                ],
            ], 200),
        ]);

        $student = User::factory()->create();
        $term = $student->academicTerms()->create([
            'level' => 200,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);
        $course = $term->courses()->create([
            'code' => 'CSC 201',
            'title' => 'Introduction to Data Structures II',
            'credit_hours' => 3,
            'ca_weight' => 40,
        ]);

        $this->actingAs($student)
            ->postJson(route('resources.fetch.ajax', $course), ['force' => true])
            ->assertOk()
            ->assertJsonCount(3, 'textbooks')
            ->assertJsonCount(4, 'videos');

        $this->assertDatabaseMissing('course_resources', ['url' => 'https://open.umn.edu/chem.pdf']);
        $this->assertDatabaseMissing('course_resources', ['youtube_video_id' => 'FFFFFFFFFFF']);
        $this->assertDatabaseMissing('course_resources', ['youtube_video_id' => 'GGGGGGGGGGG']);

        $this->actingAs($student)
            ->get(route('resources.index'))
            ->assertOk()
            ->assertSee('CSC 201')
            ->assertSee('PDF Textbooks')
            ->assertSee('YouTube Videos')
            ->assertSee('Download PDF')
            ->assertSee('Watch');
    }

    public function test_refresh_pdfs_artisan_command_clears_legacy_unrelated_and_non_pdf_links(): void
    {
        CourseResource::create([
            'normalized_course_code' => 'CSC 319',
            'course_title' => 'Algorithms',
            'title' => 'Old Open Library Algorithms Borrow Book',
            'resource_type' => 'textbook',
            'url' => 'https://openlibrary.org/works/OL12345W',
            'source' => 'Open Library',
            'is_open_access' => true,
        ]);

        CourseResource::create([
            'normalized_course_code' => 'CSC 319',
            'course_title' => 'Algorithms',
            'title' => 'Unrelated Cooking Direct PDF',
            'resource_type' => 'textbook',
            'url' => 'https://example.org/cooking.pdf',
            'source' => 'Open Textbook',
            'is_open_access' => true,
        ]);

        CourseResource::create([
            'normalized_course_code' => 'CSC 319',
            'course_title' => 'Algorithms',
            'title' => 'Algorithms Direct Download Textbook',
            'resource_type' => 'textbook',
            'url' => 'https://archive.org/download/algorithms_book/algorithms_book.pdf',
            'source' => 'Open Textbook',
            'is_open_access' => true,
        ]);

        $this->artisan('resources:refresh-pdfs')
            ->assertExitCode(0);

        $this->assertDatabaseMissing('course_resources', ['url' => 'https://openlibrary.org/works/OL12345W']);
        $this->assertDatabaseMissing('course_resources', ['url' => 'https://example.org/cooking.pdf']);
        $this->assertDatabaseHas('course_resources', ['url' => 'https://archive.org/download/algorithms_book/algorithms_book.pdf']);
    }

    public function test_fetcher_uses_youtube_data_api_v3_when_key_is_configured(): void
    {
        config()->set('services.youtube.api_key', 'test-api-key');

        Http::fake([
            'open.umn.edu/opentextbooks/textbooks.json*' => Http::response(['data' => []], 200),
            'api.openalex.org/*' => Http::response(['results' => []], 200),
            'directory.doabooks.org/rest/search*' => Http::response([], 200),
            'www.googleapis.com/books/v1/volumes*' => Http::response(['items' => []], 200),
            'www.googleapis.com/youtube/v3/*' => Http::response([
                'items' => [
                    [
                        'id' => ['videoId' => 'RBSGKlAvoiM'],
                        'snippet' => [
                            'title' => 'Data Structures Full Course',
                            'channelTitle' => 'freeCodeCamp.org',
                            'description' => 'Complete data structures lecture.',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $fetcher = app(CourseResourceFetcherService::class);
        $fetcher->fetchForCourse('csc 319', 'Data Structures & Algorithms', forceRefresh: true);

        $this->assertDatabaseHas('course_resources', [
            'normalized_course_code' => 'CSC 319',
            'youtube_video_id' => 'RBSGKlAvoiM',
            'source' => 'freeCodeCamp.org',
        ]);
    }

    public function test_resource_fetcher_falls_back_gracefully_when_external_apis_are_offline(): void
    {
        config()->set('services.youtube.api_key', '');

        Http::fake([
            'open.umn.edu/opentextbooks/textbooks.json*' => Http::response([], 500),
            'api.openalex.org/*' => Http::response([], 500),
            'directory.doabooks.org/rest/search*' => Http::response([], 500),
            'www.googleapis.com/books/v1/volumes*' => Http::response([], 500),
            'www.youtube.com/*' => Http::response([], 503),
        ]);

        $fetcher = app(CourseResourceFetcherService::class);
        $fallbackItems = $fetcher->fetchForCourse('mat 301', 'Advanced Calculus I', forceRefresh: true);

        // 2 fallback unrestricted open-access links + 1 YouTube search fallback
        $this->assertCount(3, $fallbackItems);
    }

    public function test_parallel_pool_returns_remaining_sources_when_one_api_fails(): void
    {
        config()->set('services.youtube.api_key', '');
        $fakeYtHtml = '<script>var ytInitialData = {"contents":{"videoRenderer":{"videoId":"ZA-tUyM_y7s","title":{"runs":[{"text":"Algorithms Lecture 1"}]},"ownerText":{"runs":[{"text":"MIT OCW"}]}}}};</script>';

        Http::fake([
            'open.umn.edu/opentextbooks/textbooks.json*' => fn () => throw new \Illuminate\Http\Client\ConnectionException('Open Textbook Library timed out'),
            'directory.doabooks.org/rest/search*' => Http::response([], 200),
            'www.googleapis.com/books/v1/volumes*' => Http::response(['items' => []], 200),
            'api.openalex.org/*' => Http::response([
                'results' => [
                    [
                        'display_name' => 'Algorithms Open PDF',
                        'publication_year' => 2025,
                        'type' => 'book',
                        'open_access' => ['oa_url' => 'https://example.org/algo.pdf'],
                        'best_oa_location' => ['pdf_url' => 'https://example.org/algo.pdf'],
                    ],
                ],
            ], 200),
            'www.youtube.com/*' => Http::response($fakeYtHtml, 200),
        ]);

        $user = User::factory()->create();
        $term = $user->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);
        $course = $term->courses()->create([
            'code' => 'CSC 319',
            'title' => 'Algorithms',
            'credit_hours' => 3,
            'ca_weight' => 40,
        ]);

        $this->actingAs($user)
            ->postJson(route('resources.fetch.ajax', $course), ['force' => true])
            ->assertOk()
            ->assertJsonCount(1, 'textbooks')
            ->assertJsonCount(1, 'videos')
            ->assertJsonPath('textbooks.0.title', 'Algorithms Open PDF')
            ->assertJsonPath('videos.0.youtube_video_id', 'ZA-tUyM_y7s');

        // Subsequent GET /resources now loads instantaneously from SQLite with empty coursesNeedingFetch
        $this->actingAs($user)
            ->get(route('resources.index'))
            ->assertOk()
            ->assertSee('Download PDF')
            ->assertSee('Watch')
            ->assertViewHas('coursesNeedingFetch', []);
    }

    public function test_course_observer_auto_fetches_on_bulk_add_and_respects_7_day_cache(): void
    {
        CourseObserver::$disableAutoFetchInTests = false;
        config()->set('services.youtube.api_key', '');

        Http::fake([
            'open.umn.edu/opentextbooks/textbooks.json*' => Http::response([
                'data' => [
                    [
                        'title' => 'Operating Systems Concepts',
                        'copyright_year' => 2021,
                        'formats' => [['format' => 'PDF', 'url' => 'https://open.umn.edu/os_textbook_1.pdf']],
                    ],
                ],
            ], 200),
            'api.openalex.org/*' => Http::response(['results' => []], 200),
            'directory.doabooks.org/rest/search*' => Http::response([], 200),
            'www.googleapis.com/books/v1/volumes*' => Http::response(['items' => []], 200),
            'www.youtube.com/*' => Http::response('', 200),
        ]);

        $user = User::factory()->create();
        $term = $user->academicTerms()->create([
            'level' => 300,
            'semester' => 1,
            'academic_year' => '2026/2027',
            'is_current' => true,
        ]);

        // Bulk add two semester courses in one pass
        $this->actingAs($user)->post(route('academics.courses.bulk-store', $term), [
            'courses' => [
                ['code' => 'csc 304', 'title' => 'Operating Systems', 'credit_hours' => 3],
                ['code' => 'csc 308', 'title' => 'Compiler Design', 'credit_hours' => 3],
                ['code' => '', 'title' => '', 'credit_hours' => 3], // blank row skipped
            ],
        ])->assertRedirect(route('academics.index'));

        $this->assertSame(2, $term->courses()->count());
        $this->assertDatabaseHas('course_resources', ['normalized_course_code' => 'CSC 304']);
        $this->assertDatabaseHas('course_resources', ['normalized_course_code' => 'CSC 308']);

        $requestCountBefore = count(Http::recorded());

        // Adding another CSC 304 within 7 days hits fresh cache -> zero new HTTP calls!
        $term->courses()->create([
            'code' => 'CSC 304',
            'title' => 'Operating Systems',
            'credit_hours' => 3,
            'ca_weight' => 40,
        ]);

        $this->assertSame($requestCountBefore, count(Http::recorded()));
    }

    public function test_student_can_browse_bookmark_upvote_and_save_resource_to_study_plan(): void
    {
        Http::fake([
            'open.umn.edu/opentextbooks/textbooks.json*' => Http::response(['data' => []], 200),
            'api.openalex.org/*' => Http::response(['results' => []], 200),
            'directory.doabooks.org/rest/search*' => Http::response([], 200),
            'www.googleapis.com/books/v1/volumes*' => Http::response(['items' => []], 200),
            'www.youtube.com/*' => Http::response('', 200),
        ]);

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
            'credit_hours' => 3,
            'ca_weight' => 40,
        ]);

        $plan = $user->studyPlans()->create([
            'course_id' => $course->id,
            'title' => 'CSC 319 Plan',
            'target_weekly_hours' => 4.0,
        ]);
        $milestone = $plan->milestones()->create([
            'week_number' => 1,
            'topic_title' => 'Week 1: Asymptotic Analysis',
            'sort_order' => 0,
        ]);

        // 1. GET /resources is 100% non-blocking: renders immediately with ZERO external HTTP calls
        $this->actingAs($user)
            ->get(route('resources.index'))
            ->assertOk()
            ->assertSee('Resources')
            ->assertSee('CSC 319')
            ->assertSee('Data Structures &amp; Algorithms', false)
            ->assertSee('Textbooks')
            ->assertSee('Videos')
            ->assertSee('Refresh')
            ->assertSee('Fetching textbooks &amp; videos...', false)
            ->assertViewHas('coursesNeedingFetch', [$course->id]);

        Http::assertNothingSent();
        $this->assertSame(0, CourseResource::count());

        // 2. Async AJAX endpoint POST /resources/fetch/{course} enforces ownership
        $otherUser = User::factory()->create();
        $this->actingAs($otherUser)
            ->postJson(route('resources.fetch.ajax', $course))
            ->assertForbidden();

        // 3. Async AJAX endpoint fetches textbooks & videos in parallel and returns JSON
        $this->actingAs($user)
            ->postJson(route('resources.fetch.ajax', $course))
            ->assertOk()
            ->assertJsonPath('course_id', $course->id)
            ->assertJsonPath('normalized_code', 'CSC 319')
            ->assertJsonStructure([
                'course_id',
                'normalized_code',
                'textbooks',
                'videos',
            ]);

        $resource = CourseResource::firstOrFail();

        // AJAX Bookmark toggle + Upvote + Save to Study Plan milestone
        $this->actingAs($user)
            ->postJson(route('resources.bookmark', $resource))
            ->assertOk()
            ->assertJsonPath('bookmarked', true);

        $this->actingAs($user)
            ->postJson(route('resources.upvote', $resource))
            ->assertOk()
            ->assertJsonPath('upvotes', 1);

        $this->actingAs($user)
            ->postJson(route('resources.attach-milestone', $resource), [
                'study_milestone_id' => $milestone->id,
            ])
            ->assertOk()
            ->assertJsonPath('attached', true);

        $this->assertTrue($milestone->resources()->where('course_resources.id', $resource->id)->exists());
    }

    public function test_student_can_add_course_inside_resources_and_pick_video_or_textbook_format(): void
    {
        config()->set('services.youtube.api_key', '');
        $fakeYtHtml = '<script>var ytInitialData = {"contents":{"videoRenderer":{"videoId":"sqEyWLGvvdw","title":{"runs":[{"text":"Linear Algebra Full University Course"}]},"ownerText":{"runs":[{"text":"MIT OpenCourseWare"}]}}}};</script>';

        Http::fake([
            'www.youtube.com/*' => Http::response($fakeYtHtml, 200),
            'open.umn.edu/opentextbooks/textbooks.json*' => Http::response([
                'data' => [
                    [
                        'title' => 'Linear Algebra Done Right',
                        'copyright_year' => 2024,
                        'formats' => [['format' => 'PDF', 'url' => 'https://linear.axler.net/LADR4e.pdf']],
                    ],
                ],
            ], 200),
            'api.openalex.org/*' => Http::response(['results' => []], 200),
            'directory.doabooks.org/rest/search*' => Http::response([], 200),
            'www.googleapis.com/books/v1/volumes*' => Http::response(['items' => []], 200),
        ]);

        $user = User::factory()->create(['program_of_study' => 'B.Sc. Economics']);

        // 0. Before adding any semester courses, /resources shows clean empty state (no program auto-suggestions)
        $this->actingAs($user)
            ->get(route('resources.index'))
            ->assertOk()
            ->assertSee("You haven't added any courses for your current semester yet", false);

        // 1. Add course directly inside /resources selecting Video format only
        $this->actingAs($user)->post(route('resources.courses.store'), [
            'code' => 'mat 205',
            'title' => 'Linear Algebra',
            'credit_hours' => 3,
            'format' => 'video',
        ])->assertRedirect(route('resources.index', ['course' => 'MAT 205', 'tab' => 'video']));

        $this->assertDatabaseHas('courses', ['code' => 'MAT 205', 'title' => 'Linear Algebra']);
        $this->assertDatabaseHas('course_resources', [
            'normalized_course_code' => 'MAT 205',
            'resource_type' => 'video',
            'youtube_video_id' => 'sqEyWLGvvdw',
        ]);
        // Only video was requested — no textbook fetched yet
        $this->assertDatabaseMissing('course_resources', [
            'normalized_course_code' => 'MAT 205',
            'resource_type' => 'textbook',
        ]);

        // 2. Click "Fetch Textbooks" on demand for MAT 205
        $this->actingAs($user)->post(route('resources.refresh'), [
            'course_code' => 'MAT 205',
            'course_title' => 'Linear Algebra',
            'format' => 'textbook',
        ])->assertRedirect(route('resources.index', ['course' => 'MAT 205', 'tab' => 'textbook']));

        $this->assertDatabaseHas('course_resources', [
            'normalized_course_code' => 'MAT 205',
            'resource_type' => 'textbook',
            'url' => 'https://linear.axler.net/LADR4e.pdf',
        ]);
    }

    public function test_student_hub_discussions_replies_and_verified_solution_authorization(): void
    {
        $author = User::factory()->create();
        $peer = User::factory()->create();

        $this->actingAs($author)->post(route('hub.discussions.store'), [
            'course_code' => '  csc 319 ',
            'tag' => 'question',
            'title' => 'How does AVL rebalancing work?',
            'body' => 'Need clarity on LR vs RL double rotations.',
        ])->assertRedirect(route('hub.index', ['tab' => 'discussions']));

        $discussion = Discussion::firstOrFail();
        $this->assertSame('CSC 319', $discussion->normalized_course_code);

        $this->actingAs($peer)->post(route('hub.discussions.reply', $discussion), [
            'body' => 'Do a left rotation on the left child, then right rotation on the parent.',
        ])->assertRedirect();

        $reply = $discussion->replies()->firstOrFail();

        $this->actingAs($peer)
            ->patchJson(route('hub.replies.verify', $reply))
            ->assertForbidden();

        $this->actingAs($author)
            ->patchJson(route('hub.replies.verify', $reply))
            ->assertOk()
            ->assertJsonPath('is_verified_solution', true)
            ->assertJsonPath('is_resolved', true);
    }

    public function test_past_questions_vault_upload_download_and_dashboard_widget(): void
    {
        Storage::fake('public');
        $user = User::factory()->create(['institution' => 'University of Cape Coast']);

        $pdf = UploadedFile::fake()->createWithContent('past_paper.pdf', '%PDF-1.4 sample past paper');

        $this->actingAs($user)->post(route('hub.materials.store'), [
            'course_code' => 'mat301',
            'institution' => 'University of Cape Coast',
            'academic_year' => '2025/2026',
            'material_type' => 'past_question',
            'title' => 'MAT 301 Final Exam 2025',
            'file' => $pdf,
        ])->assertRedirect(route('hub.index', ['tab' => 'vault']));

        $material = SharedMaterial::firstOrFail();
        $this->assertSame('MAT 301', $material->normalized_course_code);
        Storage::disk('public')->assertExists($material->file_path);

        $this->actingAs($user)
            ->get(route('hub.materials.download', $material))
            ->assertOk();

        $this->assertSame(1, $material->fresh()->downloads_count);

        $this->actingAs($user)
            ->postJson(route('hub.materials.upvote', $material))
            ->assertOk()
            ->assertJsonPath('upvotes', 1);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Resources')
            ->assertSee('Hub');
    }
}
