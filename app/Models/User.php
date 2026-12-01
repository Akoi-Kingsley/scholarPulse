<?php

namespace App\Models;

use Carbon\Carbon;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'name',
    'email',
    'password',
    'google_id',
    'avatar_path',
    'google_avatar_url',
    'institution',
    'program_of_study',
    'bio',
    'grading_system',
    'university_preset',
    'current_level',
    'target_score',
    'prior_credits',
    'prior_cumulative_score',
    'level_100_gpa',
    'level_100_credits',
    'level_200_gpa',
    'level_200_credits',
    'onboarding_completed',
    'show_level_publicly',
    'share_progress_with_peers',
    'study_streak_days',
    'last_studied_date',
])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'current_level' => 'integer',
            'target_score' => 'decimal:2',
            'prior_credits' => 'integer',
            'prior_cumulative_score' => 'decimal:2',
            'level_100_gpa' => 'decimal:2',
            'level_100_credits' => 'integer',
            'level_200_gpa' => 'decimal:2',
            'level_200_credits' => 'integer',
            'onboarding_completed' => 'boolean',
            'is_admin' => 'boolean',
            'show_level_publicly' => 'boolean',
            'share_progress_with_peers' => 'boolean',
            'study_streak_days' => 'integer',
            'last_studied_date' => 'date',
        ];
    }

    public function academicTerms(): HasMany
    {
        return $this->hasMany(AcademicTerm::class)
            ->orderBy('level')
            ->orderBy('semester');
    }

    public function courses(): HasManyThrough
    {
        return $this->hasManyThrough(Course::class, AcademicTerm::class);
    }

    public function studyPlans(): HasMany
    {
        return $this->hasMany(StudyPlan::class)->latest();
    }

    public function examSchedules(): HasMany
    {
        return $this->hasMany(ExamSchedule::class)->orderByDesc('priority_score')->orderBy('exam_date');
    }

    public function studySessions(): HasMany
    {
        return $this->hasMany(StudySession::class)->latest('session_date')->latest('id');
    }

    public function bookmarkedResources(): BelongsToMany
    {
        return $this->belongsToMany(CourseResource::class, 'course_resource_bookmarks')
            ->withTimestamps();
    }

    public function discussions(): HasMany
    {
        return $this->hasMany(Discussion::class)->latest();
    }

    public function discussionReplies(): HasMany
    {
        return $this->hasMany(DiscussionReply::class)->latest();
    }

    public function sharedMaterials(): HasMany
    {
        return $this->hasMany(SharedMaterial::class)->latest();
    }

    public function userNotifications(): HasMany
    {
        return $this->hasMany(UserNotification::class)->latest();
    }

    public function classSchedules(): HasMany
    {
        return $this->hasMany(ClassSchedule::class);
    }

    public function aiTutorSessions(): HasMany
    {
        return $this->hasMany(AiTutorSession::class)->latest('updated_at');
    }

    /**
     * Increment or initialize the student's daily study streak when completing a milestone or Pomodoro session.
     */
    public function recordStudyActivity(?Carbon $date = null): int
    {
        $activityDay = ($date ?? Carbon::today())->copy()->startOfDay();
        $lastDay = $this->last_studied_date ? Carbon::parse($this->last_studied_date)->startOfDay() : null;

        if ($lastDay && $lastDay->equalTo($activityDay)) {
            if ($this->study_streak_days < 1) {
                $this->study_streak_days = 1;
                $this->save();
            }

            return $this->study_streak_days;
        }

        if ($lastDay && $lastDay->equalTo($activityDay->copy()->subDay())) {
            $this->study_streak_days = max(1, (int) $this->study_streak_days) + 1;
        } else {
            $this->study_streak_days = 1;
        }

        $this->last_studied_date = $activityDay->toDateString();
        $this->save();

        return $this->study_streak_days;
    }

    /**
     * Return active study streak days (0 if last activity was before yesterday).
     */
    public function getActiveStreakDaysAttribute(): int
    {
        if ($this->study_streak_days <= 0 || ! $this->last_studied_date) {
            return 0;
        }

        $lastDay = Carbon::parse($this->last_studied_date)->startOfDay();
        $yesterday = Carbon::today()->subDay();

        return $lastDay->greaterThanOrEqualTo($yesterday)
            ? (int) $this->study_streak_days
            : 0;
    }

    /**
     * Smart avatar resolution:
     * 1. Uploaded local file (avatar_path -> public storage URL, only if file exists on disk) or direct external/OAuth URL
     * 2. Google OAuth profile picture (google_avatar_url)
     * 3. Null (triggers initials badge fallback in Blade so redeploys never show broken icons)
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (! empty($this->avatar_path)) {
            if (filter_var($this->avatar_path, FILTER_VALIDATE_URL)) {
                return $this->avatar_path;
            }

            $relativePath = ltrim($this->avatar_path, '/');
            if (Storage::disk('public')->exists($relativePath)) {
                return asset('storage/'.$relativePath);
            }
        }

        if (! empty($this->google_avatar_url)) {
            return $this->google_avatar_url;
        }

        return null;
    }

    protected function initials(): Attribute
    {
        return Attribute::get(function (): string {
            $parts = preg_split('/\s+/', trim((string) $this->name)) ?: [];
            $parts = array_values(array_filter($parts));

            if (count($parts) === 0) {
                return 'SP';
            }

            if (count($parts) === 1) {
                return strtoupper(mb_substr($parts[0], 0, 2));
            }

            return strtoupper(mb_substr($parts[0], 0, 1).mb_substr(end($parts), 0, 1));
        });
    }

    public function isCwa(): bool
    {
        return $this->grading_system === 'cwa';
    }

    public function isCgpa(): bool
    {
        return $this->grading_system !== 'cwa';
    }
}
