<?php

namespace App\Observers;

use App\Models\Course;
use App\Services\CourseResourceFetcherService;

class CourseObserver
{
    /**
     * Guard to avoid stray external HTTP calls in unrelated unit/feature tests.
     * Dedicated CourseObserver tests flip this to false alongside Http::fake().
     */
    public static bool $disableAutoFetchInTests = true;

    public function __construct(
        protected CourseResourceFetcherService $fetcherService
    ) {}

    /**
     * Automatically fetch & cache open-access textbooks and direct YouTube lecture videos
     * whenever a student registers a new course (skipping duplicate fetches within 7 days).
     */
    public function created(Course $course): void
    {
        if ($course->is_simulated) {
            return;
        }

        if (app()->runningUnitTests() && self::$disableAutoFetchInTests) {
            return;
        }

        $normalizedCode = CourseResourceFetcherService::normalizeCourseCode($course->code);
        if ($normalizedCode === '' || trim((string) $course->title) === '') {
            return;
        }

        if ($this->fetcherService->hasFreshCache($normalizedCode)) {
            return;
        }

        $this->fetcherService->fetchForCourse($normalizedCode, $course->title);
    }
}
