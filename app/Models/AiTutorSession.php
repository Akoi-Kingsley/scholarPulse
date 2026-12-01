<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'course_id',
    'topic_title',
    'mode',
    'messages_json',
    'last_quiz_score',
])]
class AiTutorSession extends Model
{
    use HasFactory;

    public const MODES = ['tutor', 'quiz', 'diagram', 'audio'];

    protected function casts(): array
    {
        return [
            'messages_json' => 'array',
            'last_quiz_score' => 'integer',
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

    public function getModeLabelAttribute(): string
    {
        return match ($this->mode) {
            'quiz' => 'Quiz Drill',
            'diagram' => 'Concept Map',
            'audio' => 'Audio Recap',
            default => 'Step-by-Step Tutor',
        };
    }
}
