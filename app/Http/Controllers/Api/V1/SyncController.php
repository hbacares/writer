<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ChapterResource;
use App\Http\Resources\CharacterResource;
use App\Http\Resources\LocationResource;
use App\Http\Resources\ParagraphResource;
use App\Http\Resources\ReferenceResource;
use App\Http\Resources\ScratchpadResource;
use App\Http\Resources\SectionResource;
use App\Http\Resources\StoryResource;
use App\Models\Chapter;
use App\Models\Character;
use App\Models\Location;
use App\Models\Paragraph;
use App\Models\Reference;
use App\Models\Scratchpad;
use App\Models\Section;
use App\Models\Story;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class SyncController extends ApiController
{
    /**
     * Flat list of everything that changed since a point in time, soft-deleted rows included.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'since' => ['nullable', 'date'],
            'story_ids' => ['nullable', 'array'],
            'story_ids.*' => ['integer'],
        ]);

        $serverTime = now();
        $since = isset($validated['since']) ? Carbon::parse($validated['since']) : null;

        $storyIds = Story::withTrashed()
            ->where('user_id', $request->user()->id)
            ->when($validated['story_ids'] ?? null, fn (Builder $query, array $ids) => $query->whereIn('id', $ids))
            ->pluck('id');

        $chapterIds = Chapter::withTrashed()->whereIn('story_id', $storyIds)->select('id');
        $sectionIds = Section::withTrashed()->whereIn('chapter_id', $chapterIds)->select('id');

        $changed = function (Builder $query) use ($since): Builder {
            return $since
                ? $query->where('updated_at', '>=', $since)->orderBy('updated_at')
                : $query->whereNull('deleted_at');
        };

        $storyKey = fn (Builder $query) => $query->whereIn('story_id', $storyIds);

        return response()->json([
            'server_time' => $serverTime->toIso8601String(),
            'data' => [
                'stories' => StoryResource::collection(
                    $changed(Story::withTrashed()->whereIn('id', $storyIds))->get()
                )->resolve(),
                'chapters' => ChapterResource::collection(
                    $changed($storyKey(Chapter::withTrashed()))->get()
                )->resolve(),
                'sections' => SectionResource::collection(
                    $changed(Section::withTrashed()->whereIn('chapter_id', $chapterIds))->get()
                )->resolve(),
                'paragraphs' => ParagraphResource::collection(
                    $changed(Paragraph::withTrashed()->whereIn('section_id', $sectionIds))
                        ->with(['characters', 'locations', 'references'])
                        ->get()
                )->resolve(),
                'scratchpads' => ScratchpadResource::collection(
                    $changed($storyKey(Scratchpad::withTrashed()))->get()
                )->resolve(),
                'characters' => CharacterResource::collection(
                    $changed($storyKey(Character::withTrashed()))->get()
                )->resolve(),
                'locations' => LocationResource::collection(
                    $changed($storyKey(Location::withTrashed()))->get()
                )->resolve(),
                'references' => ReferenceResource::collection(
                    $changed($storyKey(Reference::withTrashed()))->get()
                )->resolve(),
            ],
        ]);
    }
}
