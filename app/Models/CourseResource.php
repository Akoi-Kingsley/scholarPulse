<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'normalized_course_code',
    'course_title',
    'title',
    'description',
    'resource_type',
    'url',
    'youtube_video_id',
    'thumbnail_url',
    'cover_url',
    'source',
    'syllabus_match_label',
    'is_open_access',
    'upvotes',
])]
class CourseResource extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'is_open_access' => 'boolean',
            'upvotes' => 'integer',
        ];
    }

    public function bookmarkedByUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'course_resource_bookmarks')
            ->withTimestamps();
    }

    public function studyMilestones(): BelongsToMany
    {
        return $this->belongsToMany(StudyMilestone::class, 'study_milestone_resources')
            ->withTimestamps();
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->resource_type) {
            'pdf' => 'Open-Access PDF',
            'video' => 'YouTube Lecture',
            'textbook' => 'Open Textbook',
            'article' => 'Academic Paper',
            default => ucfirst((string) $this->resource_type),
        };
    }

    public function getResolvedThumbnailAttribute(): ?string
    {
        if (! empty($this->thumbnail_url)) {
            return $this->thumbnail_url;
        }

        if (! empty($this->youtube_video_id)) {
            return "https://img.youtube.com/vi/{$this->youtube_video_id}/hqdefault.jpg";
        }

        return null;
    }

    public function getEmbedUrlAttribute(): ?string
    {
        if (empty($this->youtube_video_id)) {
            return null;
        }

        return "https://www.youtube-nocookie.com/embed/{$this->youtube_video_id}?autoplay=1&rel=0";
    }
}
