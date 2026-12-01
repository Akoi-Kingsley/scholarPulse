<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'course_id',
    'exam_type',
    'exam_date',
    'start_time',
    'venue',
    'priority_score',
])]
class ExamSchedule extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'exam_date' => 'datetime',
            'priority_score' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function getExamTypeLabelAttribute(): string
    {
        return match ($this->exam_type) {
            'quiz' => 'Quiz',
            'midsem' => 'Mid-Sem',
            'practical' => 'Practical',
            'final' => 'Final Exam',
            default => ucfirst((string) $this->exam_type),
        };
    }
}
