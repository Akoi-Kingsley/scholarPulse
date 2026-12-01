<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseResource;
use App\Models\StudyPlan;
use App\Models\User;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class CourseResourceFetcherService
{
    /**
     * Number of days cached course resources stay fresh before re-fetching externally.
     */
    public const CACHE_TTL_DAYS = 7;

    /**
     * Fast HTTP timeout (seconds) for external resource providers so fetches never stall.
     */
    public const HTTP_TIMEOUT_SECONDS = 3.5;

    /**
     * Tight caps for quality over quantity per course.
     */
    public const MAX_TEXTBOOKS = 3;

    public const MAX_VIDEOS = 4;

    /**
     * Trusted open-access academic repository hosts prioritized for direct PDF downloads.
     *
     * @var array<int, string>
     */
    protected const PREFERRED_PDF_HOSTS = [
        'open.umn.edu',
        'libretexts.org',
        'ocw.mit.edu',
        'openstax.org',
        'doabooks.org',
        'oapen.org',
        'arxiv.org',
        'core.ac.uk',
        '.edu',
        '.ac.',
    ];

    /**
     * Patterns that identify YouTube Shorts or non-lecture clips to discard.
     *
     * @var array<int, string>
     */
    protected const EXCLUDED_VIDEO_PATTERNS = [
        '#shorts',
        '#short',
        'youtube shorts',
        'tiktok',
        'prank',
        'meme',
        'reaction',
        'official music video',
        'music video',
        'trailer',
        'teaser',
        'unboxing',
        'vlog',
        'funny moments',
    ];

    /**
     * Normalize course codes consistently across terms and students (e.g., "  csc   319 " -> "CSC 319").
     */
    public static function normalizeCourseCode(string $code): string
    {
        $cleaned = strtoupper(trim((string) preg_replace('/\s+/', ' ', $code)));

        return (string) preg_replace('/^([A-Z]{2,6})(\d{2,4}[A-Z]?)$/', '$1 $2', $cleaned);
    }

    /**
     * Normalize a course title by stripping generic filler prefixes ("Introduction to", "Principles of", etc.)
     * and trailing Roman numerals ("I", "II", "III", "IV") to isolate the core subject.
     */
    public static function extractCoreTitle(string $courseTitle): string
    {
        $clean = trim((string) preg_replace('/\s+/', ' ', $courseTitle));
        if ($clean === '') {
            return '';
        }

        // Strip common generic leading phrases
        $stripped = (string) preg_replace(
            '/^(?:an?\s+)?(?:introduction\s+to|intro\s+to|principles\s+of|fundamentals\s+of|foundations\s+of|elements\s+of|basics\s+of|basic|general|elementary|survey\s+of|selected\s+topics\s+in|special\s+topics\s+in|topics\s+in)\s+/i',
            '',
            $clean
        );

        // Strip trailing Roman numerals or part numbers (e.g., "I", "II", "III", "IV", "Part 1")
        $stripped = (string) preg_replace('/\s+(?:part\s+)?(?:I|II|III|IV|V|VI|1|2|3)$/i', '', trim($stripped));
        $stripped = trim($stripped, " \t\n\r\0\x0B:-");

        return $stripped !== '' ? $stripped : $clean;
    }

    /**
     * Extract meaningful core keywords from a course title for strict relevance matching.
     *
     * @return array<int, string>
     */
    public static function extractCoreKeywords(string $courseTitle): array
    {
        $core = self::extractCoreTitle($courseTitle);
        if ($core === '') {
            return [];
        }

        $stopWords = [
            'and', 'the', 'for', 'with', 'into', 'from', 'to', 'of', 'in', 'on', 'at', 'by',
            'introduction', 'intro', 'principles', 'fundamentals', 'foundations', 'elements',
            'basics', 'basic', 'general', 'elementary', 'course', 'part', 'lab', 'laboratory',
            'topics', 'selected', 'special', 'survey', 'ii', 'iii', 'iv',
        ];

        $words = preg_split('/[^a-z0-9]+/i', strtolower($core)) ?: [];
        $keywords = array_values(array_unique(array_filter(
            $words,
            fn (string $w) => strlen($w) >= 3 && ! in_array($w, $stopWords, true)
        )));

        if (! empty($keywords)) {
            return $keywords;
        }

        return array_values(array_unique(array_filter(
            $words,
            fn (string $w) => strlen($w) >= 2 && ! in_array($w, $stopWords, true)
        )));
    }

    /**
     * Strict exact-course relevance check: returns true only when $candidateTitle directly contains
     * the normalized core title or all core keywords of the course (supporting "&"-joined dual topics).
     */
    public static function titleMatchesCourse(string $candidateTitle, string $courseTitle): bool
    {
        $coreTitle = self::extractCoreTitle($courseTitle);
        if ($coreTitle === '') {
            return false;
        }

        $candidateNormalized = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', ' ', $candidateTitle)));
        $coreNormalized = strtolower(trim((string) preg_replace('/[^a-z0-9]+/i', ' ', $coreTitle)));

        if ($candidateNormalized === '' || $coreNormalized === '') {
            return false;
        }

        // Fast exact normalized core-title substring match
        if (str_contains($candidateNormalized, $coreNormalized)) {
            return true;
        }

        // Support compound course titles joined by "&" or "and" (e.g., "Data Structures & Algorithms")
        $segments = preg_split('/\s*(?:&|\band\b|\/)\s*/i', $coreTitle) ?: [$coreTitle];
        $segments = array_values(array_filter(array_map('trim', $segments), fn (string $s) => $s !== ''));

        foreach ($segments as $segment) {
            $segmentKeywords = self::extractCoreKeywords($segment);
            if (empty($segmentKeywords)) {
                continue;
            }

            if (self::allKeywordsPresent($candidateNormalized, $segmentKeywords)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether every keyword (or its clean singular stem for plural terms >= 5 chars) appears in text.
     *
     * @param  array<int, string>  $keywords
     */
    protected static function allKeywordsPresent(string $normalizedHaystack, array $keywords): bool
    {
        foreach ($keywords as $kw) {
            $stem = (strlen($kw) >= 5 && str_ends_with($kw, 's') && ! str_ends_with($kw, 'ss') && ! str_ends_with($kw, 'us') && ! str_ends_with($kw, 'is'))
                ? substr($kw, 0, -1)
                : $kw;

            if (! str_contains($normalizedHaystack, $kw) && ! str_contains($normalizedHaystack, $stem)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check whether a URL points directly to a downloadable PDF document (not a borrow wall or HTML landing page).
     */
    public static function isDirectPdfUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || ! str_starts_with($trimmed, 'http')) {
            return false;
        }

        $lower = strtolower($trimmed);

        if (str_contains($lower, 'openlibrary.org') || str_contains($lower, 'archive.org/details/')) {
            return false;
        }

        $path = strtolower((string) (parse_url($trimmed, PHP_URL_PATH) ?: ''));
        $query = strtolower((string) (parse_url($trimmed, PHP_URL_QUERY) ?: ''));

        if (str_ends_with($path, '.pdf')) {
            return true;
        }

        if (str_contains($path, '/pdf/') || str_contains($path, '/bitstream/')) {
            return true;
        }

        if (str_contains($query, 'format=pdf') || str_contains($query, 'type=pdf') || str_contains($query, '.pdf')) {
            return true;
        }

        return false;
    }

    /**
     * Check whether a YouTube video entry is a clean educational lecture (not a Short or unrelated clip).
     */
    public static function isCleanLectureVideo(string $title, string $url): bool
    {
        $lowerTitle = strtolower($title);
        $lowerUrl = strtolower($url);

        if (str_contains($lowerUrl, '/shorts/')) {
            return false;
        }

        foreach (self::EXCLUDED_VIDEO_PATTERNS as $pattern) {
            if (str_contains($lowerTitle, $pattern)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Check whether fresh resources for this course code (and format) were cached within the last 7 days.
     */
    public function hasFreshCache(string $normalizedCode, string $format = 'both'): bool
    {
        $cutoff = now()->subDays(self::CACHE_TTL_DAYS);

        if ($format === 'video') {
            return CourseResource::where('normalized_course_code', $normalizedCode)
                ->where('resource_type', 'video')
                ->where('updated_at', '>=', $cutoff)
                ->exists();
        }

        if ($format === 'textbook') {
            return CourseResource::where('normalized_course_code', $normalizedCode)
                ->whereIn('resource_type', ['textbook', 'pdf', 'article'])
                ->where('updated_at', '>=', $cutoff)
                ->exists();
        }

        return CourseResource::where('normalized_course_code', $normalizedCode)
            ->where('updated_at', '>=', $cutoff)
            ->exists();
    }

    /**
     * Purge previously cached items for a course that are unrelated to $courseTitle,
     * borrow-only, Shorts/clips, or lack direct PDF/YouTube links.
     */
    public function purgeUnrelatedCachedResources(string $normalizedCode, string $courseTitle, string $format = 'both'): int
    {
        $query = CourseResource::where('normalized_course_code', $normalizedCode);

        if ($format === 'video') {
            $query->where('resource_type', 'video');
        } elseif ($format === 'textbook') {
            $query->whereIn('resource_type', ['textbook', 'pdf', 'article']);
        }

        $deleted = 0;
        foreach ($query->get() as $resource) {
            if (! $this->isCachedResourceValid($resource, $courseTitle)) {
                $resource->delete();
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Determine whether an existing cached CourseResource passes strict relevance and direct-link rules.
     */
    public function isCachedResourceValid(CourseResource $resource, ?string $courseTitle = null): bool
    {
        // Always preserve custom links explicitly pinned by students (e.g. Google Drive handouts or lecture URLs)
        if ($resource->source === 'Pinned Link') {
            return true;
        }

        $effectiveCourseTitle = trim((string) ($courseTitle ?: $resource->course_title));
        $url = (string) $resource->url;
        $lowerUrl = strtolower($url);
        $hasSyllabusMatch = is_string($resource->syllabus_match_label) && trim($resource->syllabus_match_label) !== '';

        if (str_contains($lowerUrl, 'openlibrary.org') || str_contains($lowerUrl, 'archive.org/details/')) {
            return false;
        }

        if (! $hasSyllabusMatch && $effectiveCourseTitle !== '' && ! self::titleMatchesCourse((string) $resource->title, $effectiveCourseTitle)) {
            return false;
        }

        if ($resource->resource_type === 'video') {
            if (! self::isCleanLectureVideo((string) $resource->title, $url)) {
                return false;
            }

            return ! empty($resource->youtube_video_id)
                || str_contains($lowerUrl, 'youtube.com/watch?v=')
                || str_contains($lowerUrl, 'youtube.com/results?search_query=');
        }

        return self::isDirectPdfUrl($url);
    }

    /**
     * Fetch & cache strictly relevant direct-download PDF textbooks (max 3) and/or YouTube university
     * lecture videos (max 4) matching $courseTitle in parallel via Http::pool().
     *
     * @param  string  $format  'textbook', 'video', or 'both'
     * @return Collection<int, CourseResource>
     */
    public function fetchForCourse(
        string $courseCode,
        string $courseTitle,
        bool $forceRefresh = false,
        string $format = 'both'
    ): Collection {
        $normalizedCode = self::normalizeCourseCode($courseCode);
        $cleanTitle = trim($courseTitle);
        $coreTitle = self::extractCoreTitle($cleanTitle);
        $format = in_array($format, ['video', 'textbook', 'both'], true) ? $format : 'both';

        if ($forceRefresh) {
            $this->purgeUnrelatedCachedResources($normalizedCode, $cleanTitle, $format);
        } elseif ($this->hasFreshCache($normalizedCode, $format)) {
            return $this->queryCached($normalizedCode, $format);
        }

        $discovered = [];
        $needTextbooks = $format === 'textbook' || $format === 'both';
        $needVideos = $format === 'video' || $format === 'both';
        $youtubeApiKey = (string) config('services.youtube.api_key', '');

        $responses = [];
        if ($coreTitle !== '') {
            try {
                $responses = Http::pool(function (Pool $pool) use ($coreTitle, $needTextbooks, $needVideos, $youtubeApiKey) {
                    $requests = [];

                    if ($needTextbooks) {
                        $requests = array_merge($requests, $this->registerTextbookPoolRequests($pool, $coreTitle));
                    }

                    if ($needVideos) {
                        $ytSearchTerm = "\"{$coreTitle}\" university lecture";
                        if ($youtubeApiKey !== '') {
                            $requests['youtube_api'] = $pool->as('youtube_api')
                                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                                ->acceptJson()
                                ->get('https://www.googleapis.com/youtube/v3/search', [
                                    'part' => 'snippet',
                                    'type' => 'video',
                                    'videoDuration' => 'medium',
                                    'maxResults' => 8,
                                    'q' => $ytSearchTerm,
                                    'key' => $youtubeApiKey,
                                ]);
                        } else {
                            $query = urlencode($ytSearchTerm);
                            $requests['youtube_html'] = $pool->as('youtube_html')
                                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                                ->withHeaders([
                                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                                    'Accept-Language' => 'en-US,en;q=0.9',
                                ])
                                ->get("https://www.youtube.com/results?search_query={$query}");
                        }
                    }

                    return $requests;
                });
            } catch (\Throwable) {
                $responses = [];
            }
        }

        if ($needTextbooks) {
            $textbooksAndPdfs = $this->collectTextbooksFromResponses($responses, $cleanTitle);
            $textbooksAndPdfs = $this->hydrateMissingBookCovers($textbooksAndPdfs);
            $discovered = array_merge($discovered, $textbooksAndPdfs);
        }

        if ($needVideos && $cleanTitle !== '') {
            $videos = $youtubeApiKey !== ''
                ? $this->parseYouTubeApiResponse($responses['youtube_api'] ?? null, $cleanTitle)
                : $this->parseYouTubeZeroConfigResponse($responses['youtube_html'] ?? null, $cleanTitle);

            if (empty($videos)) {
                $videos = $this->buildFallbackVideos($cleanTitle);
            }

            $discovered = array_merge($discovered, array_slice($videos, 0, self::MAX_VIDEOS));
        }

        // Remove any stale/unrelated rows for this course before persisting the fresh strict set
        $this->purgeUnrelatedCachedResources($normalizedCode, $cleanTitle, $format);

        $seenUrls = [];
        foreach ($discovered as $item) {
            $url = (string) ($item['url'] ?? '');
            if ($url === '' || isset($seenUrls[$url])) {
                continue;
            }
            $seenUrls[$url] = true;

            CourseResource::updateOrCreate(
                [
                    'normalized_course_code' => $normalizedCode,
                    'url' => $url,
                ],
                [
                    'course_title' => $cleanTitle,
                    'title' => mb_substr($item['title'], 0, 240),
                    'description' => $item['description'] ?? null,
                    'resource_type' => $item['resource_type'],
                    'youtube_video_id' => $item['youtube_video_id'] ?? null,
                    'thumbnail_url' => $item['thumbnail_url'] ?? null,
                    'cover_url' => isset($item['cover_url']) && is_string($item['cover_url']) && $item['cover_url'] !== ''
                        ? mb_substr($item['cover_url'], 0, 512)
                        : null,
                    'source' => mb_substr((string) ($item['source'] ?? 'Open Textbook'), 0, 120),
                    'is_open_access' => $item['is_open_access'] ?? true,
                ]
            );
        }

        return $this->queryCached($normalizedCode, $format);
    }

    /**
     * Fetch strictly relevant direct-download PDF textbooks (max 3) in parallel via Http::pool() (timeout 3.5s).
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchTextbooksAndPdfs(string $courseTitle): array
    {
        $cleanTitle = trim($courseTitle);
        $coreTitle = self::extractCoreTitle($cleanTitle);
        if ($coreTitle === '') {
            return [];
        }

        try {
            $responses = Http::pool(fn (Pool $pool) => $this->registerTextbookPoolRequests($pool, $coreTitle));
        } catch (\Throwable) {
            $responses = [];
        }

        $items = $this->collectTextbooksFromResponses($responses, $cleanTitle);

        return $this->hydrateMissingBookCovers($items);
    }

    /**
     * Convenience wrapper to fetch only Textbooks & PDFs strictly matching $courseTitle.
     *
     * @return Collection<int, CourseResource>
     */
    public function fetchTextbooksForCourse(string $courseCode, string $courseTitle, bool $forceRefresh = false): Collection
    {
        return $this->fetchForCourse($courseCode, $courseTitle, $forceRefresh, 'textbook');
    }

    /**
     * Convenience wrapper to fetch only YouTube Video Lectures strictly matching $courseTitle.
     *
     * @return Collection<int, CourseResource>
     */
    public function fetchVideosForCourse(string $courseCode, string $courseTitle, bool $forceRefresh = false): Collection
    {
        return $this->fetchForCourse($courseCode, $courseTitle, $forceRefresh, 'video');
    }

    /**
     * Register targeted direct-PDF textbook queries onto a parallel Http::pool().
     *
     * @return array<string, mixed>
     */
    protected function registerTextbookPoolRequests(Pool $pool, string $coreTitle): array
    {
        $quotedTextbookQuery = urlencode("\"{$coreTitle}\" textbook");
        $quotedCoreQuery = urlencode("\"{$coreTitle}\"");

        $otlUrl = "https://open.umn.edu/opentextbooks/textbooks.json?term={$quotedTextbookQuery}";
        $openAlexUrl = "https://api.openalex.org/works?search={$quotedTextbookQuery}&filter=is_oa:true,has_fulltext:true,publication_year:>2005,type:book|book-chapter|monograph&per-page=8";
        $doabUrl = "https://directory.doabooks.org/rest/search?query={$quotedCoreQuery}&limit=5";

        return [
            'open_textbook_library' => $pool->as('open_textbook_library')
                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                ->acceptJson()
                ->withHeaders([
                    'User-Agent' => 'ScholarPulse/1.0 (https://scholarpulse.edu.gh)',
                ])
                ->get($otlUrl),

            'openalex' => $pool->as('openalex')
                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                ->acceptJson()
                ->withHeaders([
                    'User-Agent' => 'ScholarPulse/1.0 (mailto:support@scholarpulse.edu.gh)',
                ])
                ->get($openAlexUrl),

            'doab' => $pool->as('doab')
                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                ->acceptJson()
                ->withHeaders([
                    'User-Agent' => 'ScholarPulse/1.0 (https://scholarpulse.edu.gh)',
                ])
                ->get($doabUrl),
        ];
    }

    /**
     * Combine strictly matching direct-PDF textbooks from Open Textbook Library, OpenAlex (>2005 books), and DOAB.
     * Enforces a tight cap of MAX_TEXTBOOKS (3) for quality over quantity.
     *
     * @param  array<string, mixed>  $responses
     * @return array<int, array<string, mixed>>
     */
    protected function collectTextbooksFromResponses(array $responses, string $courseTitle): array
    {
        $combined = array_merge(
            $this->parseOpenTextbookLibraryResponse($responses['open_textbook_library'] ?? null, $courseTitle),
            $this->parseOpenAlexResponse($responses['openalex'] ?? null, $courseTitle),
            $this->parseDoabResponse($responses['doab'] ?? null, $courseTitle)
        );

        // Deduplicate by URL and cap tightly to MAX_TEXTBOOKS (3)
        $unique = [];
        $seen = [];
        foreach ($combined as $item) {
            $url = (string) ($item['url'] ?? '');
            if ($url === '' || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $unique[] = $item;
            if (count($unique) >= self::MAX_TEXTBOOKS) {
                break;
            }
        }

        if (empty($unique) && $courseTitle !== '') {
            return $this->buildFallbackTextbooks($courseTitle);
        }

        return $unique;
    }

    /**
     * Resolve missing cover_url entries via Google Books API in parallel (timeout 3.5s) for up to 3 textbooks.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function hydrateMissingBookCovers(array $items): array
    {
        $indicesNeedingCover = [];
        foreach ($items as $idx => $item) {
            if (empty($item['cover_url']) && ! empty($item['title'])) {
                $indicesNeedingCover[] = $idx;
                if (count($indicesNeedingCover) >= self::MAX_TEXTBOOKS) {
                    break;
                }
            }
        }

        if (empty($indicesNeedingCover)) {
            return $items;
        }

        try {
            $coverResponses = Http::pool(function (Pool $pool) use ($items, $indicesNeedingCover) {
                $requests = [];
                foreach ($indicesNeedingCover as $idx) {
                    $title = trim((string) $items[$idx]['title']);
                    $cleanQuery = trim((string) preg_replace('/\s+—.+$/u', '', $title));
                    $requests["cover_{$idx}"] = $pool->as("cover_{$idx}")
                        ->timeout(self::HTTP_TIMEOUT_SECONDS)
                        ->acceptJson()
                        ->get('https://www.googleapis.com/books/v1/volumes?q=intitle:'.urlencode($cleanQuery).'&maxResults=1');
                }

                return $requests;
            });

            foreach ($indicesNeedingCover as $idx) {
                $resp = $coverResponses["cover_{$idx}"] ?? null;
                $coverUrl = $this->parseGoogleBooksCoverResponse($resp);
                if ($coverUrl !== null) {
                    $items[$idx]['cover_url'] = $coverUrl;
                }
            }
        } catch (\Throwable) {
            // Gracefully fall back to generated typographic book covers in the UI
        }

        return $items;
    }

    protected function parseGoogleBooksCoverResponse(mixed $response): ?string
    {
        if (! $response instanceof Response) {
            return null;
        }

        try {
            if (! $response->successful()) {
                return null;
            }

            $thumb = data_get($response->json(), 'items.0.volumeInfo.imageLinks.thumbnail')
                ?? data_get($response->json(), 'items.0.volumeInfo.imageLinks.smallThumbnail');

            if (! is_string($thumb) || trim($thumb) === '') {
                return null;
            }

            $normalized = preg_replace('/^http:\/\//i', 'https://', trim($thumb));

            return is_string($normalized) && str_starts_with($normalized, 'https://') ? $normalized : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return Collection<int, CourseResource>
     */
    protected function queryCached(string $normalizedCode, string $format): Collection
    {
        if ($format === 'video') {
            return CourseResource::where('normalized_course_code', $normalizedCode)
                ->where('resource_type', 'video')
                ->orderByDesc('upvotes')
                ->latest()
                ->limit(self::MAX_VIDEOS)
                ->get();
        }

        if ($format === 'textbook') {
            return CourseResource::where('normalized_course_code', $normalizedCode)
                ->whereIn('resource_type', ['textbook', 'pdf', 'article'])
                ->orderByDesc('upvotes')
                ->latest()
                ->limit(self::MAX_TEXTBOOKS)
                ->get();
        }

        $textbooks = CourseResource::where('normalized_course_code', $normalizedCode)
            ->whereIn('resource_type', ['textbook', 'pdf', 'article'])
            ->orderByDesc('upvotes')
            ->latest()
            ->limit(self::MAX_TEXTBOOKS)
            ->get();

        $videos = CourseResource::where('normalized_course_code', $normalizedCode)
            ->where('resource_type', 'video')
            ->orderByDesc('upvotes')
            ->latest()
            ->limit(self::MAX_VIDEOS)
            ->get();

        return $textbooks->concat($videos)->values();
    }

    /**
     * Source 1: Open Textbook Library (UMN) — strictly title-matched modern open textbooks with direct .pdf links.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function parseOpenTextbookLibraryResponse(mixed $response, string $courseTitle): array
    {
        if (! $response instanceof Response) {
            return [];
        }

        try {
            if (! $response->successful()) {
                return [];
            }

            $payload = $response->json();
            if (! is_array($payload)) {
                return [];
            }

            $books = $payload['data'] ?? $payload['textbooks'] ?? $payload;
            if (! is_array($books)) {
                return [];
            }

            $results = [];
            foreach ($books as $book) {
                if (! is_array($book)) {
                    continue;
                }

                $title = trim((string) ($book['title'] ?? $book['name'] ?? ''));
                if ($title === '' || ! self::titleMatchesCourse($title, $courseTitle)) {
                    continue;
                }

                $year = $this->extractYear($book['copyright_year'] ?? $book['year'] ?? $book['publication_year'] ?? null);
                if ($year !== null && $year <= 2005) {
                    continue;
                }

                $pdfUrl = $this->extractOpenTextbookLibraryPdfUrl($book);
                if ($pdfUrl === null || ! self::isDirectPdfUrl($pdfUrl)) {
                    continue;
                }

                $authors = $this->extractOpenTextbookAuthors($book);
                $isbn = $this->normalizeIsbn($book['ISBN13'] ?? $book['isbn13'] ?? $book['ISBN10'] ?? $book['isbn'] ?? null);
                $coverUrl = $this->resolveDirectCoverUrl(
                    $book['cover_url'] ?? $book['image_url'] ?? $book['cover'] ?? null,
                    $isbn
                );

                $metaParts = array_filter([
                    $year ? (string) $year : null,
                    'Open Textbook',
                    $authors !== '' ? $authors : null,
                ]);

                $results[] = [
                    'title' => $title,
                    'description' => implode(' • ', $metaParts),
                    'resource_type' => 'textbook',
                    'url' => $pdfUrl,
                    'youtube_video_id' => null,
                    'thumbnail_url' => null,
                    'cover_url' => $coverUrl,
                    'source' => $year ? "{$year} • Open Textbook" : ($authors !== '' ? "{$authors} • Open Textbook" : 'Open Textbook Library'),
                    'is_open_access' => true,
                    '_score' => ($year ?? 2015),
                ];
            }

            usort($results, fn (array $a, array $b) => $b['_score'] <=> $a['_score']);

            return array_map(function (array $item) {
                unset($item['_score']);

                return $item;
            }, array_slice($results, 0, self::MAX_TEXTBOOKS));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  array<string, mixed>  $book
     */
    protected function extractOpenTextbookLibraryPdfUrl(array $book): ?string
    {
        foreach (['pdf_url', 'download_url'] as $field) {
            $candidate = trim((string) ($book[$field] ?? ''));
            if ($candidate !== '' && self::isDirectPdfUrl($candidate)) {
                return $candidate;
            }
        }

        $formats = $book['formats'] ?? [];
        if (is_array($formats)) {
            foreach ($formats as $fmt) {
                if (! is_array($fmt)) {
                    continue;
                }
                $type = strtolower((string) ($fmt['format'] ?? $fmt['type'] ?? ''));
                $url = trim((string) ($fmt['url'] ?? ''));
                if ($url === '' || ! str_starts_with($url, 'http')) {
                    continue;
                }
                if (str_contains($type, 'pdf') && self::isDirectPdfUrl($url)) {
                    return $url;
                }
            }
        }

        $fallback = trim((string) ($book['url'] ?? ''));

        return self::isDirectPdfUrl($fallback) ? $fallback : null;
    }

    /**
     * @param  array<string, mixed>  $book
     */
    protected function extractOpenTextbookAuthors(array $book): string
    {
        $contributors = $book['contributors'] ?? $book['authors'] ?? [];
        if (is_string($contributors)) {
            return trim($contributors);
        }

        if (! is_array($contributors)) {
            return '';
        }

        $names = [];
        foreach ($contributors as $person) {
            if (is_string($person) && trim($person) !== '') {
                $names[] = trim($person);
            } elseif (is_array($person)) {
                $full = trim((string) ($person['name'] ?? trim(((string) ($person['first_name'] ?? '')).' '.((string) ($person['last_name'] ?? '')))));
                if ($full !== '') {
                    $names[] = $full;
                }
            }
        }

        return implode(', ', array_slice($names, 0, 2));
    }

    /**
     * Source 2: OpenAlex Modern Books, Book Chapters & Monographs (publication_year > 2005).
     * Strictly requires BOTH exact course title relevance AND a direct .pdf download URL.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function parseOpenAlexResponse(mixed $response, string $courseTitle): array
    {
        if (! $response instanceof Response) {
            return [];
        }

        try {
            if (! $response->successful()) {
                return [];
            }

            $works = $response->json('results', []);
            if (! is_array($works)) {
                return [];
            }

            $results = [];
            foreach ($works as $work) {
                $title = trim((string) ($work['display_name'] ?? $work['title'] ?? ''));
                if ($title === '' || ! self::titleMatchesCourse($title, $courseTitle)) {
                    continue;
                }

                $year = $this->extractYear($work['publication_year'] ?? null);
                if ($year !== null && $year <= 2005) {
                    continue;
                }

                $bestPdfUrl = data_get($work, 'best_oa_location.pdf_url');
                $primaryPdfUrl = data_get($work, 'primary_location.pdf_url');

                $pdfUrl = $this->pickBestDirectPdfUrl($bestPdfUrl, $primaryPdfUrl);
                if ($pdfUrl === null) {
                    continue;
                }

                $authors = collect($work['authorships'] ?? [])
                    ->take(2)
                    ->map(fn ($a) => data_get($a, 'author.display_name'))
                    ->filter()
                    ->implode(', ');

                $venue = data_get($work, 'primary_location.source.display_name');
                $workType = strtolower((string) ($work['type'] ?? 'book'));
                $resourceType = str_contains($workType, 'book') || str_contains($workType, 'monograph') ? 'textbook' : 'pdf';

                $isbn = $this->normalizeIsbn(
                    data_get($work, 'ids.isbn')
                    ?? data_get($work, 'isbn.0')
                    ?? data_get($work, 'isbn')
                );
                $coverUrl = $this->resolveDirectCoverUrl(null, $isbn);

                $metaParts = array_filter([
                    $authors !== '' ? $authors : null,
                    $year ? (string) $year : null,
                    $venue ?: 'OpenAlex Textbook',
                ]);

                $sourceLabel = $year
                    ? ($authors !== '' ? "{$year} • {$authors}" : "{$year} • Open Textbook")
                    : ($authors !== '' ? "{$authors} • OpenAlex" : 'OpenAlex Textbook');

                $results[] = [
                    'title' => $title,
                    'description' => implode(' • ', $metaParts),
                    'resource_type' => $resourceType,
                    'url' => $pdfUrl,
                    'youtube_video_id' => null,
                    'thumbnail_url' => null,
                    'cover_url' => $coverUrl,
                    'source' => $sourceLabel,
                    'is_open_access' => true,
                    '_priority' => $this->scorePdfUrl($pdfUrl) + ($year !== null ? (int) (($year - 2005) / 2) : 0),
                ];
            }

            usort($results, fn (array $a, array $b) => $b['_priority'] <=> $a['_priority']);

            return array_map(function (array $item) {
                unset($item['_priority']);

                return $item;
            }, array_slice($results, 0, self::MAX_TEXTBOOKS));
        } catch (\Throwable) {
            return [];
        }
    }

    protected function pickBestDirectPdfUrl(mixed $bestPdfUrl, mixed $primaryPdfUrl): ?string
    {
        $candidates = array_values(array_filter(
            [$bestPdfUrl, $primaryPdfUrl],
            fn ($url) => is_string($url) && self::isDirectPdfUrl($url)
        ));

        if (empty($candidates)) {
            return null;
        }

        usort($candidates, fn (string $a, string $b) => $this->scorePdfUrl($b) <=> $this->scorePdfUrl($a));

        return trim($candidates[0]);
    }

    protected function scorePdfUrl(string $url): int
    {
        $lower = strtolower($url);
        $score = 0;

        if (str_ends_with(parse_url($lower, PHP_URL_PATH) ?: '', '.pdf')) {
            $score += 10;
        }

        foreach (self::PREFERRED_PDF_HOSTS as $host) {
            if (str_contains($lower, $host)) {
                $score += 5;
                break;
            }
        }

        return $score;
    }

    /**
     * Source 3: DOAB (Directory of Open Access Books) — strictly title-matched modern open textbooks with direct PDF bitstreams.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function parseDoabResponse(mixed $response, string $courseTitle): array
    {
        if (! $response instanceof Response) {
            return [];
        }

        try {
            if (! $response->successful()) {
                return [];
            }

            $items = $response->json();
            if (! is_array($items)) {
                return [];
            }

            if (isset($items['results']) && is_array($items['results'])) {
                $items = $items['results'];
            }

            $results = [];
            foreach ($items as $book) {
                if (! is_array($book)) {
                    continue;
                }

                $meta = $this->extractDoabMetadata($book['metadata'] ?? []);
                $title = trim((string) ($book['name'] ?? $book['title'] ?? ($meta['dc.title'][0] ?? '')));
                if ($title === '' || ! self::titleMatchesCourse($title, $courseTitle)) {
                    continue;
                }

                $year = $this->extractYear($meta['dc.date.issued'][0] ?? ($book['year'] ?? null));
                if ($year !== null && $year <= 2005) {
                    continue;
                }

                $pdfUrl = $this->extractDoabDownloadUrl($book, $meta);
                if ($pdfUrl === null || ! self::isDirectPdfUrl($pdfUrl)) {
                    continue;
                }

                $authorsList = $meta['dc.contributor.author']
                    ?? $meta['dc.contributor.editor']
                    ?? (is_array($book['authors'] ?? null) ? $book['authors'] : array_filter([(string) ($book['author'] ?? '')]));
                $authors = implode(', ', array_slice(array_filter(array_map('strval', $authorsList)), 0, 2));

                $isbn = $this->normalizeIsbn(
                    $meta['oapen.relation.isbn'][0]
                    ?? $meta['dc.identifier.isbn'][0]
                    ?? ($book['isbn'] ?? null)
                );
                $coverUrl = $this->resolveDirectCoverUrl($book['cover_url'] ?? null, $isbn);

                $descParts = array_filter([
                    $authors !== '' ? $authors : null,
                    $year ? (string) $year : null,
                    'DOAB Open Textbook',
                ]);

                $sourceLabel = $year
                    ? ($authors !== '' ? "{$year} • {$authors}" : "{$year} • DOAB Open Textbook")
                    : ($authors !== '' ? "{$authors} • DOAB" : 'DOAB Open Textbook');

                $results[] = [
                    'title' => $title,
                    'description' => implode(' • ', $descParts),
                    'resource_type' => 'textbook',
                    'url' => $pdfUrl,
                    'youtube_video_id' => null,
                    'thumbnail_url' => null,
                    'cover_url' => $coverUrl,
                    'source' => $sourceLabel,
                    'is_open_access' => true,
                ];
            }

            return array_slice($results, 0, self::MAX_TEXTBOOKS);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  mixed  $metadata
     * @return array<string, array<int, string>>
     */
    protected function extractDoabMetadata(mixed $metadata): array
    {
        if (! is_array($metadata)) {
            return [];
        }

        $grouped = [];
        foreach ($metadata as $entry) {
            if (! is_array($entry)) {
                continue;
            }
            $key = (string) ($entry['key'] ?? '');
            $val = trim((string) ($entry['value'] ?? ''));
            if ($key !== '' && $val !== '') {
                $grouped[$key][] = $val;
            }
        }

        return $grouped;
    }

    /**
     * @param  array<string, mixed>  $book
     * @param  array<string, array<int, string>>  $meta
     */
    protected function extractDoabDownloadUrl(array $book, array $meta): ?string
    {
        foreach (['pdf_url', 'download_url'] as $field) {
            $candidate = trim((string) ($book[$field] ?? ''));
            if ($candidate !== '' && self::isDirectPdfUrl($candidate)) {
                return $candidate;
            }
        }

        $bitstreams = $book['bitstreams'] ?? [];
        if (is_array($bitstreams)) {
            foreach ($bitstreams as $stream) {
                if (! is_array($stream)) {
                    continue;
                }
                $mime = strtolower((string) ($stream['mimeType'] ?? ''));
                $name = strtolower((string) ($stream['name'] ?? ''));
                $link = trim((string) ($stream['retrieveLink'] ?? $stream['link'] ?? ''));

                if ($link !== '' && (str_contains($mime, 'pdf') || str_ends_with($name, '.pdf'))) {
                    return str_starts_with($link, 'http')
                        ? $link
                        : 'https://directory.doabooks.org'.(str_starts_with($link, '/') ? $link : '/'.$link);
                }
            }
        }

        foreach (['oapen.identifier.download', 'dc.identifier.uri'] as $key) {
            foreach ($meta[$key] ?? [] as $val) {
                if (self::isDirectPdfUrl($val)) {
                    return $val;
                }
            }
        }

        return null;
    }

    protected function resolveDirectCoverUrl(mixed $explicitUrl, ?string $isbn): ?string
    {
        if (is_string($explicitUrl) && str_starts_with(trim($explicitUrl), 'http')) {
            return (string) preg_replace('/^http:\/\//i', 'https://', trim($explicitUrl));
        }

        if ($isbn !== null) {
            return "https://covers.openlibrary.org/b/isbn/{$isbn}-M.jpg?default=false";
        }

        return null;
    }

    protected function normalizeIsbn(mixed $raw): ?string
    {
        if (is_array($raw)) {
            $raw = $raw[0] ?? null;
        }

        if (! is_string($raw) && ! is_numeric($raw)) {
            return null;
        }

        $digits = preg_replace('/[^0-9X]/i', '', (string) $raw);
        if (! is_string($digits) || ! in_array(strlen($digits), [10, 13], true)) {
            return null;
        }

        return strtoupper($digits);
    }

    protected function extractYear(mixed $raw): ?int
    {
        if ($raw === null) {
            return null;
        }

        if (preg_match('/\b(19|20)\d{2}\b/', (string) $raw, $m)) {
            return (int) $m[0];
        }

        return null;
    }

    /**
     * Category B: Fetch direct YouTube university lecture videos strictly matching $courseTitle (max 4).
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchYouTubeLectures(string $courseTitle): array
    {
        $cleanTitle = trim($courseTitle);
        if ($cleanTitle === '') {
            return [];
        }

        $apiKey = (string) config('services.youtube.api_key', '');
        $videos = $apiKey !== ''
            ? $this->fetchYouTubeViaApi($cleanTitle, $apiKey)
            : $this->fetchYouTubeZeroConfig($cleanTitle);

        if (! empty($videos)) {
            return array_slice($videos, 0, self::MAX_VIDEOS);
        }

        return $this->buildFallbackVideos($cleanTitle);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function buildFallbackVideos(string $courseTitle): array
    {
        $coreTitle = self::extractCoreTitle($courseTitle);
        $youtubeQuery = urlencode("\"{$coreTitle}\" university lecture");

        return [[
            'title' => "{$coreTitle} — University Lecture Playlist",
            'description' => "Full university lecture walkthroughs for {$coreTitle}.",
            'resource_type' => 'video',
            'url' => "https://www.youtube.com/results?search_query={$youtubeQuery}",
            'youtube_video_id' => null,
            'thumbnail_url' => null,
            'cover_url' => null,
            'source' => 'YouTube Lectures',
            'is_open_access' => true,
        ]];
    }

    /**
     * Primary YouTube fetch using YouTube Data API v3 strictly matching $courseTitle.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchYouTubeViaApi(string $courseTitle, string $apiKey): array
    {
        try {
            $coreTitle = self::extractCoreTitle($courseTitle);
            $response = Http::timeout(self::HTTP_TIMEOUT_SECONDS)
                ->acceptJson()
                ->get('https://www.googleapis.com/youtube/v3/search', [
                    'part' => 'snippet',
                    'type' => 'video',
                    'videoDuration' => 'medium',
                    'maxResults' => 8,
                    'q' => "\"{$coreTitle}\" university lecture",
                    'key' => $apiKey,
                ]);

            return $this->parseYouTubeApiResponse($response, $courseTitle);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function parseYouTubeApiResponse(mixed $response, string $courseTitle = ''): array
    {
        if (! $response instanceof Response) {
            return [];
        }

        try {
            if (! $response->successful()) {
                return [];
            }

            $items = $response->json('items', []);
            if (! is_array($items)) {
                return [];
            }

            $results = [];
            foreach ($items as $item) {
                $videoId = (string) data_get($item, 'id.videoId', '');
                if (! preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)) {
                    continue;
                }

                $title = html_entity_decode(trim((string) data_get($item, 'snippet.title', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $channel = html_entity_decode(trim((string) data_get($item, 'snippet.channelTitle', 'YouTube')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $desc = html_entity_decode(trim((string) data_get($item, 'snippet.description', '')), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $url = "https://www.youtube.com/watch?v={$videoId}";

                if ($title === '' || ! self::isCleanLectureVideo($title, $url)) {
                    continue;
                }

                if ($courseTitle !== '' && ! self::titleMatchesCourse($title, $courseTitle)) {
                    continue;
                }

                $results[] = [
                    'title' => $title,
                    'description' => $desc !== '' ? $desc : "University lecture by {$channel}.",
                    'resource_type' => 'video',
                    'url' => $url,
                    'youtube_video_id' => $videoId,
                    'thumbnail_url' => "https://img.youtube.com/vi/{$videoId}/hqdefault.jpg",
                    'cover_url' => null,
                    'source' => $channel,
                    'is_open_access' => true,
                ];

                if (count($results) >= self::MAX_VIDEOS) {
                    break;
                }
            }

            return $results;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Zero-config fallback parsing ytInitialData from YouTube search HTML strictly matching $courseTitle.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function fetchYouTubeZeroConfig(string $courseTitle): array
    {
        try {
            $coreTitle = self::extractCoreTitle($courseTitle);
            $query = urlencode("\"{$coreTitle}\" university lecture");
            $response = Http::withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                'Accept-Language' => 'en-US,en;q=0.9',
            ])->timeout(self::HTTP_TIMEOUT_SECONDS)->get("https://www.youtube.com/results?search_query={$query}");

            return $this->parseYouTubeZeroConfigResponse($response, $courseTitle);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    protected function parseYouTubeZeroConfigResponse(mixed $response, string $courseTitle = ''): array
    {
        if (! $response instanceof Response) {
            return [];
        }

        try {
            if (! $response->successful()) {
                return [];
            }

            return $this->extractVideosFromYtHtml($response->body(), $courseTitle);
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Extract up to MAX_VIDEOS (4) valid 11-character YouTube videoId entries strictly matching $courseTitle
     * and filtering out Shorts and unrelated clips.
     *
     * @return array<int, array<string, mixed>>
     */
    public function extractVideosFromYtHtml(string $html, string $courseTitle = ''): array
    {
        $results = [];
        $seen = [];

        if (preg_match('/(?:var\s+ytInitialData|window\["ytInitialData"\])\s*=\s*(\{.+?\});\s*(?:<\/script>|var\s)/s', $html, $match)) {
            $decoded = json_decode($match[1], true);
            if (is_array($decoded)) {
                $this->collectVideoRenderers($decoded, $results, $seen, $courseTitle);
            }
        }

        if (empty($results) && preg_match_all('/"videoRenderer":\{"videoId":"([a-zA-Z0-9_-]{11})".*?"title":\{"runs":\[\{"text":"((?:[^"\\\\]|\\\\.)+)"/s', $html, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $videoId = $m[1];
                if (isset($seen[$videoId])) {
                    continue;
                }
                $title = trim((string) (json_decode('"'.$m[2].'"') ?: $m[2]));
                $url = "https://www.youtube.com/watch?v={$videoId}";

                if ($title === '' || ! self::isCleanLectureVideo($title, $url)) {
                    continue;
                }

                if ($courseTitle !== '' && ! self::titleMatchesCourse($title, $courseTitle)) {
                    continue;
                }

                $seen[$videoId] = true;
                $results[] = [
                    'title' => $title,
                    'description' => 'Direct university lecture video fetched from YouTube.',
                    'resource_type' => 'video',
                    'url' => $url,
                    'youtube_video_id' => $videoId,
                    'thumbnail_url' => "https://img.youtube.com/vi/{$videoId}/hqdefault.jpg",
                    'cover_url' => null,
                    'source' => 'YouTube Lectures',
                    'is_open_access' => true,
                ];

                if (count($results) >= self::MAX_VIDEOS) {
                    break;
                }
            }
        }

        return array_slice($results, 0, self::MAX_VIDEOS);
    }

    /**
     * @param  array<mixed>  $node
     * @param  array<int, array<string, mixed>>  $results
     * @param  array<string, bool>  $seen
     */
    protected function collectVideoRenderers(array $node, array &$results, array &$seen, string $courseTitle = ''): void
    {
        if (count($results) >= self::MAX_VIDEOS) {
            return;
        }

        if (isset($node['videoRenderer']) && is_array($node['videoRenderer'])) {
            $vr = $node['videoRenderer'];
            $videoId = (string) ($vr['videoId'] ?? '');
            $title = trim((string) data_get($vr, 'title.runs.0.text', data_get($vr, 'title.simpleText', '')));
            $channel = trim((string) data_get($vr, 'ownerText.runs.0.text', data_get($vr, 'longBylineText.runs.0.text', 'YouTube Lectures')));
            $navUrl = (string) data_get($vr, 'navigationEndpoint.commandMetadata.webCommandMetadata.url', '');
            $lengthText = trim((string) data_get($vr, 'lengthText.simpleText', ''));

            // Reject YouTube Shorts (navigation URL or ultra-short clips under 2 minutes when duration is present)
            $isShortClip = str_contains(strtolower($navUrl), '/shorts/')
                || ($lengthText !== '' && preg_match('/^0:[0-5]\d$/', $lengthText));

            $url = "https://www.youtube.com/watch?v={$videoId}";

            if (
                ! $isShortClip
                && preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)
                && $title !== ''
                && ! isset($seen[$videoId])
                && self::isCleanLectureVideo($title, $url)
                && ($courseTitle === '' || self::titleMatchesCourse($title, $courseTitle))
            ) {
                $seen[$videoId] = true;
                $results[] = [
                    'title' => $title,
                    'description' => "Lecture video by {$channel}.",
                    'resource_type' => 'video',
                    'url' => $url,
                    'youtube_video_id' => $videoId,
                    'thumbnail_url' => "https://img.youtube.com/vi/{$videoId}/hqdefault.jpg",
                    'cover_url' => null,
                    'source' => $channel,
                    'is_open_access' => true,
                ];
            }
        }

        foreach ($node as $value) {
            if (is_array($value)) {
                $this->collectVideoRenderers($value, $results, $seen, $courseTitle);
                if (count($results) >= self::MAX_VIDEOS) {
                    return;
                }
            }
        }
    }

    /**
     * Fallback curated direct-search open-access links strictly matching $courseTitle when external APIs are offline.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function buildFallbackTextbooks(string $courseTitle): array
    {
        $coreTitle = self::extractCoreTitle($courseTitle);
        $encodedTitle = rawurlencode("\"{$coreTitle}\" textbook");

        return [
            [
                'title' => "{$coreTitle} — MIT OpenCourseWare Lecture Notes (PDF)",
                'description' => "Open lecture notes and PDFs for {$coreTitle} on MIT OpenCourseWare.",
                'resource_type' => 'pdf',
                'url' => "https://ocw.mit.edu/search/?q={$encodedTitle}&format=pdf",
                'youtube_video_id' => null,
                'thumbnail_url' => null,
                'cover_url' => null,
                'source' => 'MIT OpenCourseWare',
                'is_open_access' => true,
            ],
            [
                'title' => "{$coreTitle} — LibreTexts Open Textbook (PDF)",
                'description' => "Peer-reviewed open-access university textbook PDFs for {$coreTitle} on LibreTexts.",
                'resource_type' => 'textbook',
                'url' => "https://commons.libretexts.org/catalog?search={$encodedTitle}&format=pdf",
                'youtube_video_id' => null,
                'thumbnail_url' => null,
                'cover_url' => null,
                'source' => 'LibreTexts Open Textbook',
                'is_open_access' => true,
            ],
        ];
    }

    /**
     * Fetch & cache syllabus-driven PDFs/textbooks and YouTube lectures using a Course's extracted_topics
     * and recommended_books (or a single clicked $focusTopic pill), tagging every card with syllabus_match_label.
     *
     * @return Collection<int, CourseResource>
     */
    public function fetchForCourseWithSyllabus(
        Course $course,
        ?string $focusTopic = null,
        bool $forceRefresh = false,
        string $format = 'both'
    ): Collection {
        $normalizedCode = self::normalizeCourseCode($course->code);
        $cleanTitle = trim($course->title);
        $coreTitle = self::extractCoreTitle($cleanTitle);
        $format = in_array($format, ['video', 'textbook', 'both'], true) ? $format : 'both';

        $topics = array_values(array_filter(
            array_map(fn ($t) => trim((string) $t), is_array($course->extracted_topics) ? $course->extracted_topics : []),
            fn (string $t) => $t !== ''
        ));

        $books = array_values(array_filter(
            array_map(fn ($b) => trim((string) $b), is_array($course->recommended_books) ? $course->recommended_books : []),
            fn (string $b) => $b !== ''
        ));

        $cleanFocus = $focusTopic !== null ? trim($focusTopic) : '';

        if ($cleanFocus === '' && empty($topics) && empty($books)) {
            return $this->fetchForCourse($normalizedCode, $cleanTitle, $forceRefresh, $format);
        }

        // Fast return for non-forced focusTopic if already cached with matching syllabus_match_label
        if (! $forceRefresh && $cleanFocus !== '') {
            $focusLabel = $this->formatTopicMatchLabel($cleanFocus, $topics);
            $existingForTopic = $this->querySyllabusResources($normalizedCode, $format, $focusLabel);
            if ($existingForTopic->isNotEmpty()) {
                return $existingForTopic;
            }
        }

        $needTextbooks = $format === 'textbook' || $format === 'both';
        $needVideos = $format === 'video' || $format === 'both';
        $youtubeApiKey = (string) config('services.youtube.api_key', '');

        // Determine query targets: either a single focused syllabus topic, or top syllabus topics + recommended books
        $bookTargets = [];
        $topicTargets = [];

        if ($cleanFocus !== '') {
            $topicTargets[] = [
                'topic' => $cleanFocus,
                'label' => $this->formatTopicMatchLabel($cleanFocus, $topics),
            ];
        } else {
            foreach (array_slice($books, 0, 2) as $book) {
                $bookTargets[] = [
                    'book' => $book,
                    'query' => $this->stripBookAuthorForSearch($book),
                    'label' => 'Syllabus Reference Book',
                ];
            }

            // Pick up to 3 representative syllabus topics (spread across the semester if many)
            $selectedIndices = $this->pickRepresentativeTopicIndices(count($topics), 3);
            foreach ($selectedIndices as $idx) {
                $topicText = $topics[$idx];
                $topicTargets[] = [
                    'topic' => $topicText,
                    'label' => $this->formatWeekMatchLabel($idx + 1, $topicText),
                ];
            }
        }

        $responses = [];
        try {
            $responses = Http::pool(function (Pool $pool) use ($bookTargets, $topicTargets, $coreTitle, $needTextbooks, $needVideos, $youtubeApiKey) {
                $requests = [];

                if ($needTextbooks) {
                    foreach ($bookTargets as $idx => $target) {
                        $bookQuery = $target['query'];
                        if ($bookQuery === '') {
                            continue;
                        }
                        $encoded = urlencode("\"{$bookQuery}\"");
                        $plainEncoded = urlencode($bookQuery);

                        $requests["book_openalex_{$idx}"] = $pool->as("book_openalex_{$idx}")
                            ->timeout(self::HTTP_TIMEOUT_SECONDS)
                            ->acceptJson()
                            ->withHeaders(['User-Agent' => 'ScholarPulse/1.0 (mailto:support@scholarpulse.edu.gh)'])
                            ->get("https://api.openalex.org/works?search={$encoded}&filter=is_oa:true,has_fulltext:true,type:book|book-chapter|monograph&per-page=5");

                        $requests["book_otl_{$idx}"] = $pool->as("book_otl_{$idx}")
                            ->timeout(self::HTTP_TIMEOUT_SECONDS)
                            ->acceptJson()
                            ->withHeaders(['User-Agent' => 'ScholarPulse/1.0 (https://scholarpulse.edu.gh)'])
                            ->get("https://open.umn.edu/opentextbooks/textbooks.json?term={$plainEncoded}");

                        $requests["book_gutendex_{$idx}"] = $pool->as("book_gutendex_{$idx}")
                            ->timeout(self::HTTP_TIMEOUT_SECONDS)
                            ->acceptJson()
                            ->get("https://gutendex.com/books?search={$plainEncoded}");
                    }

                    foreach ($topicTargets as $idx => $target) {
                        $topicClean = $this->stripWeekPrefix($target['topic']);
                        $searchPhrase = $coreTitle !== '' ? "{$topicClean} {$coreTitle}" : $topicClean;
                        $encodedTopic = urlencode($searchPhrase);

                        $requests["topic_openalex_{$idx}"] = $pool->as("topic_openalex_{$idx}")
                            ->timeout(self::HTTP_TIMEOUT_SECONDS)
                            ->acceptJson()
                            ->withHeaders(['User-Agent' => 'ScholarPulse/1.0 (mailto:support@scholarpulse.edu.gh)'])
                            ->get("https://api.openalex.org/works?search={$encodedTopic}&filter=is_oa:true,has_fulltext:true,publication_year:>2005&per-page=5");

                        $requests["topic_s2_{$idx}"] = $pool->as("topic_s2_{$idx}")
                            ->timeout(self::HTTP_TIMEOUT_SECONDS)
                            ->acceptJson()
                            ->withHeaders(['User-Agent' => 'ScholarPulse/1.0 (https://scholarpulse.edu.gh)'])
                            ->get("https://api.semanticscholar.org/graph/v1/paper/search?query={$encodedTopic}&fields=title,year,authors,openAccessPdf,venue&limit=5");
                    }
                }

                if ($needVideos) {
                    $videoTargets = array_slice($topicTargets, 0, 2);
                    if (empty($videoTargets) && $coreTitle !== '') {
                        $videoTargets[] = ['topic' => $coreTitle, 'label' => 'Syllabus Overview'];
                    }

                    foreach ($videoTargets as $idx => $target) {
                        $topicClean = $this->stripWeekPrefix($target['topic']);
                        $ytSearchTerm = $coreTitle !== '' && ! str_contains(strtolower($topicClean), strtolower($coreTitle))
                            ? "\"{$topicClean}\" {$coreTitle} lecture"
                            : "\"{$topicClean}\" university lecture";

                        if ($youtubeApiKey !== '') {
                            $requests["topic_yt_api_{$idx}"] = $pool->as("topic_yt_api_{$idx}")
                                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                                ->acceptJson()
                                ->get('https://www.googleapis.com/youtube/v3/search', [
                                    'part' => 'snippet',
                                    'type' => 'video',
                                    'videoDuration' => 'medium',
                                    'maxResults' => 5,
                                    'q' => $ytSearchTerm,
                                    'key' => $youtubeApiKey,
                                ]);
                        } else {
                            $encodedYt = urlencode($ytSearchTerm);
                            $requests["topic_yt_html_{$idx}"] = $pool->as("topic_yt_html_{$idx}")
                                ->timeout(self::HTTP_TIMEOUT_SECONDS)
                                ->withHeaders([
                                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
                                    'Accept-Language' => 'en-US,en;q=0.9',
                                ])
                                ->get("https://www.youtube.com/results?search_query={$encodedYt}");
                        }
                    }
                }

                return $requests;
            });
        } catch (\Throwable) {
            $responses = [];
        }

        $discoveredTextbooks = [];
        $discoveredVideos = [];

        if ($needTextbooks) {
            foreach ($bookTargets as $idx => $target) {
                $matchTarget = $target['query'];
                $label = $target['label'];

                $fromOtl = $this->tagItemsWithSyllabusLabel(
                    $this->parseOpenTextbookLibraryResponse($responses["book_otl_{$idx}"] ?? null, $matchTarget),
                    $label
                );
                $fromOpenAlex = $this->tagItemsWithSyllabusLabel(
                    $this->parseOpenAlexResponse($responses["book_openalex_{$idx}"] ?? null, $matchTarget),
                    $label
                );
                $fromGutendex = $this->parseGutendexResponse($responses["book_gutendex_{$idx}"] ?? null, $matchTarget, $label);

                $discoveredTextbooks = array_merge($discoveredTextbooks, $fromOtl, $fromOpenAlex, $fromGutendex);
            }

            foreach ($topicTargets as $idx => $target) {
                $topicClean = $this->stripWeekPrefix($target['topic']);
                $label = $target['label'];

                $fromOpenAlex = $this->tagItemsWithSyllabusLabel(
                    $this->parseOpenAlexResponse($responses["topic_openalex_{$idx}"] ?? null, $topicClean),
                    $label
                );
                $fromS2 = $this->parseSemanticScholarResponse($responses["topic_s2_{$idx}"] ?? null, $topicClean, $label);

                $discoveredTextbooks = array_merge($discoveredTextbooks, $fromOpenAlex, $fromS2);
            }

            // Deduplicate and cap textbooks
            $discoveredTextbooks = $this->deduplicateByUrl($discoveredTextbooks, self::MAX_TEXTBOOKS);

            if (empty($discoveredTextbooks)) {
                $discoveredTextbooks = $this->buildSyllabusFallbackTextbooks($cleanTitle, $topicTargets, $bookTargets);
            }

            $discoveredTextbooks = $this->hydrateMissingBookCovers($discoveredTextbooks);
        }

        if ($needVideos) {
            $videoTargets = array_slice($topicTargets, 0, 2);
            if (empty($videoTargets) && $coreTitle !== '') {
                $videoTargets[] = ['topic' => $coreTitle, 'label' => 'Syllabus Overview'];
            }

            foreach ($videoTargets as $idx => $target) {
                $topicClean = $this->stripWeekPrefix($target['topic']);
                $label = $target['label'];

                $vids = $youtubeApiKey !== ''
                    ? $this->parseYouTubeApiResponse($responses["topic_yt_api_{$idx}"] ?? null, $topicClean)
                    : $this->parseYouTubeZeroConfigResponse($responses["topic_yt_html_{$idx}"] ?? null, $topicClean);

                $discoveredVideos = array_merge($discoveredVideos, $this->tagItemsWithSyllabusLabel($vids, $label));
            }

            $discoveredVideos = $this->deduplicateByUrl($discoveredVideos, self::MAX_VIDEOS);

            if (empty($discoveredVideos)) {
                $discoveredVideos = $this->buildSyllabusFallbackVideos($cleanTitle, $videoTargets);
            }
        }

        $discovered = array_merge($discoveredTextbooks, $discoveredVideos);

        $seenUrls = [];
        foreach ($discovered as $item) {
            $url = (string) ($item['url'] ?? '');
            if ($url === '' || isset($seenUrls[$url])) {
                continue;
            }
            $seenUrls[$url] = true;

            $matchLabel = $item['syllabus_match_label']
                ?? $this->resolveSyllabusMatchLabel((string) ($item['title'] ?? ''), $topics, $books);

            CourseResource::updateOrCreate(
                [
                    'normalized_course_code' => $normalizedCode,
                    'url' => $url,
                ],
                [
                    'course_title' => $cleanTitle,
                    'title' => mb_substr((string) $item['title'], 0, 240),
                    'description' => $item['description'] ?? null,
                    'resource_type' => $item['resource_type'],
                    'youtube_video_id' => $item['youtube_video_id'] ?? null,
                    'thumbnail_url' => $item['thumbnail_url'] ?? null,
                    'cover_url' => isset($item['cover_url']) && is_string($item['cover_url']) && $item['cover_url'] !== ''
                        ? mb_substr($item['cover_url'], 0, 512)
                        : null,
                    'source' => mb_substr((string) ($item['source'] ?? 'Syllabus Resource'), 0, 120),
                    'syllabus_match_label' => $matchLabel ? mb_substr($matchLabel, 0, 120) : null,
                    'is_open_access' => $item['is_open_access'] ?? true,
                ]
            );
        }

        $filterLabel = $cleanFocus !== '' ? $this->formatTopicMatchLabel($cleanFocus, $topics) : null;

        return $this->querySyllabusResources($normalizedCode, $format, $filterLabel);
    }

    /**
     * Sync a course's extracted syllabus topics into a weekly StudyPlan checklist for the student,
     * preserving existing milestones and completion checkmarks without creating duplicates.
     */
    public function syncTopicsToStudyPlan(User $user, Course $course): StudyPlan
    {
        $normalizedCode = self::normalizeCourseCode($course->code);
        $topics = array_values(array_filter(
            array_map(fn ($t) => trim((string) $t), is_array($course->extracted_topics) ? $course->extracted_topics : []),
            fn (string $t) => $t !== ''
        ));

        $plan = StudyPlan::firstOrCreate(
            [
                'user_id' => $user->id,
                'course_id' => $course->id,
            ],
            [
                'title' => "{$normalizedCode}: {$course->title} Study Plan",
                'file_path' => $course->outline_path,
                'original_filename' => $course->outline_path ? basename($course->outline_path) : null,
                'raw_text' => $course->outline_raw_text,
                'target_weekly_hours' => 6.0,
                'progress_percent' => 0,
            ]
        );

        $planUpdates = [];
        if ($course->outline_path && ! $plan->file_path) {
            $planUpdates['file_path'] = $course->outline_path;
            $planUpdates['original_filename'] = basename($course->outline_path);
        }
        if ($course->outline_raw_text && ! $plan->raw_text) {
            $planUpdates['raw_text'] = $course->outline_raw_text;
        }
        if (! empty($planUpdates)) {
            $plan->update($planUpdates);
        }

        $existingTitles = $plan->milestones()
            ->pluck('topic_title')
            ->map(fn ($t) => strtolower(trim((string) $t)))
            ->all();

        $nextOrder = ((int) $plan->milestones()->max('sort_order')) + 1;

        foreach ($topics as $idx => $rawTopic) {
            $weekNumber = $idx + 1;
            $topicTitle = $rawTopic;

            if (preg_match('/^(?:week|wk|unit|module|lecture)\s*(\d{1,2})\s*[:.\-\x{2013}\x{2014}]\s*(.+)$/iu', $rawTopic, $m)) {
                $weekNumber = max(1, min(16, (int) $m[1]));
                $topicTitle = trim($m[2]);
            }

            $topicTitle = mb_substr($topicTitle, 0, 220);
            $normalizedKey = strtolower($topicTitle);

            if ($topicTitle === '' || in_array($normalizedKey, $existingTitles, true)) {
                continue;
            }

            $plan->milestones()->create([
                'week_number' => $weekNumber,
                'topic_title' => $topicTitle,
                'notes' => 'Synced from uploaded course outline.',
                'is_completed' => false,
                'sort_order' => $nextOrder++,
            ]);

            $existingTitles[] = $normalizedKey;
        }

        $plan->recalculateProgress();

        return $plan->load('milestones');
    }

    /**
     * Parse Semantic Scholar Graph API open-access PDF papers matching a syllabus topic.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function parseSemanticScholarResponse(mixed $response, string $matchTarget, string $syllabusLabel): array
    {
        if (! $response instanceof Response) {
            return [];
        }

        try {
            if (! $response->successful()) {
                return [];
            }

            $papers = $response->json('data', []);
            if (! is_array($papers)) {
                return [];
            }

            $results = [];
            foreach ($papers as $paper) {
                if (! is_array($paper)) {
                    continue;
                }

                $title = trim((string) ($paper['title'] ?? ''));
                $pdfUrl = trim((string) data_get($paper, 'openAccessPdf.url', ''));

                if ($title === '' || $pdfUrl === '' || ! self::isDirectPdfUrl($pdfUrl)) {
                    continue;
                }

                if ($matchTarget !== '' && ! self::titleMatchesCourse($title, $matchTarget)) {
                    continue;
                }

                $year = $this->extractYear($paper['year'] ?? null);
                $authors = collect($paper['authors'] ?? [])
                    ->take(2)
                    ->map(fn ($a) => is_array($a) ? trim((string) ($a['name'] ?? '')) : '')
                    ->filter()
                    ->implode(', ');
                $venue = trim((string) ($paper['venue'] ?? ''));

                $metaParts = array_filter([
                    $authors !== '' ? $authors : null,
                    $year ? (string) $year : null,
                    $venue !== '' ? $venue : 'Semantic Scholar PDF',
                ]);

                $results[] = [
                    'title' => $title,
                    'description' => implode(' • ', $metaParts),
                    'resource_type' => 'pdf',
                    'url' => $pdfUrl,
                    'youtube_video_id' => null,
                    'thumbnail_url' => null,
                    'cover_url' => null,
                    'source' => $year ? "{$year} • Semantic Scholar" : 'Semantic Scholar',
                    'syllabus_match_label' => $syllabusLabel,
                    'is_open_access' => true,
                ];

                if (count($results) >= self::MAX_TEXTBOOKS) {
                    break;
                }
            }

            return $results;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Parse Gutendex API results for open-access syllabus reference books with direct PDF links.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function parseGutendexResponse(mixed $response, string $matchTarget, string $syllabusLabel): array
    {
        if (! $response instanceof Response) {
            return [];
        }

        try {
            if (! $response->successful()) {
                return [];
            }

            $books = $response->json('results', []);
            if (! is_array($books)) {
                return [];
            }

            $results = [];
            foreach ($books as $book) {
                if (! is_array($book)) {
                    continue;
                }

                $title = trim((string) ($book['title'] ?? ''));
                if ($title === '' || ($matchTarget !== '' && ! self::titleMatchesCourse($title, $matchTarget))) {
                    continue;
                }

                $formats = is_array($book['formats'] ?? null) ? $book['formats'] : [];
                $pdfUrl = null;
                foreach ($formats as $mime => $link) {
                    if (is_string($link) && (str_contains(strtolower((string) $mime), 'pdf') || self::isDirectPdfUrl($link))) {
                        $pdfUrl = trim($link);
                        break;
                    }
                }

                if ($pdfUrl === null || ! self::isDirectPdfUrl($pdfUrl)) {
                    continue;
                }

                $authors = collect($book['authors'] ?? [])
                    ->take(2)
                    ->map(fn ($a) => is_array($a) ? trim((string) ($a['name'] ?? '')) : '')
                    ->filter()
                    ->implode(', ');

                $coverUrl = is_string($formats['image/jpeg'] ?? null) ? trim($formats['image/jpeg']) : null;

                $results[] = [
                    'title' => $title,
                    'description' => $authors !== '' ? "{$authors} • Project Gutenberg Open Book" : 'Project Gutenberg Open Book',
                    'resource_type' => 'textbook',
                    'url' => $pdfUrl,
                    'youtube_video_id' => null,
                    'thumbnail_url' => null,
                    'cover_url' => $coverUrl,
                    'source' => 'Gutendex Open Book',
                    'syllabus_match_label' => $syllabusLabel,
                    'is_open_access' => true,
                ];

                if (count($results) >= self::MAX_TEXTBOOKS) {
                    break;
                }
            }

            return $results;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Query cached resources for a course, prioritizing syllabus-matched items (or filtering by $focusLabel).
     *
     * @return Collection<int, CourseResource>
     */
    protected function querySyllabusResources(string $normalizedCode, string $format, ?string $focusLabel = null): Collection
    {
        $baseQuery = CourseResource::where('normalized_course_code', $normalizedCode);

        if ($focusLabel !== null && $focusLabel !== '') {
            $baseQuery->where('syllabus_match_label', $focusLabel);
        }

        if ($format === 'video') {
            return (clone $baseQuery)
                ->where('resource_type', 'video')
                ->orderByRaw("CASE WHEN syllabus_match_label IS NOT NULL AND syllabus_match_label <> '' THEN 0 ELSE 1 END")
                ->orderByDesc('upvotes')
                ->latest()
                ->limit(self::MAX_VIDEOS)
                ->get();
        }

        if ($format === 'textbook') {
            return (clone $baseQuery)
                ->whereIn('resource_type', ['textbook', 'pdf', 'article'])
                ->orderByRaw("CASE WHEN syllabus_match_label IS NOT NULL AND syllabus_match_label <> '' THEN 0 ELSE 1 END")
                ->orderByDesc('upvotes')
                ->latest()
                ->limit(self::MAX_TEXTBOOKS)
                ->get();
        }

        $textbooks = (clone $baseQuery)
            ->whereIn('resource_type', ['textbook', 'pdf', 'article'])
            ->orderByRaw("CASE WHEN syllabus_match_label IS NOT NULL AND syllabus_match_label <> '' THEN 0 ELSE 1 END")
            ->orderByDesc('upvotes')
            ->latest()
            ->limit(self::MAX_TEXTBOOKS)
            ->get();

        $videos = (clone $baseQuery)
            ->where('resource_type', 'video')
            ->orderByRaw("CASE WHEN syllabus_match_label IS NOT NULL AND syllabus_match_label <> '' THEN 0 ELSE 1 END")
            ->orderByDesc('upvotes')
            ->latest()
            ->limit(self::MAX_VIDEOS)
            ->get();

        return $textbooks->concat($videos)->values();
    }

    /**
     * Resolve a concise syllabus match pill label for a resource title against extracted topics & books.
     *
     * @param  array<int, string>  $topics
     * @param  array<int, string>  $books
     */
    public function resolveSyllabusMatchLabel(string $resourceTitle, array $topics, array $books): ?string
    {
        foreach ($books as $book) {
            $bookCore = $this->stripBookAuthorForSearch($book);
            if ($bookCore !== '' && self::titleMatchesCourse($resourceTitle, $bookCore)) {
                return 'Syllabus Reference Book';
            }
        }

        foreach ($topics as $idx => $topic) {
            $cleanTopic = $this->stripWeekPrefix($topic);
            if ($cleanTopic !== '' && self::titleMatchesCourse($resourceTitle, $cleanTopic)) {
                return $this->formatWeekMatchLabel($idx + 1, $topic);
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $topics
     */
    public function formatTopicMatchLabel(string $focusTopic, array $topics): string
    {
        $normalizedFocus = strtolower(trim($this->stripWeekPrefix($focusTopic)));
        foreach ($topics as $idx => $topic) {
            if (strtolower(trim($this->stripWeekPrefix($topic))) === $normalizedFocus) {
                return $this->formatWeekMatchLabel($idx + 1, $topic);
            }
        }

        if (preg_match('/^(?:week|wk)\s*(\d{1,2})\s*[:.\-\x{2013}\x{2014}]\s*(.+)$/iu', $focusTopic, $m)) {
            return $this->formatWeekMatchLabel((int) $m[1], $m[2]);
        }

        return 'Matches Topic: '.Str::limit($this->stripWeekPrefix($focusTopic), 36, '…');
    }

    protected function formatWeekMatchLabel(int $weekNumber, string $topicText): string
    {
        $clean = $this->stripWeekPrefix($topicText);
        if (preg_match('/^(?:week|wk)\s*(\d{1,2})\b/i', $topicText, $m)) {
            $weekNumber = (int) $m[1];
        }

        return "Matches Week {$weekNumber}: ".Str::limit($clean, 34, '…');
    }

    protected function stripWeekPrefix(string $topic): string
    {
        $stripped = preg_replace('/^(?:week|wk|unit|module|lecture)\s*\d{1,2}\s*[:.\-\x{2013}\x{2014}]?\s*/iu', '', trim($topic));

        return trim((string) ($stripped ?: $topic));
    }

    protected function stripBookAuthorForSearch(string $bookEntry): string
    {
        $clean = trim($bookEntry);
        // Strip trailing "by Author Name (2020)" or "— Author" or "(3rd ed.)"
        $clean = (string) preg_replace('/\s+(?:by|—|-)\s+.+$/iu', '', $clean);
        $clean = (string) preg_replace('/\s*\([^)]*\)\s*$/u', '', $clean);

        return trim($clean, " \t\n\r\0\x0B.,;:\"'");
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function tagItemsWithSyllabusLabel(array $items, string $label): array
    {
        return array_map(function (array $item) use ($label) {
            $item['syllabus_match_label'] = $label;

            return $item;
        }, $items);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function deduplicateByUrl(array $items, int $limit): array
    {
        $unique = [];
        $seen = [];
        foreach ($items as $item) {
            $url = (string) ($item['url'] ?? '');
            if ($url === '' || isset($seen[$url])) {
                continue;
            }
            $seen[$url] = true;
            $unique[] = $item;
            if (count($unique) >= $limit) {
                break;
            }
        }

        return $unique;
    }

    /**
     * @return array<int, int>
     */
    protected function pickRepresentativeTopicIndices(int $total, int $maxCount): array
    {
        if ($total <= 0) {
            return [];
        }

        if ($total <= $maxCount) {
            return range(0, $total - 1);
        }

        $indices = [0];
        if ($maxCount >= 2) {
            $indices[] = (int) floor(($total - 1) / 2);
        }
        if ($maxCount >= 3) {
            $indices[] = $total - 1;
        }

        return array_values(array_unique($indices));
    }

    /**
     * @param  array<int, array{topic: string, label: string}>  $topicTargets
     * @param  array<int, array{book: string, query: string, label: string}>  $bookTargets
     * @return array<int, array<string, mixed>>
     */
    protected function buildSyllabusFallbackTextbooks(string $courseTitle, array $topicTargets, array $bookTargets): array
    {
        $results = [];

        if (! empty($bookTargets)) {
            $primaryBook = $bookTargets[0];
            $q = rawurlencode("\"{$primaryBook['query']}\" textbook");
            $results[] = [
                'title' => "{$primaryBook['query']} — Open Access Syllabus Reference (PDF)",
                'description' => "Direct PDF search for recommended reading: {$primaryBook['book']}.",
                'resource_type' => 'textbook',
                'url' => "https://commons.libretexts.org/catalog?search={$q}&format=pdf",
                'youtube_video_id' => null,
                'thumbnail_url' => null,
                'cover_url' => null,
                'source' => 'LibreTexts Open Textbook',
                'syllabus_match_label' => 'Syllabus Reference Book',
                'is_open_access' => true,
            ];
        }

        foreach (array_slice($topicTargets, 0, self::MAX_TEXTBOOKS - count($results)) as $target) {
            $cleanTopic = $this->stripWeekPrefix($target['topic']);
            $q = rawurlencode("\"{$cleanTopic}\" {$courseTitle}");
            $results[] = [
                'title' => "{$cleanTopic} — MIT OpenCourseWare Lecture Notes (PDF)",
                'description' => "Open lecture notes & problem sets covering {$cleanTopic} for {$courseTitle}.",
                'resource_type' => 'pdf',
                'url' => "https://ocw.mit.edu/search/?q={$q}&format=pdf",
                'youtube_video_id' => null,
                'thumbnail_url' => null,
                'cover_url' => null,
                'source' => 'MIT OpenCourseWare',
                'syllabus_match_label' => $target['label'],
                'is_open_access' => true,
            ];
        }

        return array_slice($results, 0, self::MAX_TEXTBOOKS);
    }

    /**
     * @param  array<int, array{topic: string, label: string}>  $videoTargets
     * @return array<int, array<string, mixed>>
     */
    protected function buildSyllabusFallbackVideos(string $courseTitle, array $videoTargets): array
    {
        $results = [];
        foreach (array_slice($videoTargets, 0, self::MAX_VIDEOS) as $target) {
            $cleanTopic = $this->stripWeekPrefix($target['topic']);
            $ytQuery = urlencode("\"{$cleanTopic}\" {$courseTitle} university lecture");
            $results[] = [
                'title' => "{$cleanTopic} — University Lecture Walkthrough",
                'description' => "Focused YouTube university lectures on {$cleanTopic} ({$courseTitle}).",
                'resource_type' => 'video',
                'url' => "https://www.youtube.com/results?search_query={$ytQuery}",
                'youtube_video_id' => null,
                'thumbnail_url' => null,
                'cover_url' => null,
                'source' => 'YouTube Lectures',
                'syllabus_match_label' => $target['label'],
                'is_open_access' => true,
            ];
        }

        return $results;
    }
}
