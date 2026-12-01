<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'user_id',
    'course_id',
    'title',
    'file_path',
    'original_filename',
    'raw_text',
    'target_weekly_hours',
    'progress_percent',
])]
class StudyPlan extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'target_weekly_hours' => 'float',
            'progress_percent' => 'integer',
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

    public function milestones(): HasMany
    {
        return $this->hasMany(StudyMilestone::class)
            ->orderBy('week_number')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Recalculate and persist progress_percent from completed milestones.
     */
    public function recalculateProgress(): int
    {
        $total = $this->milestones()->count();
        if ($total === 0) {
            $percent = 0;
        } else {
            $completed = $this->milestones()->where('is_completed', true)->count();
            $percent = (int) round(($completed / $total) * 100);
        }

        if ($this->progress_percent !== $percent) {
            $this->update(['progress_percent' => $percent]);
        }

        return $percent;
    }

    public function getFileUrlAttribute(): ?string
    {
        if (! $this->file_path) {
            return null;
        }

        return Storage::disk('public')->url($this->file_path);
    }

    public function getTotalMinutesLoggedAttribute(): int
    {
        if ($this->relationLoaded('milestones')) {
            return (int) $this->milestones->sum('minutes_logged');
        }

        return (int) $this->milestones()->sum('minutes_logged');
    }
}
