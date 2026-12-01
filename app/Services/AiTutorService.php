<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class AiTutorService
{
    public const MAX_OUTLINE_CONTEXT_CHARS = 6000;

    public function isLiveGeminiEnabled(): bool
    {
        return trim((string) config('services.gemini.key')) !== '';
    }

    /**
     * Build a safe, truncated syllabus context block for AI prompts from a course's uploaded outline.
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
            $rawOutline = mb_substr($rawOutline, 0, self::MAX_OUTLINE_CONTEXT_CHARS);
        }

        if (empty($topics) && empty($books) && $rawOutline === '') {
            return '';
        }

        $parts = ['OFFICIAL COURSE SYLLABUS CONTEXT (align strictly with this syllabus):'];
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
            $parts[] = "Course Outline Excerpt:\n{$rawOutline}";
        }

        return implode("\n\n", $parts);
    }

    /**
     * Mode 1: Step-by-Step Conversational Tutor.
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
        $syllabusBlock = $this->buildSyllabusPromptBlock($syllabusContext);

        if ($this->isLiveGeminiEnabled()) {
            $transcript = collect($history)
                ->take(-6)
                ->map(fn ($m) => strtoupper($m['role']).': '.$m['content'])
                ->implode("\n");

            $systemPrompt = 'You are ScholarPulse AI Tutor. Answer the student\'s exact question directly and accurately, grounded in the lecturer\'s course syllabus when provided. Keep every answer to a maximum of 4 short bullet points (under 12 words each) with **bold key terms**, unless the student explicitly asks for more detail.';
            $contextHeader = "Selected course context: {$courseCode} ({$courseTitle}) — Topic: \"{$topicTitle}\".";
            $fullPrompt = $contextHeader."\n\n"
                .($syllabusBlock !== '' ? $syllabusBlock."\n\n" : '')
                .($transcript !== '' ? "Recent conversation:\n{$transcript}\n\n" : '')
                ."Student's exact question: {$prompt}";

            $live = $this->callGeminiText($systemPrompt, $fullPrompt);
            if ($live !== null) {
                return [
                    'reply' => $live,
                    'provider' => 'gemini',
                ];
            }
        }

        return [
            'reply' => $this->buildFallbackTutorReply($courseCode, $courseTitle, $topicTitle, $prompt, $syllabusContext),
            'provider' => 'zero-config',
        ];
    }

    /**
     * Mode 2: 5-Question University Exam Practice Quiz Drill (mix of conceptual MCQs & problem-solving/derivation).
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
        $syllabusBlock = $this->buildSyllabusPromptBlock($syllabusContext);

        if ($allowLiveApi && $this->isLiveGeminiEnabled()) {
            $systemPrompt = 'You are an expert university exam setter. Return ONLY valid JSON with no markdown code fences. Format: {"questions":[{"id":1,"type":"mcq","question":"...","options":["...","...","...","..."],"correct_index":0,"explanation":"..."}]} with exactly 5 distinct university exam-style questions: questions 1-3 must have "type":"mcq" (conceptual MCQs) and questions 4-5 must have "type":"problem" (short problem-solving or derivation questions with 4 candidate answers and clear step-by-step derivation in explanation). Ground every question strictly in the provided syllabus topic and outline.';
            $userPrompt = "Generate 5 university exam-style practice questions for {$courseCode}: {$courseTitle}, strictly grounded in \"{$topicTitle}\" (variation seed #{$variant}). Each question must have 4 realistic options, a 0-based correct_index, type (\"mcq\" or \"problem\"), and a concise step-by-step explanation."
                .($syllabusBlock !== '' ? "\n\n{$syllabusBlock}" : '');

            $parsed = $this->callGeminiJson($systemPrompt, $userPrompt);
            if (is_array($parsed) && isset($parsed['questions']) && is_array($parsed['questions']) && count($parsed['questions']) >= 5) {
                $normalized = [];
                foreach (array_slice($parsed['questions'], 0, 5) as $idx => $q) {
                    if (! isset($q['question'], $q['options']) || ! is_array($q['options']) || count($q['options']) < 4) {
                        continue;
                    }
                    $qType = strtolower((string) ($q['type'] ?? ($idx >= 3 ? 'problem' : 'mcq')));
                    if (! in_array($qType, ['mcq', 'problem'], true)) {
                        $qType = $idx >= 3 ? 'problem' : 'mcq';
                    }
                    $normalized[] = [
                        'id' => $idx + 1,
                        'type' => $qType,
                        'type_label' => $qType === 'problem' ? 'Problem Solving' : 'Conceptual MCQ',
                        'question' => (string) $q['question'],
                        'options' => array_values(array_map('strval', array_slice($q['options'], 0, 4))),
                        'correct_index' => max(0, min(3, (int) ($q['correct_index'] ?? 0))),
                        'explanation' => (string) ($q['explanation'] ?? 'Review the core theorem and derivation steps for this syllabus topic.'),
                    ];
                }

                if (count($normalized) === 5) {
                    return [
                        'questions' => $normalized,
                        'provider' => 'gemini',
                    ];
                }
            }
        }

        return [
            'questions' => $this->buildFallbackQuiz($courseCode, $courseTitle, $topicTitle, $variant, $syllabusContext),
            'provider' => 'zero-config',
        ];
    }

    /**
     * Mode 3: Structured Visual Concept Map & Breakdown.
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
        $syllabusBlock = $this->buildSyllabusPromptBlock($syllabusContext);

        if ($this->isLiveGeminiEnabled()) {
            $systemPrompt = 'You are a university visual study architect. Return ONLY valid JSON with no markdown fences: {"core_definition":"...","key_components":[{"title":"...","detail":"..."}],"step_by_step_process":["...","...","...","..."],"real_world_application":"...","exam_tip":"..."}. Provide 3 or 4 key_components and 4 ordered step_by_step_process items.';
            $userPrompt = "Create a clear concept map breakdown for {$courseCode} ({$courseTitle}) on the topic \"{$topicTitle}\"."
                .($syllabusBlock !== '' ? "\n\n{$syllabusBlock}" : '');

            $parsed = $this->callGeminiJson($systemPrompt, $userPrompt);
            if (is_array($parsed) && ! empty($parsed['core_definition']) && ! empty($parsed['key_components'])) {
                $diagram = [
                    'core_definition' => (string) $parsed['core_definition'],
                    'key_components' => array_values(array_slice($parsed['key_components'], 0, 4)),
                    'step_by_step_process' => array_values(array_map('strval', array_slice((array) ($parsed['step_by_step_process'] ?? []), 0, 5))),
                    'real_world_application' => (string) ($parsed['real_world_application'] ?? ''),
                    'exam_tip' => (string) ($parsed['exam_tip'] ?? 'Always define terms clearly before applying the formula or algorithm.'),
                ];
                $diagram['summary_text'] = $this->formatDiagramSummary($courseCode, $topicTitle, $diagram);
                $diagram['provider'] = 'gemini';

                return $diagram;
            }
        }

        return $this->buildFallbackDiagram($courseCode, $courseTitle, $topicTitle);
    }

    /**
     * Mode 4: 2-Minute Spoken Audio Recap Script.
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
        $syllabusBlock = $this->buildSyllabusPromptBlock($syllabusContext);

        if ($this->isLiveGeminiEnabled()) {
            $systemPrompt = 'You are a warm, engaging university revision coach creating a 2-minute spoken audio recap script. Return ONLY valid JSON with no markdown fences: {"headline":"...","estimated_duration":"2 min listen","sections":[{"label":"...","text":"..."}]}. Use 4 crisp spoken sections (Hook & Core Idea, Step-by-Step Walkthrough, Common Exam Trap, Rapid 15-Second Memory Recap). Avoid symbols that sound awkward when spoken aloud.';
            $userPrompt = "Write a 2-minute spoken revision script for {$courseCode} ({$courseTitle}) covering \"{$topicTitle}\"."
                .($syllabusBlock !== '' ? "\n\n{$syllabusBlock}" : '');

            $parsed = $this->callGeminiJson($systemPrompt, $userPrompt);
            if (is_array($parsed) && ! empty($parsed['sections']) && is_array($parsed['sections'])) {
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
        }

        return $this->buildFallbackAudioRecap($courseCode, $courseTitle, $topicTitle);
    }

    protected function callGeminiText(string $systemPrompt, string $userPrompt): ?string
    {
        $apiKey = trim((string) config('services.gemini.key'));
        $model = trim((string) config('services.gemini.model', 'gemini-2.5-flash')) ?: 'gemini-2.5-flash';

        if ($apiKey === '') {
            return null;
        }

        try {
            $response = Http::timeout(20)->post(
                "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}",
                [
                    'system_instruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => [
                        [
                            'role' => 'user',
                            'parts' => [['text' => $userPrompt]],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.6,
                        'maxOutputTokens' => 1400,
                    ],
                ]
            );

            if (! $response->successful()) {
                Log::warning('ScholarPulse Gemini API error', [
                    'model' => $model,
                    'status' => $response->status(),
                    'body' => Str::limit($response->body(), 1000),
                ]);

                return null;
            }

            $text = data_get($response->json(), 'candidates.0.content.parts.0.text');
            if (! is_string($text) || trim($text) === '') {
                Log::warning('ScholarPulse Gemini API returned empty candidate text', [
                    'model' => $model,
                    'payload' => Str::limit($response->body(), 1000),
                ]);

                return null;
            }

            return trim($text);
        } catch (\Throwable $e) {
            Log::error('ScholarPulse Gemini API exception', [
                'model' => $model,
                'message' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    protected function callGeminiJson(string $systemPrompt, string $userPrompt): ?array
    {
        $raw = $this->callGeminiText($systemPrompt, $userPrompt);
        if ($raw === null) {
            return null;
        }

        $clean = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($raw)) ?? trim($raw);
        $decoded = json_decode($clean, true);

        return is_array($decoded) ? $decoded : null;
    }

    protected function detectDomain(string $courseCode, string $courseTitle, string $topicTitle): string
    {
        $haystack = Str::lower("{$courseCode} {$courseTitle} {$topicTitle}");

        if (Str::contains($haystack, ['tree', 'avl', 'graph', 'dijkstra', 'algorithm', 'big-o', 'hash', 'stack', 'queue', 'linked list', 'sort', 'data structure'])) {
            return 'dsa';
        }
        if (Str::contains($haystack, ['calculus', 'sequence', 'series', 'continuity', 'integral', 'derivative', 'cauchy', 'matrix', 'algebra', 'mat '])) {
            return 'math';
        }
        if (Str::contains($haystack, ['network', 'tcp', 'udp', 'subnet', 'ip', 'osi', 'security', 'routing', 'protocol', 'http'])) {
            return 'networks';
        }
        if (Str::contains($haystack, ['database', 'sql', 'normal', 'bcnf', 'transaction', 'acid', 'er diagram'])) {
            return 'database';
        }

        return 'general';
    }

    protected function isPresetChipPrompt(string $prompt): bool
    {
        $normalized = Str::lower(trim($prompt));

        return in_array($normalized, [
            'explain this concept from scratch',
            'walk through a solved exam question',
            'give me 3 memory tricks',
            'common exam traps to avoid',
        ], true);
    }

    /**
     * @param  array<string, mixed>  $syllabusContext
     */
    protected function buildFallbackTutorReply(
        string $courseCode,
        string $courseTitle,
        string $topicTitle,
        string $prompt,
        array $syllabusContext = []
    ): string {
        $cleanPrompt = trim($prompt);
        $lowerPrompt = Str::lower($cleanPrompt);
        $isPresetChip = $this->isPresetChipPrompt($cleanPrompt);

        // When the student types a custom question, focus dynamically on their actual question rather than forcing a week title
        $subject = $isPresetChip ? $topicTitle : $cleanPrompt;
        $promptDomain = $this->detectDomain('', '', $cleanPrompt);
        $domain = $promptDomain !== 'general'
            ? $promptDomain
            : ($isPresetChip ? $this->detectDomain($courseCode, $courseTitle, $topicTitle) : 'general');

        if (Str::contains($lowerPrompt, ['trick', 'memory', 'remember', 'mnemonic'])) {
            return "### {$subject}\n\n"
                ."- **Define First:** State the core rule in one short line.\n"
                ."- **Small Trace:** Test on `n = 1` before solving big cases.\n"
                ."- **Check Edges:** Verify extreme limits and signs immediately.\n"
                .'- **Recall Aloud:** Summarize the rule in ten plain words.';
        }

        if (Str::contains($lowerPrompt, ['trap', 'mistake', 'avoid', 'pitfall'])) {
            $specificTrap = match ($domain) {
                'dsa' => '**Complexity:** Separate average `O(log n)` from worst-case `O(n)`.',
                'math' => '**Hypotheses:** Verify theorem conditions before applying any rule.',
                'networks' => '**Subnetting:** Always subtract 2 for network and broadcast IDs.',
                'database' => '**Normal Forms:** Remove transitive dependencies for 3NF and BCNF.',
                default => '**Assumptions:** Confirm exact conditions before applying any formula.',
            };

            return "### {$subject}\n\n"
                ."- {$specificTrap}\n"
                ."- **Method Marks:** Show intermediate steps on every calculation.\n"
                .'- **Final Check:** Verify units, signs, and variable labels.';
        }

        if (Str::contains($lowerPrompt, ['solved', 'walk through', 'example', 'past question', 'problem'])) {
            $walkthrough = match ($domain) {
                'dsa' => "- **Insert `[30, 10, 20]`:** Node `30` hits `+2`, child `10` hits `-1`.\n"
                    ."- **Left-Rotate `10`:** Moves `20` directly above `10`.\n"
                    ."- **Right-Rotate `30`:** Makes `20` the balanced root.\n"
                    .'- **Complexity:** Tree height stays `O(log n)` worst-case.',
                'math' => "- **Given:** Find limit of `(2n + 1) / (n + 3)`.\n"
                    ."- **Divide by `n`:** Rewrite as `(2 + 1/n) / (1 + 3/n)`.\n"
                    ."- **Apply Limit:** Terms `1/n` and `3/n` approach `0`.\n"
                    .'- **Answer:** Sequence converges to `2`.',
                'networks' => "- **Split `192.168.10.0/24`:** Borrow 2 bits for 4 subnets (`/26`).\n"
                    ."- **Block Size:** `256 - 192 = 64` addresses per subnet.\n"
                    ."- **Usable Hosts:** `62` valid host IPs per subnet.\n"
                    .'- **Ranges:** `.0`, `.64`, `.128`, and `.192`.',
                default => "- **Extract Givens:** List known values and governing rule.\n"
                    ."- **Apply Rule:** Substitute cleanly step by step.\n"
                    .'- **Verify Answer:** Check units, signs, and boundary limits.',
            };

            return "### {$subject}\n\n{$walkthrough}";
        }

        $coreBullet = match ($domain) {
            'dsa' => '**Core Idea:** Keeps lookups, updates, and height fast and predictable.',
            'math' => '**Core Idea:** Links formal definitions to exact convergence and limit rules.',
            'networks' => '**Core Idea:** Controls reliable, ordered, and addressed packet delivery.',
            'database' => '**Core Idea:** Prevents redundancy and protects data integrity.',
            default => '**Core Idea:** Connects definition, rule, and one worked example.',
        };

        return "### {$subject}\n\n"
            ."- {$coreBullet}\n"
            ."- **Key Rule:** State the exact definition and constraints first.\n"
            ."- **Work Small:** Trace one tiny example from input to output.\n"
            .'- **Verify Limits:** Check edge cases before finalizing your answer.';
    }

    /**
     * @param  array<string, mixed>  $syllabusContext
     * @return array<int, array<string, mixed>>
     */
    protected function buildFallbackQuiz(
        string $courseCode,
        string $courseTitle,
        string $topicTitle,
        int $variant = 0,
        array $syllabusContext = []
    ): array {
        $syllabusTopics = array_values(array_filter(
            array_map(fn ($t) => trim((string) $t), is_array($syllabusContext['extracted_topics'] ?? null) ? $syllabusContext['extracted_topics'] : []),
            fn (string $t) => $t !== ''
        ));
        $recommendedBooks = array_values(array_filter(
            array_map(fn ($b) => trim((string) $b), is_array($syllabusContext['recommended_books'] ?? null) ? $syllabusContext['recommended_books'] : []),
            fn (string $b) => $b !== ''
        ));

        $effectiveTopic = trim($topicTitle);
        if (strcasecmp($effectiveTopic, 'All Syllabus Topics') === 0 || $effectiveTopic === '') {
            $effectiveTopic = ! empty($syllabusTopics)
                ? implode(', ', array_slice($syllabusTopics, 0, 3))
                : $courseTitle;
        }

        $domain = $this->detectDomain($courseCode, $courseTitle, $effectiveTopic);
        $bookHint = ! empty($recommendedBooks) ? " (Reference: {$recommendedBooks[0]})" : '';

        if ($domain === 'dsa') {
            $bank = [
                [
                    'type' => 'mcq',
                    'question' => "In {$courseCode} ({$effectiveTopic}), why do balanced structures like AVL trees enforce a strict height invariant?",
                    'options' => [
                        'To keep search, insertion, and deletion guaranteed at O(log n) in the worst case',
                        'To eliminate the need for pointers between nodes',
                        'To force every level to contain only prime numbers',
                        'To guarantee O(1) worst-case sorting without comparisons',
                    ],
                    'correct_index' => 0,
                    'explanation' => "Step 1: Recall worst-case BST height can degrade to O(n) on sorted inserts. Step 2: Enforcing |height(left) - height(right)| ≤ 1 keeps height bounded by O(log n).{$bookHint}",
                ],
                [
                    'type' => 'mcq',
                    'question' => "Which Big-O complexity best describes an algorithm that halves the remaining search space on every step in {$effectiveTopic}?",
                    'options' => ['O(n²)', 'O(n)', 'O(log n)', 'O(2^n)'],
                    'correct_index' => 2,
                    'explanation' => 'Step 1: After k halving steps, remaining elements equal n / 2^k. Step 2: Solving n / 2^k = 1 gives k = log₂(n), yielding O(log n).',
                ],
                [
                    'type' => 'mcq',
                    'question' => 'When analyzing an algorithm for an exam, what does Big-O notation formally describe?',
                    'options' => [
                        'Exact wall-clock milliseconds on a specific CPU',
                        'An asymptotic upper bound on growth rate as input size n grows large',
                        'Only the memory allocated on the stack',
                        'The minimum possible number of lines of code',
                    ],
                    'correct_index' => 1,
                    'explanation' => 'Step 1: f(n) = O(g(n)) iff ∃ c > 0, n₀ such that f(n) ≤ c·g(n) for all n ≥ n₀. Step 2: Constants and hardware speed drop out asymptotically.',
                ],
                [
                    'type' => 'problem',
                    'question' => "[Problem Solving — {$effectiveTopic}] Starting from an empty AVL tree, you insert keys 30, 10, then 20. Node 30 has balance factor +2 and child 10 has balance factor -1. Which sequence restores balance and which key becomes the new root?",
                    'options' => [
                        'Single Left Rotation on 30 → root becomes 10',
                        'Single Right Rotation on 30 → root becomes 10',
                        'Left-Right (LR) Double Rotation: Left-rotate 10, then Right-rotate 30 → root becomes 20',
                        'Right-Left (RL) Double Rotation: Right-rotate 20, then Left-rotate 10 → root becomes 30',
                    ],
                    'correct_index' => 2,
                    'explanation' => 'Step 1: Opposite balance signs (+2 at 30, -1 at 10) indicate a Left-Right zig-zag. Step 2: Left-rotate 10 so 20 moves above 10. Step 3: Right-rotate 30 so 20 becomes root with children 10 and 30.',
                ],
                [
                    'type' => 'problem',
                    'question' => "[Derivation — {$effectiveTopic}] Solve the recurrence T(n) = 2T(n/2) + n with T(1) = 1 using the Master Theorem (or recursion tree). What is the tight bound?",
                    'options' => ['Θ(n)', 'Θ(n log n)', 'Θ(n²)', 'Θ(log n)'],
                    'correct_index' => 1,
                    'explanation' => 'Step 1: Identify a = 2, b = 2, f(n) = n. Step 2: Compute n^(log_b a) = n^(log₂ 2) = n. Step 3: Since f(n) = Θ(n^(log_b a)), Master Theorem Case 2 yields T(n) = Θ(n log n).',
                ],
            ];
        } elseif ($domain === 'math') {
            $bank = [
                [
                    'type' => 'mcq',
                    'question' => "In {$courseCode} ({$effectiveTopic}), which property guarantees that every non-empty subset of ℝ bounded above has a least upper bound?",
                    'options' => ['Commutative Axiom', 'Completeness Axiom', 'Triangle Inequality', 'Chain Rule'],
                    'correct_index' => 1,
                    'explanation' => "The Completeness Axiom of ℝ guarantees a supremum exists for every non-empty set bounded above.{$bookHint}",
                ],
                [
                    'type' => 'mcq',
                    'question' => 'In the real number system ℝ, a sequence converges if and only if it is:',
                    'options' => ['Strictly increasing', 'A Cauchy sequence', 'Unbounded above', 'Alternating in sign'],
                    'correct_index' => 1,
                    'explanation' => 'By the Cauchy Criterion in the complete metric space ℝ, convergence and the Cauchy property are logically equivalent.',
                ],
                [
                    'type' => 'mcq',
                    'question' => 'According to the Heine-Cantor theorem, every continuous function on a closed and bounded interval [a, b] is:',
                    'options' => ['Constant', 'Linear', 'Uniformly continuous', 'Differentiable everywhere'],
                    'correct_index' => 2,
                    'explanation' => 'Compactness of [a, b] upgrades pointwise continuity to uniform continuity across the entire interval.',
                ],
                [
                    'type' => 'problem',
                    'question' => "[Problem Solving — {$effectiveTopic}] Evaluate lim(n→∞) (3n² + 5n - 1) / (2n² + 7) by dividing numerator and denominator by the highest power of n.",
                    'options' => ['0', '3/2', '5/7', '∞'],
                    'correct_index' => 1,
                    'explanation' => 'Step 1: Divide numerator and denominator by n² to obtain (3 + 5/n - 1/n²) / (2 + 7/n²). Step 2: As n → ∞, terms with 1/n and 1/n² vanish. Step 3: The limit equals 3/2.',
                ],
                [
                    'type' => 'problem',
                    'question' => "[Derivation — {$effectiveTopic}] Apply the Ratio Test to Σ (n! / 3^n). What is L = lim(n→∞) |a_{n+1} / a_n| and what does it imply?",
                    'options' => [
                        'L = 1/3 → Series converges absolutely',
                        'L = 1 → Ratio Test is inconclusive',
                        'L = ∞ → Series diverges',
                        'L = 0 → Series converges conditionally',
                    ],
                    'correct_index' => 2,
                    'explanation' => 'Step 1: Compute |a_{n+1}/a_n| = ((n+1)! / 3^{n+1}) · (3^n / n!) = (n+1)/3. Step 2: Take lim(n→∞) (n+1)/3 = ∞ > 1. Step 3: By the Ratio Test, the series diverges.',
                ],
            ];
        } else {
            $secondTopic = $syllabusTopics[1] ?? $courseTitle;
            $bank = [
                [
                    'type' => 'mcq',
                    'question' => "In {$courseCode} ({$effectiveTopic}), what must your opening step establish in a university exam question?",
                    'options' => [
                        "The formal definition, assumptions, and governing rule for {$effectiveTopic}",
                        'An unverified guess before showing any derivation',
                        'Unrelated definitions from a different discipline',
                        'Skipping directly to the conclusion without preconditions',
                    ],
                    'correct_index' => 0,
                    'explanation' => "Step 1: State the exact definition and constraints of {$effectiveTopic}. Step 2: Confirm hypotheses before applying formulas to secure full method marks.{$bookHint}",
                ],
                [
                    'type' => 'mcq',
                    'question' => "Why do {$courseTitle} examiners test edge cases and counterexamples on \"{$effectiveTopic}\"?",
                    'options' => [
                        'To verify whether you understand the exact boundaries where a principle holds or fails',
                        'Because boundary conditions never matter in real applications',
                        'Only to lengthen the exam script',
                        'Because assumptions can always be ignored',
                    ],
                    'correct_index' => 0,
                    'explanation' => 'Boundary cases directly distinguish deep conceptual mastery of preconditions from surface memorization.',
                ],
                [
                    'type' => 'mcq',
                    'question' => "How does \"{$effectiveTopic}\" integrate with \"{$secondTopic}\" across your {$courseCode} syllabus?",
                    'options' => [
                        'They are completely unrelated syllabus units',
                        'It supplies foundational rules that feed directly into multi-step synthesis and analysis questions',
                        'It replaces the need to verify assumptions later in the course',
                        'It is only applicable outside academic assessments',
                    ],
                    'correct_index' => 1,
                    'explanation' => 'University syllabi build cumulatively—linking weekly syllabus units unlocks high-weight Section B synthesis questions.',
                ],
                [
                    'type' => 'problem',
                    'question' => "[Problem Solving — {$effectiveTopic}] Given a two-stage {$courseCode} calculation where input constraints double while a key parameter stays fixed, what is the disciplined derivation workflow?",
                    'options' => [
                        'Skip writing intermediate substitutions and estimate mentally',
                        'Write the governing equation, substitute the scaled variables symbolically, simplify ratios, then verify units and bounds',
                        'Ignore the fixed parameter and average the raw numbers',
                        'Substitute random values without checking dimensions',
                    ],
                    'correct_index' => 1,
                    'explanation' => 'Step 1: State the governing relationship symbolically. Step 2: Substitute scaled quantities cleanly. Step 3: Cancel common factors to expose the exact scaling law. Step 4: Verify units and boundary limits.',
                ],
                [
                    'type' => 'problem',
                    'question' => "[Derivation — {$effectiveTopic}] When proving or justifying a result in {$courseCode} Section B, which final verification step catches sign, unit, or logic errors immediately?",
                    'options' => [
                        'Erasing earlier lines so only the final statement remains',
                        'Testing the derived expression against a trivial base case (e.g., n = 1 or zero input) and checking dimensional consistency',
                        'Flipping signs if the magnitude seems unfamiliar',
                        'Omitting units because graders infer them automatically',
                    ],
                    'correct_index' => 1,
                    'explanation' => 'Step 1: Evaluate your derived formula at a known base case or boundary limit. Step 2: Confirm units/dimensions match on both sides before moving on.',
                ],
            ];
        }

        // Rotate order slightly on retry variants while keeping consistent type_label badges
        $shift = $variant % count($bank);
        if ($shift > 0) {
            $bank = array_merge(array_slice($bank, $shift), array_slice($bank, 0, $shift));
        }

        return collect($bank)->values()->map(function (array $item, int $idx) {
            $type = $item['type'] ?? ($idx >= 3 ? 'problem' : 'mcq');

            return array_merge([
                'id' => $idx + 1,
                'type' => $type,
                'type_label' => $type === 'problem' ? 'Problem Solving' : 'Conceptual MCQ',
            ], $item);
        })->all();
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildFallbackDiagram(string $courseCode, string $courseTitle, string $topicTitle): array
    {
        $domain = $this->detectDomain($courseCode, $courseTitle, $topicTitle);

        $diagram = match ($domain) {
            'dsa' => [
                'core_definition' => "{$topicTitle} ({$courseCode}) defines how data is structured and manipulated to achieve predictable asymptotic time and space performance.",
                'key_components' => [
                    ['title' => 'Structural Invariant', 'detail' => 'The rule that stays true after every insert, update, or delete (e.g., BST ordering or AVL balance factor ∈ {-1, 0, +1}).'],
                    ['title' => 'Core Operations', 'detail' => 'Search, Insert, Delete, and Traverse — each analyzed for best, average, and worst-case cost.'],
                    ['title' => 'Complexity Trade-Off', 'detail' => 'Balancing O(log n) / O(1) lookup speed against extra pointer or rebalancing overhead.'],
                ],
                'step_by_step_process' => [
                    'Identify input size n and required operations (lookup, update, ordering).',
                    'Apply the operation while tracking pointers, indices, or balance factors.',
                    'Restore the structural invariant (e.g., rotate, heapify, or rehash) if violated.',
                    'State the final Big-O time and auxiliary space complexity clearly.',
                ],
                'real_world_application' => 'Powers database B-tree indexes, OS process schedulers, GPS shortest-path routing, and high-throughput web caches.',
                'exam_tip' => 'Draw the state after every single step in trace questions—even a neat intermediate diagram earns strong partial marks.',
            ],
            'math' => [
                'core_definition' => "{$topicTitle} ({$courseCode}) establishes rigorous analytical conditions for limits, convergence, continuity, or rate of change.",
                'key_components' => [
                    ['title' => 'Formal Definition', 'detail' => 'Axioms and quantifiers (ε-δ, Cauchy criterion, or supremum) that pin down exact behavior.'],
                    ['title' => 'Key Theorems', 'detail' => 'Named results (Bolzano-Weierstrass, MVT, Heine-Cantor, Fubini) with explicit hypotheses.'],
                    ['title' => 'Decision Tests', 'detail' => 'Structured tests (Ratio, Root, Comparison, Integral) to classify convergence quickly.'],
                ],
                'step_by_step_process' => [
                    'Check the domain and verify all theorem hypotheses first.',
                    'Simplify or bound the expression algebraically (factor highest power or isolate ε).',
                    'Apply the matching theorem or convergence test line by line.',
                    'Write a clear concluding sentence linking back to the original statement.',
                ],
                'real_world_application' => 'Underpins signal processing, machine learning gradient optimization, financial modeling, and physics simulations.',
                'exam_tip' => 'Never apply a theorem without writing one short line confirming its conditions are satisfied.',
            ],
            default => [
                'core_definition' => "{$topicTitle} is a foundational pillar of {$courseCode} ({$courseTitle}) that connects core theory directly to structured analytical problem-solving.",
                'key_components' => [
                    ['title' => 'Core Principle', 'detail' => "The central law, definition, or architecture governing {$topicTitle}."],
                    ['title' => 'Key Variables & Rules', 'detail' => 'The exact inputs, constraints, and relationships tested in calculations or proofs.'],
                    ['title' => 'Edge Cases & Limits', 'detail' => 'Special boundary scenarios where standard assumptions change or break down.'],
                ],
                'step_by_step_process' => [
                    'Extract known values, constraints, and the target question goal.',
                    'Select the governing rule or framework from your lecture notes.',
                    'Execute each transformation transparently, showing every intermediate step.',
                    'Verify your final output against constraints and summarize the takeaway.',
                ],
                'real_world_application' => "Applied directly in professional {$courseTitle} workflows, system design, and real-world analytical decision-making.",
                'exam_tip' => 'Summarize this 4-stage flow onto one index card before exam week for rapid 60-second recall.',
            ],
        };

        $diagram['summary_text'] = $this->formatDiagramSummary($courseCode, $topicTitle, $diagram);
        $diagram['provider'] = 'zero-config';

        return $diagram;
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

    /**
     * @return array<string, mixed>
     */
    protected function buildFallbackAudioRecap(string $courseCode, string $courseTitle, string $topicTitle): array
    {
        $sections = [
            [
                'label' => '1. Hook & Core Idea (30s)',
                'text' => "Welcome to your 2-minute ScholarPulse audio recap for {$courseCode}, {$courseTitle}. Today we are locking in {$topicTitle}. Think of this topic as one of the high-yield pillars lecturers love testing because it connects theory directly to step-by-step execution.",
            ],
            [
                'label' => '2. Step-by-Step Walkthrough (45s)',
                'text' => "Here is the exact mental flow to follow in the exam hall. First, state the core definition and any required assumptions cleanly in one sentence. Second, break the problem into small sequential transitions, checking that the main rule or invariant stays valid after every step. Third, label your final result clearly with units or complexity bounds.",
            ],
            [
                'label' => '3. Common Exam Trap to Avoid (25s)',
                'text' => "Watch out for the number one mistake students make on {$topicTitle}: rushing straight to a final answer without verifying boundary conditions or showing intermediate working. Even a two-line justification protects your method marks.",
            ],
            [
                'label' => '4. Rapid 15-Second Memory Lock (20s)',
                'text' => "Quick recap before you hit pause: Define the rule, trace one clean step at a time, check the boundary case, and conclude clearly. You have got this—jump into the 5-question Quiz Drill next to lock in 100 percent recall!",
            ],
        ];

        return [
            'headline' => "{$courseCode}: {$topicTitle} — 2-Minute Spoken Revision",
            'estimated_duration' => '2 min listen',
            'sections' => $sections,
            'full_script' => collect($sections)->pluck('text')->implode(' '),
            'provider' => 'zero-config',
        ];
    }
}
