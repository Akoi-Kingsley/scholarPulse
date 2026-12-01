<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'level',
    'semester',
    'academic_year',
    'is_current',
])]
class AcademicTerm extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'level' => 'integer',
            'semester' => 'integer',
            'is_current' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class)->orderBy('code');
    }

    public function getSemesterLabelAttribute(): string
    {
        return match ($this->semester) {
            1 => 'Semester 1',
            2 => 'Semester 2',
            3 => 'Sandwich / Summer',
            default => "Semester {$this->semester}",
        };
    }

    public function getFullLabelAttribute(): string
    {
        return "Level {$this->level} — {$this->semester_label} ({$this->academic_year})";
    }
}
