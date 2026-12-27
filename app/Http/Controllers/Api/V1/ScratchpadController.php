<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ParagraphResource;
use App\Http\Resources\ScratchpadResource;
use App\Models\Scratchpad;
use App\Models\Section;
use App\Models\Story;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class ScratchpadController extends ApiController
{
    public function index(Story $story): AnonymousResourceCollection
    {
        $this->authorize('view', $story);

        return ScratchpadResource::collection($story->scratchpads()->get());
    }

    public function store(Request $request, Story $story): JsonResponse
    {
        $this->authorize('update', $story);

        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:255'],
            'content' => ['required', 'string'],
        ]);

        $maxOrder = $story->scratchpads()->max('order') ?? -1;

        $scratchpad = $story->scratchpads()->create([...$validated, 'order' => $maxOrder + 1]);

        return (new ScratchpadResource($scratchpad))->response()->setStatusCode(201);
    }

    public function show(Scratchpad $scratchpad): ScratchpadResource
    {
        $this->authorize('view', $scratchpad->story);

        return new ScratchpadResource($scratchpad);
    }

    public function update(Request $request, Scratchpad $scratchpad): ScratchpadResource|JsonResponse
    {
        $this->authorize('update', $scratchpad->story);

        if ($stale = $this->staleResponse($request, $scratchpad, ScratchpadResource::class)) {
            return $stale;
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'content' => ['sometimes', 'required', 'string'],
        ]);

        $scratchpad->update($validated);

        return new ScratchpadResource($scratchpad->fresh());
    }

    public function destroy(Scratchpad $scratchpad): JsonResponse
    {
        $this->authorize('delete', $scratchpad->story);

        $scratchpad->delete();

        return $this->emptyResponse();
    }

    /**
     * Turn a scratchpad into a paragraph at the end of a section of the same story.
     */
    public function moveToSection(Request $request, Scratchpad $scratchpad): JsonResponse
    {
        $story = $scratchpad->story;
        $this->authorize('update', $story);

        $validated = $request->validate([
            'section_id' => [
                'required',
                'integer',
                Rule::exists('sections', 'id')
                    ->whereNull('deleted_at')
                    ->whereIn('chapter_id', $story->chapters()->select('id')),
            ],
        ]);

        $section = Section::findOrFail($validated['section_id']);

        $maxOrder = $section->paragraphs()->max('order') ?? -1;

        $paragraph = $section->paragraphs()->create([
            'content' => $scratchpad->content,
            'order' => $maxOrder + 1,
        ]);

        $scratchpad->delete();

        return (new ParagraphResource($paragraph->load(['characters', 'locations', 'references'])))
            ->response()
            ->setStatusCode(201);
    }
}
