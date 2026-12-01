<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Parser as PdfParser;

class CourseOutlineParserService
{
    /**
     * Extract plain text from an uploaded PDF, DOCX, or TXT course outline without relying on external binaries.
     */
    public function extractTextFromFile(UploadedFile $file): string
    {
        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_readable($realPath)) {
            return '';
        }

        $binary = file_get_contents($realPath);
        if ($binary === false || $binary === '') {
            return '';
        }

        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: '');

        if ($extension === 'docx' || (str_starts_with($binary, "PK\x03\x04") && $extension !== 'pdf')) {
            return $this->extractTextFromDocxPath($realPath);
        }

        if ($extension === 'pdf' || str_starts_with($binary, '%PDF-')) {
            return $this->extractTextFromPdfBinary($binary);
        }

        return $this->cleanText($binary);
    }

    /**
     * Extract plain text from a Word (.docx) file using PHP's built-in ZipArchive class.
     */
    public function extractTextFromDocxPath(string $path): string
    {
        if (! class_exists(\ZipArchive::class) || ! is_readable($path)) {
            return '';
        }

        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            return '';
        }

        try {
            $xml = $zip->getFromName('word/document.xml');
            if (! is_string($xml) || $xml === '') {
                return '';
            }

            return $this->extractTextFromWordXml($xml);
        } finally {
            $zip->close();
        }
    }

    /**
     * Extract plain text from raw WordprocessingML (word/document.xml) content.
     */
    public function extractTextFromWordXml(string $xml): string
    {
        // Preserve logical line breaks, table rows, tabs, and cell boundaries before stripping XML tags
        $formatted = (string) preg_replace('/<\/w:p>|<\/w:tr>|<w:br\b[^>]*\/?>|<w:cr\b[^>]*\/?>/i', "\n", $xml);
        $formatted = (string) preg_replace('/<w:tab\b[^>]*\/?>|<\/w:tc>/i', ' ', $formatted);

        $plain = html_entity_decode(strip_tags($formatted), ENT_QUOTES | ENT_XML1, 'UTF-8');

        return $this->cleanText($plain);
    }

    /**
     * Extract text from raw PDF bytes using smalot/pdfparser with a pure-PHP regex/stream fallback.
     */
    public function extractTextFromPdfBinary(string $binary): string
    {
        try {
            $parser = new PdfParser;
            $pdf = $parser->parseContent($binary);
            $text = $this->cleanText($pdf->getText());

            if (strlen($text) >= 20) {
                return $text;
            }
        } catch (\Throwable $e) {
            Log::info('PdfParser fallback triggered for course outline', ['error' => $e->getMessage()]);
        }

        return $this->extractPdfTextFallback($binary);
    }

    /**
     * Pure-PHP stream/regex PDF text extractor fallback for simple or non-standard PDFs.
     */
    protected function extractPdfTextFallback(string $binary): string
    {
        $chunks = [];

        // 1. Decompress FlateDecode / content streams when present
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $binary, $streamMatches)) {
            foreach ($streamMatches[1] as $stream) {
                $decoded = @gzuncompress($stream);
                if ($decoded === false) {
                    $decoded = @gzinflate($stream);
                }
                $target = $decoded !== false ? $decoded : $stream;
                $extracted = $this->extractPdfTextOperators($target);
                if ($extracted !== '') {
                    $chunks[] = $extracted;
                }
            }
        }

        // 2. Also scan top-level uncompressed PDF content
        if (empty($chunks)) {
            $direct = $this->extractPdfTextOperators($binary);
            if ($direct !== '') {
                $chunks[] = $direct;
            }
        }

        return $this->cleanText(implode("\n", $chunks));
    }

    protected function extractPdfTextOperators(string $content): string
    {
        $lines = [];

        // Match (Text) Tj and [(Text) -10 (More)] TJ blocks
        if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)\s*Tj/s', $content, $tjMatches)) {
            foreach ($tjMatches[1] as $raw) {
                $lines[] = stripcslashes($raw);
            }
        }

        if (preg_match_all('/\[(.*?)\]\s*TJ/s', $content, $tjArrayMatches)) {
            foreach ($tjArrayMatches[1] as $arrBody) {
                if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)/s', $arrBody, $parts)) {
                    $lines[] = implode('', array_map('stripcslashes', $parts[1]));
                }
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Extract structured syllabus topics, recommended textbooks, and targeted search queries
     * using Gemini 2.5 Flash (when GEMINI_API_KEY is configured) or Zero-Config regex parsing.
     *
     * @return array{
     *     topics: array<int, string>,
     *     recommended_books: array<int, string>,
     *     search_queries: array<int, string>,
     *     provider: string
     * }
     */
    public function parseOutline(string $rawText, string $courseCode = '', string $courseTitle = ''): array
    {
        $cleaned = $this->cleanText($rawText);
        if ($cleaned === '') {
            return [
                'topics' => [],
                'recommended_books' => [],
                'search_queries' => [],
                'provider' => 'zero-config',
            ];
        }

        $apiKey = trim((string) config('services.gemini.key', ''));
        if ($apiKey !== '') {
            $geminiResult = $this->extractWithGemini($cleaned, $courseCode, $courseTitle, $apiKey);
            if ($geminiResult !== null && ! empty($geminiResult['topics'])) {
                return $geminiResult;
            }
        }

        return $this->extractWithRegexFallback($cleaned, $courseTitle);
    }

    /**
     * Call Gemini (gemini-2.5-flash) with strict JSON schema output to extract syllabus topics,
     * recommended books, and targeted academic search queries.
     *
     * @return array{
     *     topics: array<int, string>,
     *     recommended_books: array<int, string>,
     *     search_queries: array<int, string>,
     *     provider: string
     * }|null
     */
    protected function extractWithGemini(string $cleanedText, string $courseCode, string $courseTitle, string $apiKey): ?array
    {
        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
        $excerpt = mb_substr($cleanedText, 0, 14000);

        $systemPrompt = 'You are an expert university syllabus parser. Return ONLY valid JSON (no markdown code fences) with this exact schema: {"topics":["..."],"recommended_books":["..."],"search_queries":["..."]}. Rules: "topics" must contain 6 to 14 concise ordered core syllabus topics/weeks (strip redundant "Week 1:" prefixes so each item is a clean topic title); "recommended_books" must list textbooks/reference books mentioned in the syllabus (or empty array if none); "search_queries" must contain 4 to 6 targeted academic search queries derived directly from those exact syllabus topics.';
        $userPrompt = "Course: {$courseCode} {$courseTitle}\n\nCourse Outline / Syllabus Text:\n{$excerpt}";

        try {
            $response = Http::timeout(10)
                ->acceptJson()
                ->post($url, [
                    'system_instruction' => [
                        'parts' => [['text' => $systemPrompt]],
                    ],
                    'contents' => [
                        ['role' => 'user', 'parts' => [['text' => $userPrompt]]],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.2,
                        'maxOutputTokens' => 1400,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $raw = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));
            $raw = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', $raw) ?? $raw;
            $decoded = json_decode(trim($raw), true);

            if (! is_array($decoded)) {
                return null;
            }

            $topics = $this->sanitizeStringList($decoded['topics'] ?? [], 14, 140);
            $books = $this->sanitizeStringList($decoded['recommended_books'] ?? [], 8, 200);
            $queries = $this->sanitizeStringList($decoded['search_queries'] ?? [], 6, 140);

            if (empty($queries) && ! empty($topics)) {
                $queries = $this->buildSearchQueries($topics, $books, $courseTitle);
            }

            return [
                'topics' => $topics,
                'recommended_books' => $books,
                'search_queries' => $queries,
                'provider' => 'gemini',
            ];
        } catch (\Throwable $e) {
            Log::warning('Gemini syllabus parser failed; falling back to regex extractor', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Zero-Config Fallback (No API Key): extract clean syllabus topics and recommended books via regex.
     *
     * @return array{
     *     topics: array<int, string>,
     *     recommended_books: array<int, string>,
     *     search_queries: array<int, string>,
     *     provider: string
     * }
     */
    protected function extractWithRegexFallback(string $cleanedText, string $courseTitle = ''): array
    {
        $lines = preg_split('/\r\n|\r|\n/', $cleanedText) ?: [];
        $topics = [];
        $books = [];
        $inReadingSection = false;

        foreach ($lines as $rawLine) {
            $line = trim((string) preg_replace('/\s+/', ' ', $rawLine));
            if ($line === '' || mb_strlen($line) < 3) {
                continue;
            }

            $lower = strtolower($line);

            // Detect start of Recommended Reading / Textbooks / References section
            if (preg_match('/^(?:recommended\s+(?:reading|textbooks?|books?)|required\s+text(?:books?)?|textbooks?(?:\s+&\s+references)?|reference\s+(?:books?|materials?)|references|reading\s+list|bibliography)\s*:?$/i', $line)) {
                $inReadingSection = true;

                continue;
            }

            // Exit reading section if another major schedule heading starts
            if ($inReadingSection && preg_match('/^(?:course\s+(?:schedule|outline|topics?)|weekly\s+schedule|assessment|grading|evaluation)/i', $line)) {
                $inReadingSection = false;

                continue;
            }

            if ($inReadingSection) {
                $bookCandidate = $this->cleanBulletPrefix($line);
                if (mb_strlen($bookCandidate) >= 6 && mb_strlen($bookCandidate) <= 220) {
                    $books[] = $bookCandidate;
                }

                continue;
            }

            // Inline book reference prefix (e.g. "Textbook: Introduction to Algorithms by Cormen")
            if (preg_match('/^(?:textbook|recommended\s+book|reference\s+book|required\s+text)\s*:\s*(.+)$/i', $line, $bookMatch)) {
                $bookCandidate = trim($bookMatch[1]);
                if (mb_strlen($bookCandidate) >= 5) {
                    $books[] = mb_substr($bookCandidate, 0, 200);
                }

                continue;
            }

            // Match Week 1..14, Unit 1..12, Module 1..12, Topic 1..14, Lecture 1..14, Chapter 1..14
            if (preg_match('/^(?:week|wk|unit|module|topic|lecture|lesson|chapter|session)\s*\d*\s*[:.\-–—]\s*(.+)$/i', $line, $m)) {
                $topic = $this->cleanTopicHeading($m[1]);
                if ($topic !== '') {
                    $topics[] = $topic;
                }

                continue;
            }

            // Match numbered outline items (e.g. "1. Asymptotic Notation & Big-O", "2) Binary Search Trees")
            if (preg_match('/^\d{1,2}\s*[.)]\s+(.+)$/', $line, $m)) {
                $candidate = $this->cleanTopicHeading($m[1]);
                if ($candidate !== '' && ! $this->looksLikeMetaHeader($candidate)) {
                    $topics[] = $candidate;
                }

                continue;
            }

            // Match bulleted headings ("- Graph Traversal", "• Dynamic Programming", "* Hashing")
            if (preg_match('/^(?:[-•*▪◦‣])\s+(.+)$/u', $line, $m)) {
                $candidate = $this->cleanTopicHeading($m[1]);
                if ($candidate !== '' && ! $this->looksLikeMetaHeader($candidate)) {
                    $topics[] = $candidate;
                }
            }
        }

        // Secondary pass: if no structured prefixes were found, use clean short non-metadata lines as topics
        if (empty($topics)) {
            foreach ($lines as $rawLine) {
                $line = $this->cleanTopicHeading($rawLine);
                if ($line !== '' && mb_strlen($line) >= 5 && mb_strlen($line) <= 110 && ! $this->looksLikeMetaHeader($line)) {
                    $topics[] = $line;
                }
                if (count($topics) >= 12) {
                    break;
                }
            }
        }

        $topics = $this->sanitizeStringList($topics, 14, 140);
        $books = $this->sanitizeStringList($books, 8, 200);
        $queries = $this->buildSearchQueries($topics, $books, $courseTitle);

        return [
            'topics' => $topics,
            'recommended_books' => $books,
            'search_queries' => $queries,
            'provider' => 'zero-config',
        ];
    }

    /**
     * Build 4–6 targeted academic search queries from extracted topics and recommended books.
     *
     * @param  array<int, string>  $topics
     * @param  array<int, string>  $books
     * @return array<int, string>
     */
    protected function buildSearchQueries(array $topics, array $books, string $courseTitle = ''): array
    {
        $queries = [];
        $coreCourse = CourseResourceFetcherService::extractCoreTitle($courseTitle);

        foreach (array_slice($books, 0, 2) as $book) {
            $queries[] = $book;
        }

        foreach (array_slice($topics, 0, 4) as $topic) {
            $queries[] = $coreCourse !== '' && ! str_contains(strtolower($topic), strtolower($coreCourse))
                ? "{$topic} {$coreCourse}"
                : $topic;
        }

        return $this->sanitizeStringList($queries, 6, 140);
    }

    protected function cleanTopicHeading(string $raw): string
    {
        $cleaned = trim((string) preg_replace('/\s+/', ' ', $raw));
        $cleaned = (string) preg_replace('/^(?:week|wk|unit|module|topic|lecture|chapter)\s*\d+\s*[:.\-–—]\s*/i', '', $cleaned);
        $cleaned = trim($cleaned, " \t\n\r\0\x0B-–—•*:");

        if (mb_strlen($cleaned) < 3) {
            return '';
        }

        return mb_substr($cleaned, 0, 140);
    }

    protected function cleanBulletPrefix(string $line): string
    {
        return trim((string) preg_replace('/^(?:[-•*▪◦‣]|\d{1,2}\s*[.)])\s*/u', '', trim($line)));
    }

    protected function looksLikeMetaHeader(string $line): bool
    {
        $lower = strtolower($line);

        return (bool) preg_match(
            '/^(?:course\s+(?:code|title|description|objectives?|outline|lecturer|instructor|credits?)|university\s+of|department\s+of|faculty\s+of|school\s+of|academic\s+year|semester\s+\d|lecturer|instructor|office\s+hours|assessment|grading\s+scale|continuous\s+assessment|final\s+exam|mid-?semester\s+exam)/i',
            $lower
        );
    }

    /**
     * @param  mixed  $items
     * @return array<int, string>
     */
    protected function sanitizeStringList(mixed $items, int $limit, int $maxLength): array
    {
        if (! is_array($items)) {
            return [];
        }

        $unique = [];
        $seen = [];

        foreach ($items as $item) {
            if (! is_string($item) && ! is_numeric($item)) {
                continue;
            }
            $val = trim((string) preg_replace('/\s+/', ' ', (string) $item));
            if ($val === '' || mb_strlen($val) < 3) {
                continue;
            }
            $val = mb_substr($val, 0, $maxLength);
            $key = strtolower($val);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $val;
            if (count($unique) >= $limit) {
                break;
            }
        }

        return $unique;
    }

    protected function cleanText(string $raw): string
    {
        $text = str_replace("\0", '', $raw);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'ISO-8859-1');
        }
        $text = (string) preg_replace('/[^\PC\r\n\t]/u', '', $text);
        $text = (string) preg_replace("/\r\n|\r/", "\n", $text);
        $text = (string) preg_replace("/\n{3,}/", "\n\n", $text);

        return trim($text);
    }
}
