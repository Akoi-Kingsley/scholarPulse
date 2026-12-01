<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'normalized_course_code',
    'title',
    'body',
    'tag',
    'upvotes',
    'is_resolved',
])]
class Discussion extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'upvotes' => 'integer',
            'is_resolved' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function replies(): HasMany
    {
        return $this->hasMany(DiscussionReply::class)
            ->orderByDesc('is_verified_solution')
            ->orderByDesc('upvotes')
            ->orderBy('created_at');
    }

    public function getTagLabelAttribute(): string
    {
        return match ($this->tag) {
            'question' => 'Question',
            'concept_breakdown' => 'Concept Breakdown',
            'exam_tip' => 'Exam Tip',
            'study_group' => 'Study Group',
            default => ucfirst((string) $this->tag),
        };
    }
}
