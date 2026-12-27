<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One recorded edit to a story, stored as per-row before/after diffs so it can be undone and redone.
 *
 * @property array<int, array{table: string, id: int, before: array<string, mixed>|null, after: array<string, mixed>}> $entries
 */
class Change extends Model
{
    protected $fillable = ['story_id', 'user_id', 'action', 'summary', 'entries', 'undone_at'];

    protected function casts(): array
    {
        return [
            'entries' => 'array',
            'undone_at' => 'datetime',
        ];
    }

    public function story(): BelongsTo
    {
        return $this->belongsTo(Story::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
