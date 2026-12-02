<?php

namespace App\Http\Controllers;

use App\Exceptions\AiTutorException;
use App\Models\AiTutorSession;
use App\Models\Course;
use App\Services\AiTutorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiTutorController extends Controller
{
    public function __construct(
        protected AiTutorService $aiTutorService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $courses = Course::query()
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $user->id))
            ->with(['academicTerm', 'studyPlans.milestones'])
            ->get()
            ->sortByDesc(fn (Course $c) => ($c->academicTerm->is_current ? 10000 : 0) + ($c->academicTerm->level * 10) + $c->academicTerm->semester)
            ->values();

        $courseCatalog = $courses->map(function (Course $course) {
            $topics = $course->studyPlans
                ->flatMap(fn ($plan) => $plan->milestones)
                ->sortBy('week_number')
                ->map(fn ($m) => [
                    'id' => $m->id,
                    'week_number' => $m->week_number,
                    'topic_title' => $m->topic_title,
                    'is_completed' => (bool) $m->is_completed,
                ])
                ->values()
                ->all();

            $extractedTopics = is_array($course->extracted_topics)
                ? array_values(array_filter(array_map('strval', $course->extracted_topics), fn (string $t) => trim($t) !== ''))
                : [];
            $recommendedBooks = is_array($course->recommended_books)
                ? array_values(array_filter(array_map('strval', $course->recommended_books), fn (string $b) => trim($b) !== ''))
                : [];

            $hasOutlineText = trim((string) $course->outline_raw_text) !== '';
            $outlineUnextractable = ! empty($course->outline_path) && ! $hasOutlineText && empty($extractedTopics);

            return [
                'id' => $course->id,
                'code' => $course->code,
                'title' => $course->title,
                'term_label' => $course->academicTerm->full_label,
                'is_current' => (bool) $course->academicTerm->is_current,
                'topics' => $topics,
                'has_outline' => $course->hasOutline(),
                'outline_unextractable' => $outlineUnextractable,
                'extracted_topics' => $extractedTopics,
                'recommended_books' => $recommendedBooks,
            ];
        })->values()->all();

        $savedSessions = $user->aiTutorSessions()
            ->with('course')
            ->take(15)
            ->get()
            ->map(fn (AiTutorSession $s) => $this->serializeSession($s))
            ->values()
            ->all();

        return view('ai-tutor.index', [
            'user' => $user,
            'courseCatalog' => $courseCatalog,
            'savedSessions' => $savedSessions,
            'isLiveGemini' => $this->aiTutorService->isLiveGeminiEnabled(),
        ]);
    }

    /**
     * Mode 1: Step-by-Step Conversational Tutor turn.
     */
    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer'],
            'topic_title' => ['required', 'string', 'max:255'],
            'prompt' => ['required', 'string', 'max:2000'],
            'session_id' => ['nullable', 'integer'],
        ]);

        $user = $request->user();
        $course = $this->resolveOwnedCourse($user->id, $validated['course_id'] ?? null);
        $topicTitle = trim($validated['topic_title']);
        $prompt = trim($validated['prompt']);

        $session = null;
        if (! empty($validated['session_id'])) {
            $session = AiTutorSession::where('id', $validated['session_id'])
                ->where('user_id', $user->id)
                ->where('mode', 'tutor')
                ->first();
        }

        $history = is_array($session?->messages_json) ? $session->messages_json : [];
        $syllabusContext = $this->buildSyllabusContext($course);

        try {
            $result = $this->aiTutorService->generateTutorReply(
                $course?->code ?? 'GENERAL',
                $course?->title ?? 'University Course',
                $topicTitle,
                $prompt,
                $history,
                $syllabusContext
            );
        } catch (AiTutorException $e) {
            return $this->aiErrorResponse($e);
        }

        $history[] = ['role' => 'user', 'content' => $prompt, 'timestamp' => now()->format('g:i A')];
        $history[] = ['role' => 'assistant', 'content' => $result['reply'], 'timestamp' => now()->format('g:i A')];

        if (! $session) {
            $session = $user->aiTutorSessions()->create([
                'course_id' => $course?->id,
                'topic_title' => $topicTitle,
                'mode' => 'tutor',
                'messages_json' => $history,
            ]);
        } else {
            $session->update([
                'course_id' => $course?->id ?? $session->course_id,
                'topic_title' => $topicTitle,
                'messages_json' => $history,
            ]);
        }

        $session->load('course');

        return response()->json([
            'session' => $this->serializeSession($session),
            'reply' => $result['reply'],
            'provider' => $result['provider'],
        ]);
    }

    /**
     * Mode 2: Generate a 5-Question Multiple-Choice Practice Quiz Drill.
     */
    public function generateQuiz(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer'],
            'topic_title' => ['required', 'string', 'max:255'],
            'variant' => ['nullable', 'integer', 'min:0', 'max:50'],
        ]);

        $user = $request->user();
        $course = $this->resolveOwnedCourse($user->id, $validated['course_id'] ?? null);
        $topicTitle = trim($validated['topic_title']);
        $variant = (int) ($validated['variant'] ?? 0);
        $syllabusContext = $this->buildSyllabusContext($course);

        try {
            $result = $this->aiTutorService->generateQuizDrill(
                $course?->code ?? 'GENERAL',
                $course?->title ?? 'University Course',
                $topicTitle,
                $variant,
                true,
                $syllabusContext
            );
        } catch (AiTutorException $e) {
            return $this->aiErrorResponse($e);
        }

        $session = $user->aiTutorSessions()->create([
            'course_id' => $course?->id,
            'topic_title' => $topicTitle,
            'mode' => 'quiz',
            'messages_json' => [
                'questions' => $result['questions'],
                'answers' => [],
            ],
            'last_quiz_score' => null,
        ]);

        $session->load('course');

        return response()->json([
            'session' => $this->serializeSession($session),
            'questions' => $result['questions'],
            'provider' => $result['provider'],
            'syllabus_grounded' => ! empty($syllabusContext['extracted_topics']) || ($syllabusContext['outline_raw_text'] ?? '') !== '',
        ]);
    }

    /**
     * Score and save a submitted 5-question Quiz Drill.
     */
    public function submitQuiz(Request $request, AiTutorSession $aiTutorSession): JsonResponse
    {
        abort_unless($aiTutorSession->user_id === $request->user()->id, 403);
        abort_unless($aiTutorSession->mode === 'quiz', 422);

        $validated = $request->validate([
            'answers' => ['required', 'array'],
        ]);

        $payload = is_array($aiTutorSession->messages_json) ? $aiTutorSession->messages_json : [];
        $questions = $payload['questions'] ?? [];
        $answers = $validated['answers'];

        $correctCount = 0;
        $total = count($questions);
        $review = [];

        foreach ($questions as $idx => $q) {
            $chosen = array_key_exists($idx, $answers) ? (int) $answers[$idx] : -1;
            $correctIdx = (int) ($q['correct_index'] ?? 0);
            $isCorrect = $chosen === $correctIdx;
            if ($isCorrect) {
                $correctCount++;
            }
            $review[] = [
                'question_index' => $idx,
                'chosen_index' => $chosen,
                'correct_index' => $correctIdx,
                'is_correct' => $isCorrect,
                'explanation' => $q['explanation'] ?? '',
            ];
        }

        $scorePercent = $total > 0 ? (int) round(($correctCount / $total) * 100) : 0;

        $payload['answers'] = $answers;
        $aiTutorSession->update([
            'messages_json' => $payload,
            'last_quiz_score' => $scorePercent,
        ]);

        $request->user()->recordStudyActivity();
        $aiTutorSession->load('course');

        return response()->json([
            'score_percent' => $scorePercent,
            'correct_count' => $correctCount,
            'total_questions' => $total,
            'review' => $review,
            'session' => $this->serializeSession($aiTutorSession),
        ]);
    }

    /**
     * Mode 3: Generate Concept Map & Visual Breakdown.
     */
    public function generateDiagram(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer'],
            'topic_title' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $course = $this->resolveOwnedCourse($user->id, $validated['course_id'] ?? null);
        $topicTitle = trim($validated['topic_title']);

        try {
            $diagram = $this->aiTutorService->generateConceptDiagram(
                $course?->code ?? 'GENERAL',
                $course?->title ?? 'University Course',
                $topicTitle,
                $this->buildSyllabusContext($course)
            );
        } catch (AiTutorException $e) {
            return $this->aiErrorResponse($e);
        }

        $session = $user->aiTutorSessions()->create([
            'course_id' => $course?->id,
            'topic_title' => $topicTitle,
            'mode' => 'diagram',
            'messages_json' => $diagram,
        ]);

        $session->load('course');

        return response()->json([
            'session' => $this->serializeSession($session),
            'diagram' => $diagram,
            'provider' => $diagram['provider'] ?? 'zero-config',
        ]);
    }

    /**
     * Mode 4: Generate 2-Minute Spoken Audio Recap Script.
     */
    public function generateAudio(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'course_id' => ['nullable', 'integer'],
            'topic_title' => ['required', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $course = $this->resolveOwnedCourse($user->id, $validated['course_id'] ?? null);
        $topicTitle = trim($validated['topic_title']);

        try {
            $audio = $this->aiTutorService->generateAudioRecap(
                $course?->code ?? 'GENERAL',
                $course?->title ?? 'University Course',
                $topicTitle,
                $this->buildSyllabusContext($course)
            );
        } catch (AiTutorException $e) {
            return $this->aiErrorResponse($e);
        }

        $session = $user->aiTutorSessions()->create([
            'course_id' => $course?->id,
            'topic_title' => $topicTitle,
            'mode' => 'audio',
            'messages_json' => $audio,
        ]);

        $session->load('course');

        return response()->json([
            'session' => $this->serializeSession($session),
            'audio' => $audio,
            'provider' => $audio['provider'] ?? 'zero-config',
        ]);
    }

    public function showSession(Request $request, AiTutorSession $aiTutorSession): JsonResponse
    {
        abort_unless($aiTutorSession->user_id === $request->user()->id, 403);
        $aiTutorSession->load('course');

        return response()->json([
            'session' => $this->serializeSession($aiTutorSession),
        ]);
    }

    public function destroySession(Request $request, AiTutorSession $aiTutorSession): JsonResponse
    {
        abort_unless($aiTutorSession->user_id === $request->user()->id, 403);
        $aiTutorSession->delete();

        return response()->json(['deleted' => true]);
    }

    protected function resolveOwnedCourse(int $userId, mixed $courseId): ?Course
    {
        if (! $courseId) {
            return null;
        }

        return Course::query()
            ->whereHas('academicTerm', fn ($q) => $q->where('user_id', $userId))
            ->find((int) $courseId);
    }

    /**
     * Load a course's uploaded syllabus context (topics, recommended reading, and outline text capped at 12,000 chars).
     *
     * @return array{extracted_topics: array<int, string>, recommended_books: array<int, string>, outline_raw_text: string, outline_unextractable: bool}
     */
    protected function buildSyllabusContext(?Course $course): array
    {
        if (! $course) {
            return [
                'extracted_topics' => [],
                'recommended_books' => [],
                'outline_raw_text' => '',
                'outline_unextractable' => false,
            ];
        }

        $extractedTopics = is_array($course->extracted_topics)
            ? array_values(array_filter(array_map('strval', $course->extracted_topics), fn (string $t) => trim($t) !== ''))
            : [];
        $recommendedBooks = is_array($course->recommended_books)
            ? array_values(array_filter(array_map('strval', $course->recommended_books), fn (string $b) => trim($b) !== ''))
            : [];
        $rawText = $course->outline_raw_text
            ? mb_substr(trim((string) $course->outline_raw_text), 0, AiTutorService::MAX_OUTLINE_CONTEXT_CHARS)
            : '';

        return [
            'extracted_topics' => $extractedTopics,
            'recommended_books' => $recommendedBooks,
            'outline_raw_text' => $rawText,
            'outline_unextractable' => ! empty($course->outline_path) && $rawText === '' && empty($extractedTopics),
        ];
    }

    protected function aiErrorResponse(AiTutorException $exception): JsonResponse
    {
        $payload = [
            'message' => $exception->getMessage(),
            'error_code' => $exception->errorCode,
        ];

        $headers = [];
        if ($exception->retryAfter !== null) {
            $payload['retry_after'] = $exception->retryAfter;
            $headers['Retry-After'] = (string) $exception->retryAfter;
        }

        return response()->json($payload, $exception->statusCode, $headers);
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeSession(AiTutorSession $session): array
    {
        return [
            'id' => $session->id,
            'course_id' => $session->course_id,
            'course_code' => $session->course?->code ?? 'General',
            'course_title' => $session->course?->title ?? 'General Study',
            'topic_title' => $session->topic_title,
            'mode' => $session->mode,
            'mode_label' => $session->mode_label,
            'messages_json' => $session->messages_json,
            'last_quiz_score' => $session->last_quiz_score,
            'updated_human' => $session->updated_at?->diffForHumans() ?? 'Just now',
        ];
    }
}
