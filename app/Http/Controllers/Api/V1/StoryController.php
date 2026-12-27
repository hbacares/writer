<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\StoryController as WebStoryController;
use App\Http\Resources\ChapterResource;
use App\Http\Resources\StoryResource;
use App\Models\Story;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class StoryController extends ApiController
{
    private const TREE = [
        'chapters.sections.paragraphs.characters',
        'chapters.sections.paragraphs.locations',
        'chapters.sections.paragraphs.references',
    ];

    public function index(Request $request): AnonymousResourceCollection
    {
        $query = $request->user()->stories();

        if ($request->query('include') === 'tree') {
            $query->with(self::TREE);
        }

        return StoryResource::collection($query->get());
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'grammar_prompt' => ['nullable', 'string'],
        ]);

        $maxOrder = $request->user()->stories()->max('order') ?? -1;

        $story = $request->user()->stories()->create([...$validated, 'order' => $maxOrder + 1]);

        return (new StoryResource($story))->response()->setStatusCode(201);
    }

    public function show(Request $request, Story $story): StoryResource
    {
        $this->authorize('view', $story);

        if ($request->query('include') === 'tree') {
            $story->load(self::TREE);
        }

        return new StoryResource($story);
    }

    public function update(Request $request, Story $story): StoryResource|JsonResponse
    {
        $this->authorize('update', $story);

        if ($stale = $this->staleResponse($request, $story, StoryResource::class)) {
            return $stale;
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'grammar_prompt' => ['sometimes', 'nullable', 'string'],
        ]);

        $story->update($validated);

        return new StoryResource($story->fresh());
    }

    public function destroy(Story $story): JsonResponse
    {
        $this->authorize('delete', $story);

        $story->delete();

        return $this->emptyResponse();
    }

    public function reorderChapters(Request $request, Story $story): AnonymousResourceCollection
    {
        $this->authorize('update', $story);

        $validated = $request->validate([
            'chapters' => ['required', 'array'],
            'chapters.*' => ['required', 'integer', Rule::exists('chapters', 'id')->where('story_id', $story->id)->whereNull('deleted_at')],
        ]);

        foreach ($validated['chapters'] as $order => $chapterId) {
            $story->chapters()->where('id', $chapterId)->update(['order' => $order]);
        }

        return ChapterResource::collection($story->chapters()->get());
    }

    public function exportPdf(Story $story): Response
    {
        return app(WebStoryController::class)->exportPdf($story);
    }

    public function exportDocx(Story $story): Response
    {
        return app(WebStoryController::class)->exportDocx($story);
    }
}
