<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'study_plan_id',
    'week_number',
    'topic_title',
    'notes',
    'is_completed',
    'is_catchup',
    'catchup_target_date',
    'completed_at',
    'minutes_logged',
    'sort_order',
])]
class StudyMilestone extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'week_number' => 'integer',
            'is_completed' => 'boolean',
            'is_catchup' => 'boolean',
            'catchup_target_date' => 'date',
            'completed_at' => 'datetime',
            'minutes_logged' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function studyPlan(): BelongsTo
    {
        return $this->belongsTo(StudyPlan::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function resources(): BelongsToMany
    {
        return $this->belongsToMany(CourseResource::class, 'study_milestone_resources')
            ->withTimestamps();
    }
}
