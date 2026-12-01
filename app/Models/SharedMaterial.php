<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'user_id',
    'normalized_course_code',
    'institution',
    'academic_year',
    'material_type',
    'title',
    'file_path',
    'file_size_kb',
    'downloads_count',
    'upvotes',
])]
class SharedMaterial extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'file_size_kb' => 'integer',
            'downloads_count' => 'integer',
            'upvotes' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getMaterialTypeLabelAttribute(): string
    {
        return match ($this->material_type) {
            'past_question' => 'Past Question',
            'marking_scheme' => 'Marking Scheme',
            'lecture_notes' => 'Lecture Notes',
            'summary_sheet' => 'Summary Sheet',
            default => ucfirst((string) $this->material_type),
        };
    }

    public function getFormattedSizeAttribute(): string
    {
        if ($this->file_size_kb >= 1024) {
            return number_format($this->file_size_kb / 1024, 1).' MB';
        }

        return max(1, $this->file_size_kb).' KB';
    }
}
