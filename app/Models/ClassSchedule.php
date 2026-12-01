<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'course_id',
    'day_of_week',
    'start_time',
    'end_time',
    'venue',
    'lecturer_name',
    'class_type',
    'color_tag',
])]
class ClassSchedule extends Model
{
    use HasFactory;

    public const DAYS = [
        'Monday',
        'Tuesday',
        'Wednesday',
        'Thursday',
        'Friday',
        'Saturday',
    ];

    public const CLASS_TYPES = [
        'Lecture',
        'Tutorial',
        'Lab',
        'Discussion',
    ];

    public const COLOR_TAGS = [
        'teal',
        'navy',
        'amber',
        'indigo',
        'emerald',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function getFormattedTimeWindowAttribute(): string
    {
        $start = Carbon::parse($this->start_time)->format('g:i A');
        $end = Carbon::parse($this->end_time)->format('g:i A');

        return "{$start} – {$end}";
    }

    public function getStartHmAttribute(): string
    {
        return substr((string) $this->start_time, 0, 5);
    }

    public function getEndHmAttribute(): string
    {
        return substr((string) $this->end_time, 0, 5);
    }
}
