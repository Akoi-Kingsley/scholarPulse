<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'discussion_id',
    'user_id',
    'body',
    'upvotes',
    'is_verified_solution',
])]
class DiscussionReply extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'upvotes' => 'integer',
            'is_verified_solution' => 'boolean',
        ];
    }

    public function discussion(): BelongsTo
    {
        return $this->belongsTo(Discussion::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
