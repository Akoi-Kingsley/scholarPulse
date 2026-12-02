<?php

namespace Tests\Feature;

use App\Models\AcademicTerm;
use App\Models\Course;
use App\Models\User;
use App\Services\CourseOutlineParserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocxOutlineAndSyllabusQuizTest extends TestCase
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

    protected function makeFakeDocxFile(string $documentXml, string $filename = 'syllabus.docx'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'sp_docx_');
        $docxPath = $tmpPath.'.docx';
        @unlink($tmpPath);

        $zip = new \ZipArchive;
        $opened = $zip->open($docxPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
        $this->assertTrue($opened === true, 'Failed to create test .docx ZipArchive');

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $zip->addFromString('word/document.xml', $documentXml);
        $zip->close();

        return new UploadedFile(
            $docxPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );
    }

    public function test_native_ziparchive_extracts_text_and_topics_from_uploaded_docx_outline(): void
    {
        Storage::fake('public');
        Http::fake(['*' => Http::response([], 200)]);

        [$user, , $course] = $this->createStudentWithCourse('CSC 319', 'Data Structures & Algorithms');

        $xml = <<<'XML'
<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">
  <w:body>
    <w:p><w:r><w:t>CSC 319 Course Outline</w:t></w:r></w:p>
    <w:p><w:r><w:t>Week 1:</w:t><w:tab/><w:t>Asymptotic Analysis &amp; Big-O Notation</w:t></w:r></w:p>
    <w:p><w:r><w:t>Week 2: Linked Lists, Stacks &amp; Queues</w:t><w:br/><w:t>Week 3: AVL Trees and Red-Black Trees</w:t></w:r></w:p>
    <w:p><w:r><w:t>Week 4: Hashing and Priority Queues</w:t></w:r></w:p>
    <w:p><w:r><w:t>Recommended Reading:</w:t></w:r></w:p>
    <w:p><w:r><w:t>- Introduction to Algorithms by Cormen, Leiserson, Rivest &amp; Stein</w:t></w:r></w:p>
  </w:body>
</w:document>
XML;

        $docxUpload = $this->makeFakeDocxFile($xml, 'csc319-outline.docx');

        try {
            $parser = app(CourseOutlineParserService::class);
            $extractedText = $parser->extractTextFromFile($docxUpload);
            $this->assertStringContainsString('Asymptotic Analysis & Big-O Notation', $extractedText);
            $this->assertStringContainsString('AVL Trees and Red-Black Trees', $extractedText);

            $response = $this->actingAs($user)
                ->postJson(route('courses.outline.store', $course), [
                    'outline_file' => $docxUpload,
                    'sync_study_plan' => true,
                ]);

            $response->assertOk()
                ->assertJsonPath('saved', true)
                ->assertJsonPath('has_outline', true);

            $course->refresh();
            $this->assertNotNull($course->outline_path);
            $this->assertStringStartsWith('outlines/', $course->outline_path);
            $this->assertStringEndsWith('.docx', $course->outline_path);
            Storage::disk('public')->assertExists($course->outline_path);
            $this->assertCount(4, $course->extracted_topics);
            $this->assertContains('AVL Trees and Red-Black Trees', $course->extracted_topics);
            $this->assertNotEmpty($course->recommended_books);
            $this->assertStringContainsString('Introduction to Algorithms', $course->recommended_books[0]);
        } finally {
            @unlink($docxUpload->getPathname());
        }
    }

    public function test_ai_tutor_injects_syllabus_topics_books_and_12000_char_outline_with_system_instruction(): void
    {
        config(['services.gemini.key' => 'fake-gemini-key']);

        [$user, , $course] = $this->createStudentWithCourse('CSC 319', 'Data Structures & Algorithms');
        $longOutline = str_repeat('UNIQUE_SYLLABUS_MARKER ', 600).'TAIL_BEYOND_12000_CHARS_SENTINEL';

        $course->update([
            'outline_raw_text' => $longOutline,
            'extracted_topics' => [
                'Asymptotic Analysis & Big-O',
                'AVL Trees and Rotations',
                'Dijkstra Shortest Path Algorithm',
            ],
            'recommended_books' => [
                'Introduction to Algorithms by Cormen et al.',
            ],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => "1. **AVL Invariant:** Balance factor stays in `{-1, 0, +1}`.\n2. **LR Rotation:** Left-rotate child, then right-rotate parent."],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->actingAs($user)
            ->postJson(route('ai-tutor.ask'), [
                'course_id' => $course->id,
                'topic_title' => 'AVL Trees and Rotations',
                'prompt' => 'When do I apply an LR double rotation?',
            ]);

        $response->assertOk()
            ->assertJsonPath('provider', 'gemini');

        Http::assertSent(function (HttpClientRequest $req) {
            $data = $req->data();
            $body = $req->body();
            $sysText = (string) ($data['systemInstruction']['parts'][0]['text'] ?? '');

            return str_contains($sysText, 'rigorous, authoritative university lecturer')
                && str_contains($sysText, 'CSC 319')
                && ($data['generationConfig']['temperature'] ?? null) === 0.3
                && str_contains($body, 'OFFICIAL COURSE SYLLABUS')
                && str_contains($body, 'AVL Trees and Rotations')
                && str_contains($body, 'Introduction to Algorithms by Cormen et al.')
                && str_contains($body, 'UNIQUE_SYLLABUS_MARKER')
                && ! str_contains($body, 'TAIL_BEYOND_12000_CHARS_SENTINEL');
        });
    }

    public function test_five_question_syllabus_quiz_uses_strict_gemini_json_and_scores_cleanly(): void
    {
        config(['services.gemini.key' => 'fake-gemini-key']);

        [$user, , $course] = $this->createStudentWithCourse('CSC 319', 'Data Structures & Algorithms');
        $course->update([
            'outline_raw_text' => "Week 1: Big-O Notation\nWeek 2: AVL Trees and Rotations",
            'extracted_topics' => ['Big-O Notation', 'AVL Trees and Rotations'],
            'recommended_books' => ['Introduction to Algorithms (CLRS)'],
        ]);

        $quizPayload = json_encode([
            'questions' => [
                ['id' => 1, 'type' => 'mcq', 'question' => 'Why do AVL trees enforce a balance factor?', 'options' => ['Keep height O(log n)', 'Avoid pointers', 'Sort in O(1)', 'Eliminate recursion'], 'correct_index' => 0, 'correct_answer' => 'Keep height O(log n)', 'explanation' => 'Bounding height keeps search O(log n).'],
                ['id' => 2, 'type' => 'mcq', 'question' => 'What is the valid balance factor range in an AVL tree?', 'options' => ['{-2, 0, +2}', '{-1, 0, +1}', '{0, 1}', '{-1, 1}'], 'correct_index' => 1, 'correct_answer' => '{-1, 0, +1}', 'explanation' => 'AVL requires |h(L) - h(R)| <= 1.'],
                ['id' => 3, 'type' => 'mcq', 'question' => 'Which traversal prints BST keys in sorted order?', 'options' => ['Pre-order', 'In-order', 'Post-order', 'BFS'], 'correct_index' => 1, 'correct_answer' => 'In-order', 'explanation' => 'Left-Root-Right visits keys ascending.'],
                ['id' => 4, 'type' => 'problem', 'question' => 'Insert 30, 10, 20 into an empty AVL tree. Which key becomes the root?', 'options' => ['30', '10', '20', 'None'], 'correct_index' => 2, 'correct_answer' => '20', 'explanation' => 'LR double rotation promotes 20 to the root.'],
                ['id' => 5, 'type' => 'problem', 'question' => 'Derive the worst-case height of an AVL tree with n nodes.', 'options' => ['O(n)', 'O(log n)', 'O(sqrt(n))', 'O(1)'], 'correct_index' => 1, 'correct_answer' => 'O(log n)', 'explanation' => 'Fibonacci lower bound proves h < 1.44 log2(n+2).'],
            ],
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [['text' => $quizPayload]],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $quizRes = $this->actingAs($user)
            ->postJson(route('ai-tutor.quiz'), [
                'course_id' => $course->id,
                'topic_title' => 'AVL Trees and Rotations',
                'variant' => 0,
            ]);

        $quizRes->assertOk()
            ->assertJsonPath('provider', 'gemini')
            ->assertJsonPath('syllabus_grounded', true)
            ->assertJsonCount(5, 'questions');

        Http::assertSent(function (HttpClientRequest $req) {
            $data = $req->data();

            return ($data['generationConfig']['responseMimeType'] ?? null) === 'application/json'
                && ($data['generationConfig']['temperature'] ?? null) === 0.3
                && isset($data['systemInstruction']['parts'][0]['text'])
                && str_contains($req->body(), 'AVL Trees and Rotations');
        });

        $questions = $quizRes->json('questions');
        $types = collect($questions)->pluck('type')->all();
        $this->assertContains('mcq', $types);
        $this->assertContains('problem', $types);

        foreach ($questions as $q) {
            $this->assertCount(4, $q['options']);
            $this->assertNotEmpty($q['explanation']);
        }

        // Score 4 out of 5 correct
        $answers = collect($questions)->map(function (array $q, int $idx) {
            return $idx === 4 ? (($q['correct_index'] + 1) % 4) : $q['correct_index'];
        })->all();

        $sessionId = $quizRes->json('session.id');

        $submitRes = $this->actingAs($user)
            ->postJson(route('ai-tutor.quiz.submit', $sessionId), [
                'answers' => $answers,
            ]);

        $submitRes->assertOk()
            ->assertJsonPath('correct_count', 4)
            ->assertJsonPath('total_questions', 5)
            ->assertJsonPath('score_percent', 80);
    }

    public function test_ai_tutor_handles_unextractable_outline_and_gemini_429_rate_limit_gracefully(): void
    {
        config(['services.gemini.key' => 'fake-gemini-key']);

        [$user, , $course] = $this->createStudentWithCourse('CSC 319', 'Data Structures');

        // 1. Uploaded file with no extractable text returns clear 422 instead of letting AI guess
        $course->update([
            'outline_path' => 'outlines/scanned-image-only.pdf',
            'outline_raw_text' => '',
            'extracted_topics' => [],
        ]);

        $this->actingAs($user)
            ->postJson(route('ai-tutor.ask'), [
                'course_id' => $course->id,
                'topic_title' => 'Data Structures',
                'prompt' => 'Explain Week 2.',
            ])
            ->assertStatus(422)
            ->assertJsonPath('error_code', 'outline_unextractable');

        // 2. Upstream Gemini HTTP 429 returns friendly 429 cooldown payload (never 500)
        $course->update(['outline_path' => null]);

        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.5-flash:generateContent*' => Http::response(
                ['error' => ['message' => 'Resource exhausted']],
                429,
                ['Retry-After' => '25']
            ),
        ]);

        $this->actingAs($user)
            ->postJson(route('ai-tutor.ask'), [
                'course_id' => $course->id,
                'topic_title' => 'Data Structures',
                'prompt' => 'Explain hash collisions.',
            ])
            ->assertStatus(429)
            ->assertJsonPath('error_code', 'gemini_rate_limited')
            ->assertJsonPath('retry_after', 25);
    }

    public function test_dashboard_renders_grade_target_predictor_and_mobile_safe_layout(): void
    {
        [$user] = $this->createStudentWithCourse('CSC 319', 'Data Structures & Algorithms');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('overflow-x-hidden')
            ->assertSee('Grade &amp; Target Predictor', false)
            ->assertSee('UCC 4.0 GPA')
            ->assertSee('KNUST CWA (%)')
            ->assertSee('First Class')
            ->assertSee('2nd Class Upper');
    }

    public function test_ai_tutor_resources_and_academics_views_render_docx_labels_and_syllabus_quiz_controls(): void
    {
        [$user, , $course] = $this->createStudentWithCourse('CSC 319', 'Data Structures & Algorithms');
        $course->update([
            'extracted_topics' => ['Asymptotic Analysis', 'AVL Trees'],
            'recommended_books' => ['Introduction to Algorithms'],
        ]);

        $this->actingAs($user)
            ->get(route('ai-tutor.index'))
            ->assertOk()
            ->assertSee('All Syllabus Topics')
            ->assertSee('5-Question Practice Quiz')
            ->assertSee('Syllabus Context Active');

        $this->actingAs($user)
            ->get(route('resources.index'))
            ->assertOk()
            ->assertSee('PDF, DOCX, or TXT');

        $this->actingAs($user)
            ->get(route('academics.index'))
            ->assertOk()
            ->assertSee('PDF, DOCX, or TXT');
    }
}
