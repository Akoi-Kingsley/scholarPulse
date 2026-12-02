<?php

namespace App\Services;

use App\Exceptions\AiTutorException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiTutorService
{
    public const MAX_OUTLINE_CONTEXT_CHARS = 12000;

    public const DEFAULT_TEMPERATURE = 0.3;

    public function isLiveGeminiEnabled(): bool
    {
        return trim((string) config('services.gemini.key')) !== '';
    }

    /**
     * Build a cleaned, truncated (up to 12,000 chars) syllabus context block for Gemini prompts.
     *
     * @param  array<string, mixed>  $syllabusContext
     */
    public function buildSyllabusPromptBlock(array $syllabusContext): string
    {
        $topics = array_values(array_filter(
            array_map(fn ($t) => trim((string) $t), is_array($syllabusContext['extracted_topics'] ?? null) ? $syllabusContext['extracted_topics'] : []),
            fn (string $t) => $t !== ''
        ));

        $books = array_values(array_filter(
            array_map(fn ($b) => trim((string) $b), is_array($syllabusContext['recommended_books'] ?? null) ? $syllabusContext['recommended_books'] : []),
            fn (string $b) => $b !== ''
        ));

        $rawOutline = trim((string) ($syllabusContext['outline_raw_text'] ?? $syllabusContext['outline_excerpt'] ?? ''));
        if ($rawOutline !== '') {
            $rawOutline = (string) preg_replace('/[ \t]+/', ' ', $rawOutline);
            $rawOutline = (string) preg_replace("/\n{3,}/", "\n\n", $rawOutline);
            $rawOutline = mb_substr(trim($rawOutline), 0, self::MAX_OUTLINE_CONTEXT_CHARS);
        }

        if (empty($topics) && empty($books) && $rawOutline === '') {
            return '';
        }

        $parts = ['OFFICIAL COURSE SYLLABUS & OUTLINE CONTEXT (ground every answer strictly in this material):'];

        if (! empty($topics)) {
            $numbered = [];
            foreach ($topics as $idx => $topic) {
                $numbered[] = 'Week '.($idx + 1).': '.$topic;
            }
            $parts[] = "Extracted Syllabus Topics:\n- ".implode("\n- ", $numbered);
        }

        if (! empty($books)) {
            $parts[] = 'Recommended Textbooks: '.implode('; ', $books);
        }

        if ($rawOutline !== '') {
            $parts[] = "Uploaded Course Outline Text (up to 12,000 chars):\n{$rawOutline}";
        }

        return implode("\n\n", $parts);
    }

    /**
     * Strict university lecturer persona system instruction grounded in the student's course & syllabus.
     */
    protected function buildLecturerSystemInstruction(string $courseCode, string $courseTitle, string $taskRules): string
    {
        return "You are a rigorous, authoritative university lecturer and academic tutor teaching {$courseCode} ({$courseTitle}). "
            .'Deliver direct, accurate, step-by-step academic explanations strictly grounded in the provided course syllabus and outline. '
            .'No jokes, no casual banter, no filler, and no off-topic tangents. '
            ."If a question asks about material outside the provided outline, briefly note that before answering rigorously within {$courseCode}. "
            .$taskRules;
    }

    /**
     * Mode 1: Step-by-Step Conversational Tutor (Live Gemini 2.5 Flash only — no dummy fallback).
     *
     * @param  array<int, array{role: string, content: string}>  $history
     * @param  array<string, mixed>  $syllabusContext
     * @return array{reply: string, provider: string}
     */
    public function generateTutorReply(
        string $courseCode,
        string $courseTitle,
        string $topicTitle,
        string $prompt,
        array $history = [],
        array $syllabusContext = []
    ): array {
        $this->assertCourseOutlineExtractable($syllabusContext);
        $syllabusBlock = $this->buildSyllabusPromptBlock($syllabusContext);

        $transcript = collect($history)
            ->take(-6)
            ->map(fn ($m) => strtoupper((string) ($m['role'] ?? 'USER')).': '.(string) ($m['content'] ?? ''))
            ->implode("\n");

        $systemInstruction = $this->buildLecturerSystemInstruction(
            $courseCode,
            $courseTitle,
            'Structure explanations clearly using concise numbered steps or crisp bullet points with **bold key terms** and explicit formulas/definitions where applicable.'
        );

        $fullPrompt = "Course: {$courseCode} — {$courseTitle}\n"
            ."Focused Topic: {$topicTitle}\n\n"
            .($syllabusBlock !== '' ? $syllabusBlock."\n\n" : '')
            .($transcript !== '' ? "Recent Conversation History:\n{$transcript}\n\n" : '')
            ."Student's Question:\n{$prompt}";

        $reply = $this->callGemini($systemInstruction, $fullPrompt, responseMimeType: null, maxOutputTokens: 1600);

        return [
            'reply' => $reply,
            'provider' => 'gemini',
        ];
    }

    /**
     * Mode 2: 5-Question University Exam Practice Quiz Drill (strict JSON via responseMimeType: application/json).
     *
     * @param  array<string, mixed>  $syllabusContext
     * @return array{questions: array<int, array<string, mixed>>, provider: string}
     */
    public function generateQuizDrill(
        string $courseCode,
        string $courseTitle,
        string $topicTitle,
        int $variant = 0,
        bool $allowLiveApi = true,
        array $syllabusContext = []
    ): array {
        $this->assertCourseOutlineExtractable($syllabusContext);
        $syllabusBlock = $this->buildSyllabusPromptBlock($syllabusContext);

        $systemInstruction = $this->buildLecturerSystemInstruction(
            $courseCode,
            $courseTitle,
            'You are setting a rigorous 5-question university exam practice quiz. '
            .'Return ONLY valid JSON matching this exact schema: '
            .'{"questions":[{"id":1,"type":"mcq","question":"...","options":["...","...","...","..."],"correct_index":0,"correct_answer":"...","explanation":"..."}]}. '
            .'Include exactly 5 distinct questions: questions 1-3 must have "type":"mcq" (conceptual MCQs) and questions 4-5 must have "type":"problem" (short problem-solving or derivation questions with 4 candidate answers and step-by-step derivation in explanation). '
            .'Every question must have 4 plausible university-level options, an integer correct_index (0-3), the exact correct_answer string matching options[correct_index], and a clear step-by-step explanation.'
        );

        $userPrompt = "Course: {$courseCode} — {$courseTitle}\n"
            ."Focused Syllabus Topic: {$topicTitle}\n"
            ."Variation Seed: #{$variant}\n\n"
            .($syllabusBlock !== '' ? $syllabusBlock."\n\n" : '')
            ."Generate 5 rigorous university exam-style questions strictly grounded in \"{$topicTitle}\" for {$courseCode}.";

        $parsed = $this->callGeminiJson($systemInstruction, $userPrompt, maxOutputTokens: 2400);
        $rawQuestions = $parsed['questions'] ?? (array_is_list($parsed) ? $parsed : null);

        if (! is_array($rawQuestions) || count($rawQuestions) < 5) {
            Log::error('Gemini quiz response missing 5 valid questions', [
                'course_code' => $courseCode,
                'topic' => $topicTitle,
                'payload' => $parsed,
            ]);

            throw new AiTutorException(
                'Gemini returned an incomplete quiz payload. Please click Generate Quiz to try again.',
                502,
                'invalid_quiz_payload'
            );
        }

        $normalized = [];
        foreach (array_slice($rawQuestions, 0, 5) as $idx => $q) {
            if (! is_array($q) || empty($q['question']) || ! is_array($q['options'] ?? null) || count($q['options']) < 4) {
                continue;
            }

            $options = array_values(array_map('strval', array_slice($q['options'], 0, 4)));
            $correctIdx = null;

            if (isset($q['correct_index']) && is_numeric($q['correct_index'])) {
                $correctIdx = max(0, min(3, (int) $q['correct_index']));
            } elseif (! empty($q['correct_answer']) && is_string($q['correct_answer'])) {
                $matched = array_search(trim($q['correct_answer']), array_map('trim', $options), true);
                $correctIdx = $matched !== false ? (int) $matched : 0;
            } else {
                $correctIdx = 0;
            }

            $qType = strtolower((string) ($q['type'] ?? ($idx >= 3 ? 'problem' : 'mcq')));
            if (! in_array($qType, ['mcq', 'problem'], true)) {
                $qType = $idx >= 3 ? 'problem' : 'mcq';
            }

            $normalized[] = [
                'id' => $idx + 1,
                'type' => $qType,
                'type_label' => $qType === 'problem' ? 'Problem Solving' : 'Conceptual MCQ',
                'question' => trim((string) $q['question']),
                'options' => $options,
                'correct_index' => $correctIdx,
                'correct_answer' => $options[$correctIdx],
                'explanation' => trim((string) ($q['explanation'] ?? 'Review the core theorem and step-by-step derivation from your syllabus.')),
            ];
        }

        if (count($normalized) !== 5) {
            Log::error('Gemini quiz normalization produced fewer than 5 valid questions', [
                'course_code' => $courseCode,
                'topic' => $topicTitle,
                'normalized_count' => count($normalized),
            ]);

            throw new AiTutorException(
                'Gemini returned malformed quiz questions. Please try generating the quiz again.',
                502,
                'invalid_quiz_payload'
            );
        }

        return [
            'questions' => $normalized,
            'provider' => 'gemini',
        ];
    }

    /**
     * Mode 3: Structured Visual Concept Map & Breakdown (strict JSON).
     *
     * @param  array<string, mixed>  $syllabusContext
     * @return array<string, mixed>
     */
    public function generateConceptDiagram(
        string $courseCode,
        string $courseTitle,
        string $topicTitle,
        array $syllabusContext = []
    ): array {
        $this->assertCourseOutlineExtractable($syllabusContext);
        $syllabusBlock = $this->buildSyllabusPromptBlock($syllabusContext);

        $systemInstruction = $this->buildLecturerSystemInstruction(
            $courseCode,
            $courseTitle,
            'Return ONLY valid JSON with this exact schema: '
            .'{"core_definition":"...","key_components":[{"title":"...","detail":"..."}],"step_by_step_process":["...","...","...","..."],"real_world_application":"...","exam_tip":"..."}. '
            .'Provide 3 or 4 key_components and 4 ordered step_by_step_process items.'
        );

        $userPrompt = "Course: {$courseCode} — {$courseTitle}\n"
            ."Focused Topic: {$topicTitle}\n\n"
            .($syllabusBlock !== '' ? $syllabusBlock."\n\n" : '')
            ."Build a structured university concept map breakdown for \"{$topicTitle}\".";

        $parsed = $this->callGeminiJson($systemInstruction, $userPrompt, maxOutputTokens: 1600);

        if (empty($parsed['core_definition']) || empty($parsed['key_components']) || ! is_array($parsed['key_components'])) {
            throw new AiTutorException(
                'Gemini returned an incomplete concept map. Please try again.',
                502,
                'invalid_diagram_payload'
            );
        }

        $diagram = [
            'core_definition' => (string) $parsed['core_definition'],
            'key_components' => array_values(array_slice($parsed['key_components'], 0, 4)),
            'step_by_step_process' => array_values(array_map('strval', array_slice((array) ($parsed['step_by_step_process'] ?? []), 0, 5))),
            'real_world_application' => (string) ($parsed['real_world_application'] ?? ''),
            'exam_tip' => (string) ($parsed['exam_tip'] ?? 'Define core terms and verify preconditions before applying formulas.'),
        ];
        $diagram['summary_text'] = $this->formatDiagramSummary($courseCode, $topicTitle, $diagram);
        $diagram['provider'] = 'gemini';

        return $diagram;
    }

    /**
     * Mode 4: 2-Minute Spoken Audio Recap Script (strict JSON).
     *
     * @param  array<string, mixed>  $syllabusContext
     * @return array<string, mixed>
     */
    public function generateAudioRecap(
        string $courseCode,
        string $courseTitle,
        string $topicTitle,
        array $syllabusContext = []
    ): array {
        $this->assertCourseOutlineExtractable($syllabusContext);
        $syllabusBlock = $this->buildSyllabusPromptBlock($syllabusContext);

        $systemInstruction = $this->buildLecturerSystemInstruction(
            $courseCode,
            $courseTitle,
            'Write a focused 2-minute spoken exam revision script. Return ONLY valid JSON: '
            .'{"headline":"...","estimated_duration":"2 min listen","sections":[{"label":"...","text":"..."}]}. '
            .'Use 4 crisp spoken sections (Core Definition, Step-by-Step Method, Common Exam Trap, Rapid 15-Second Recap). Avoid awkward symbols when spoken aloud.'
        );

        $userPrompt = "Course: {$courseCode} — {$courseTitle}\n"
            ."Focused Topic: {$topicTitle}\n\n"
            .($syllabusBlock !== '' ? $syllabusBlock."\n\n" : '')
            ."Write a 2-minute spoken university revision script covering \"{$topicTitle}\".";

        $parsed = $this->callGeminiJson($systemInstruction, $userPrompt, maxOutputTokens: 1600);

        if (empty($parsed['sections']) || ! is_array($parsed['sections'])) {
            throw new AiTutorException(
                'Gemini returned an incomplete audio recap script. Please try again.',
                502,
                'invalid_audio_payload'
            );
        }

        $sections = array_values(array_map(fn ($s) => [
            'label' => (string) ($s['label'] ?? 'Section'),
            'text' => (string) ($s['text'] ?? ''),
        ], array_slice($parsed['sections'], 0, 5)));

        return [
            'headline' => (string) ($parsed['headline'] ?? "{$courseCode}: {$topicTitle} — 2-Minute Audio Recap"),
            'estimated_duration' => (string) ($parsed['estimated_duration'] ?? '2 min listen'),
            'sections' => $sections,
            'full_script' => collect($sections)->pluck('text')->implode(' '),
            'provider' => 'gemini',
        ];
    }

    /**
     * Refuse to guess if the student uploaded an outline file that contained zero extractable text.
     *
     * @param  array<string, mixed>  $syllabusContext
     */
    protected function assertCourseOutlineExtractable(array $syllabusContext): void
    {
        if (! empty($syllabusContext['outline_unextractable'])) {
            throw new AiTutorException(
                'Your uploaded course outline file had no extractable text (it may be a scanned image PDF). Please re-upload a text-based PDF/DOCX or paste your syllabus text under Resources so the AI Tutor does not guess.',
                422,
                'outline_unextractable'
            );
        }
    }

    /**
     * Call Google Gemini API (`gemini-2.5-flash` by default) with strict systemInstruction and error reporting.
     */
    protected function callGemini(
        string $systemInstruction,
        string $userPrompt,
        ?string $responseMimeType = null,
        int $maxOutputTokens = 1600
    ): string {
        $apiKey = trim((string) config('services.gemini.key'));
        $model = trim((string) config('services.gemini.model', 'gemini-2.5-flash')) ?: 'gemini-2.5-flash';

        if ($apiKey === '') {
            Log::error('ScholarPulse Gemini API key is not configured (GEMINI_API_KEY missing).');

            throw new AiTutorException(
                'AI Tutor is not configured yet: GEMINI_API_KEY is missing in your environment settings. Add a valid Gemini API key to enable live tutoring and quizzes.',
                503,
                'gemini_not_configured'
            );
        }

        $generationConfig = [
            'temperature' => self::DEFAULT_TEMPERATURE,
            'maxOutputTokens' => $maxOutputTokens,
        ];

        if ($responseMimeType !== null) {
            $generationConfig['responseMimeType'] = $responseMimeType;
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemInstruction]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [['text' => $userPrompt]],
                ],
            ],
            'generationConfig' => $generationConfig,
        ];

        try {
            $response = Http::timeout(25)
                ->acceptJson()
                ->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                    $payload
                );
        } catch (\Throwable $e) {
            Log::error('ScholarPulse Gemini API connection exception', [
                'model' => $model,
                'message' => $e->getMessage(),
            ]);

            throw new AiTutorException(
                'Could not reach Google Gemini right now. Please check your internet connection and try again shortly.',
                502,
                'gemini_connection_error'
            );
        }

        $status = $response->status();
        if (! $response->successful()) {
            $apiMessage = (string) (data_get($response->json(), 'error.message') ?: '');
            Log::error('ScholarPulse Gemini API HTTP error', [
                'model' => $model,
                'status' => $status,
                'api_message' => $apiMessage,
                'body' => Str::limit($response->body(), 1000),
            ]);

            if ($status === 429) {
                $retryAfter = (int) ($response->header('Retry-After') ?: 30);

                throw new AiTutorException(
                    "Gemini is temporarily rate-limited due to high request volume. Please wait {$retryAfter} seconds and try again.",
                    429,
                    'gemini_rate_limited',
                    $retryAfter
                );
            }

            if ($status === 401 || $status === 403) {
                throw new AiTutorException(
                    'Gemini API authentication failed. Please verify that your GEMINI_API_KEY is valid and has Gemini API access enabled.',
                    502,
                    'gemini_auth_error'
                );
            }

            throw new AiTutorException(
                $status >= 500
                    ? 'Google Gemini is experiencing a temporary server issue. Please try again in a moment.'
                    : 'Gemini could not process that request'.($apiMessage !== '' ? ": {$apiMessage}" : '.'),
                502,
                'gemini_upstream_error'
            );
        }

        $text = data_get($response->json(), 'candidates.0.content.parts.0.text');
        if (! is_string($text) || trim($text) === '') {
            Log::error('ScholarPulse Gemini API returned empty candidate text', [
                'model' => $model,
                'payload' => Str::limit($response->body(), 1000),
            ]);

            throw new AiTutorException(
                'Gemini returned an empty response for that prompt. Please rephrase and try again.',
                502,
                'gemini_empty_response'
            );
        }

        return trim($text);
    }

    /**
     * @return array<string, mixed>
     */
    protected function callGeminiJson(string $systemInstruction, string $userPrompt, int $maxOutputTokens = 2000): array
    {
        $raw = $this->callGemini(
            $systemInstruction,
            $userPrompt,
            responseMimeType: 'application/json',
            maxOutputTokens: $maxOutputTokens
        );

        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($raw)) ?? trim($raw);
        $decoded = json_decode($clean, true);

        if (! is_array($decoded)) {
            Log::error('ScholarPulse Gemini JSON decode failure', [
                'raw_excerpt' => Str::limit($clean, 800),
            ]);

            throw new AiTutorException(
                'Gemini returned an unexpected format instead of valid JSON. Please try again.',
                502,
                'gemini_invalid_json'
            );
        }

        return $decoded;
    }

    /**
     * @param  array<string, mixed>  $diagram
     */
    protected function formatDiagramSummary(string $courseCode, string $topicTitle, array $diagram): string
    {
        $lines = [
            "SCHOLARPULSE STUDY SUMMARY — {$courseCode}: {$topicTitle}",
            '',
            '1. CORE DEFINITION:',
            $diagram['core_definition'] ?? '',
            '',
            '2. KEY COMPONENTS:',
        ];

        foreach ($diagram['key_components'] ?? [] as $comp) {
            $lines[] = '- '.($comp['title'] ?? 'Component').': '.($comp['detail'] ?? '');
        }

        $lines[] = '';
        $lines[] = '3. STEP-BY-STEP PROCESS:';
        foreach ($diagram['step_by_step_process'] ?? [] as $idx => $step) {
            $lines[] = ($idx + 1).'. '.$step;
        }

        $lines[] = '';
        $lines[] = '4. REAL-WORLD APPLICATION:';
        $lines[] = $diagram['real_world_application'] ?? '';
        $lines[] = '';
        $lines[] = 'EXAM TIP: '.($diagram['exam_tip'] ?? '');

        return implode("\n", $lines);
    }
}
