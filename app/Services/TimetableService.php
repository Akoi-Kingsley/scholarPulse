<?php

namespace App\Services;

use App\Models\ClassSchedule;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class TimetableService
{
    /**
     * Group the student's class schedules into a Monday–Saturday chronological grid.
     *
     * @return array<string, Collection<int, ClassSchedule>>
     */
    public function buildWeeklyGrid(User $user): array
    {
        $schedules = $user->classSchedules()
            ->with('course')
            ->orderBy('start_time')
            ->get()
            ->groupBy('day_of_week');

        $grid = [];
        foreach (ClassSchedule::DAYS as $day) {
            $grid[$day] = ($schedules->get($day) ?? collect())
                ->sortBy('start_time')
                ->values();
        }

        return $grid;
    }

    /**
     * Detect overlapping classes on the same day for the given student.
     * Strict interval overlap (startA < endB && endA > startB) allows seamless back-to-back classes.
     *
     * @return Collection<int, ClassSchedule>
     */
    public function detectConflicts(
        int $userId,
        string $dayOfWeek,
        string $startTime,
        string $endTime,
        ?int $ignoreId = null
    ): Collection {
        $startNorm = $this->normalizeTime($startTime);
        $endNorm = $this->normalizeTime($endTime);

        return ClassSchedule::query()
            ->with('course')
            ->where('user_id', $userId)
            ->where('day_of_week', $dayOfWeek)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->where('start_time', '<', $endNorm)
            ->where('end_time', '>', $startNorm)
            ->orderBy('start_time')
            ->get();
    }

    /**
     * Compute live "Happening Now" or "Up Next Today" timetable status for the dashboard.
     *
     * @return array<string, mixed>
     */
    public function getTodayLiveStatus(User $user, ?Carbon $now = null): array
    {
        $now = ($now ?? Carbon::now())->copy();
        $todayName = $now->format('l');
        $nowTimeStr = $now->format('H:i:s');

        $allSchedules = $user->classSchedules()
            ->with('course')
            ->orderBy('start_time')
            ->get();

        $todayClasses = $allSchedules
            ->where('day_of_week', $todayName)
            ->sortBy('start_time')
            ->values();

        $activeClass = $todayClasses->first(function (ClassSchedule $slot) use ($nowTimeStr) {
            return $this->normalizeTime($slot->start_time) <= $nowTimeStr
                && $this->normalizeTime($slot->end_time) > $nowTimeStr;
        });

        $nextClass = $todayClasses->first(function (ClassSchedule $slot) use ($nowTimeStr) {
            return $this->normalizeTime($slot->start_time) > $nowTimeStr;
        });

        if ($activeClass) {
            $endMoment = $now->copy()->setTimeFromTimeString($this->normalizeTime($activeClass->end_time));
            $minutesLeft = max(1, (int) $now->diffInMinutes($endMoment, false));
            $venueSuffix = $activeClass->venue ? " at {$activeClass->venue}" : '';

            return [
                'status' => 'happening_now',
                'today_name' => $todayName,
                'active_class' => $activeClass,
                'next_class' => $nextClass,
                'minutes_remaining' => $minutesLeft,
                'countdown_label' => 'Ends in '.$this->formatDuration($minutesLeft).$venueSuffix,
                'today_classes' => $todayClasses,
                'total_weekly_classes' => $allSchedules->count(),
                'next_day_class' => null,
            ];
        }

        if ($nextClass) {
            $startMoment = $now->copy()->setTimeFromTimeString($this->normalizeTime($nextClass->start_time));
            $minutesUntil = max(1, (int) $now->diffInMinutes($startMoment, false));
            $venueSuffix = $nextClass->venue ? " at {$nextClass->venue}" : '';

            return [
                'status' => 'up_next',
                'today_name' => $todayName,
                'active_class' => null,
                'next_class' => $nextClass,
                'minutes_until' => $minutesUntil,
                'countdown_label' => 'Starts in '.$this->formatDuration($minutesUntil).$venueSuffix,
                'today_classes' => $todayClasses,
                'total_weekly_classes' => $allSchedules->count(),
                'next_day_class' => null,
            ];
        }

        $nextDayClass = $this->findNextScheduledDayClass($allSchedules, $now);

        return [
            'status' => $todayClasses->isNotEmpty() ? 'done_for_today' : 'no_classes_today',
            'today_name' => $todayName,
            'active_class' => null,
            'next_class' => null,
            'minutes_until' => null,
            'countdown_label' => $todayClasses->isNotEmpty()
                ? 'All classes completed for today'
                : 'No lectures scheduled today',
            'today_classes' => $todayClasses,
            'total_weekly_classes' => $allSchedules->count(),
            'next_day_class' => $nextDayClass,
        ];
    }

    /**
     * Find the next upcoming class in the next 1–6 days when today has no remaining classes.
     */
    protected function findNextScheduledDayClass(Collection $allSchedules, Carbon $now): ?ClassSchedule
    {
        if ($allSchedules->isEmpty()) {
            return null;
        }

        for ($offset = 1; $offset <= 7; $offset++) {
            $dayName = $now->copy()->addDays($offset)->format('l');
            $candidate = $allSchedules
                ->where('day_of_week', $dayName)
                ->sortBy('start_time')
                ->first();

            if ($candidate) {
                return $candidate;
            }
        }

        return null;
    }

    public function normalizeTime(string $time): string
    {
        $clean = trim($time);
        if (strlen($clean) === 5) {
            return $clean.':00';
        }

        return Carbon::parse($clean)->format('H:i:s');
    }

    public function formatDuration(int $minutes): string
    {
        if ($minutes < 60) {
            return $minutes === 1 ? '1 min' : "{$minutes} mins";
        }

        $hours = intdiv($minutes, 60);
        $rem = $minutes % 60;

        return $rem > 0 ? "{$hours}h {$rem}m" : "{$hours}h";
    }
}
