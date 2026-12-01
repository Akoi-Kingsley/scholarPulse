<?php

namespace App\Models;

use App\Observers\CourseObserver;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy([CourseObserver::class])]
#[Fillable([
    'academic_term_id',
    'code',
    'title',
    'credit_hours',
    'ca_weight',
    'ca_max',
    'ca_score',
    'exam_score',
    'total_score',
    'grade',
    'grade_point',
    'is_simulated',
    'is_retake',
    'is_resit',
    'replaces_course_id',
    'outline_path',
    'outline_raw_text',
    'extracted_topics',
    'recommended_books',
])]
class Course extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'credit_hours' => 'integer',
            'ca_weight' => 'integer',
            'ca_max' => 'integer',
            'ca_score' => 'float',
            'exam_score' => 'float',
            'total_score' => 'float',
            'grade_point' => 'float',
            'is_simulated' => 'boolean',
            'is_retake' => 'boolean',
            'is_resit' => 'boolean',
            'replaces_course_id' => 'integer',
            'extracted_topics' => 'array',
            'recommended_books' => 'array',
        ];
    }

    public function academicTerm(): BelongsTo
    {
        return $this->belongsTo(AcademicTerm::class);
    }

    public function replacesCourse(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'replaces_course_id');
    }

    public function studyPlans(): HasMany
    {
        return $this->hasMany(StudyPlan::class);
    }

    public function examSchedules(): HasMany
    {
        return $this->hasMany(ExamSchedule::class);
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class);
    }

    public function classSchedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }

    public function aiTutorSessions(): HasMany
    {
        return $this->hasMany(AiTutorSession::class);
    }

    public function resources(): HasMany
    {
        return $this->hasMany(CourseResource::class, 'normalized_course_code', 'code');
    }

    public function isIncomplete(): bool
    {
        return in_array(strtoupper(trim((string) $this->grade)), ['IC', 'I'], true);
    }

    public function isCompleted(): bool
    {
        return ! $this->isIncomplete()
            && $this->grade !== null
            && $this->grade_point !== null;
    }

    public function isInProgress(): bool
    {
        return ! $this->isCompleted();
    }

    public function getExamWeightAttribute(): int
    {
        return max(0, 100 - (int) ($this->ca_weight ?? 40));
    }

    public function getOutlineUrlAttribute(): ?string
    {
        if (empty($this->outline_path)) {
            return null;
        }

        return asset('storage/'.ltrim($this->outline_path, '/'));
    }

    public function hasOutline(): bool
    {
        return ! empty($this->outline_path)
            || ! empty($this->outline_raw_text)
            || ! empty($this->extracted_topics);
    }
}
