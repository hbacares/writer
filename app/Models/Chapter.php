<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Chapter extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'story_id',
        'title',
        'description',
        'order',
        'word_count',
    ];

    protected function casts(): array
    {
        return [
            'order' => 'integer',
            'word_count' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(function (Chapter $chapter): void {
            if ($chapter->isForceDeleting()) {
                return;
            }

            $sectionIds = $chapter->sections()->pluck('id');

            Paragraph::whereIn('section_id', $sectionIds)->delete();
            Section::whereIn('id', $sectionIds)->delete();
        });
    }

    public function story(): BelongsTo
    {
        return $this->belongsTo(Story::class);
    }

    public function sections(): HasMany
    {
        return $this->hasMany(Section::class)->orderBy('order');
    }

    public function updateWordCount(): void
    {
        $this->word_count = $this->sections()->sum('word_count');
        $this->saveQuietly();

        $this->story->updateWordCount();
    }
}
