<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Story extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'user_id',
        'title',
        'description',
        'order',
        'word_count',
        'grammar_prompt',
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
        static::deleting(function (Story $story): void {
            if ($story->isForceDeleting()) {
                return;
            }

            $chapterIds = $story->chapters()->pluck('id');
            $sectionIds = Section::whereIn('chapter_id', $chapterIds)->pluck('id');

            Paragraph::whereIn('section_id', $sectionIds)->delete();
            Section::whereIn('id', $sectionIds)->delete();
            Chapter::whereIn('id', $chapterIds)->delete();
            $story->scratchpads()->delete();
            $story->characters()->delete();
            $story->locations()->delete();
            $story->references()->delete();
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function chapters(): HasMany
    {
        return $this->hasMany(Chapter::class)->orderBy('order');
    }

    public function scratchpads(): HasMany
    {
        return $this->hasMany(Scratchpad::class)->orderBy('order');
    }

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    public function characters(): HasMany
    {
        return $this->hasMany(Character::class);
    }

    public function references(): HasMany
    {
        return $this->hasMany(Reference::class);
    }

    public function updateWordCount(): void
    {
        $this->word_count = $this->chapters()->sum('word_count');
        $this->saveQuietly();
    }
}
