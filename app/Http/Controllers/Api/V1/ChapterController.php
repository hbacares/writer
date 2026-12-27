<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ChapterResource;
use App\Http\Resources\SectionResource;
use App\Models\Chapter;
use App\Models\Story;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ChapterController extends ApiController
{
    public function index(Story $story): AnonymousResourceCollection
    {
        $this->authorize('view', $story);

        return ChapterResource::collection($story->chapters()->get());
    }

    public function store(Request $request, Story $story): JsonResponse
    {
        $this->authorize('update', $story);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
        ]);

        $maxOrder = $story->chapters()->max('order') ?? -1;

        $chapter = $story->chapters()->create([...$validated, 'order' => $maxOrder + 1]);

        return (new ChapterResource($chapter))->response()->setStatusCode(201);
    }

    public function show(Chapter $chapter): ChapterResource
    {
        $this->authorize('view', $chapter->story);

        $chapter->load('sections.paragraphs');

        return new ChapterResource($chapter);
    }

    public function update(Request $request, Chapter $chapter): ChapterResource|JsonResponse
    {
        $this->authorize('update', $chapter->story);

        if ($stale = $this->staleResponse($request, $chapter, ChapterResource::class)) {
            return $stale;
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
        ]);

        $chapter->update($validated);

        return new ChapterResource($chapter->fresh());
    }

    public function destroy(Chapter $chapter): JsonResponse
    {
        $this->authorize('delete', $chapter->story);

        $chapter->delete();

        return $this->emptyResponse();
    }

    public function reorderSections(Request $request, Chapter $chapter): AnonymousResourceCollection
    {
        $this->authorize('update', $chapter->story);

        $validated = $request->validate([
            'sections' => ['required', 'array'],
            'sections.*' => ['required', 'integer', Rule::exists('sections', 'id')->where('chapter_id', $chapter->id)->whereNull('deleted_at')],
        ]);

        foreach ($validated['sections'] as $order => $sectionId) {
            $chapter->sections()->where('id', $sectionId)->update(['order' => $order]);
        }

        return SectionResource::collection($chapter->sections()->get());
    }
}
