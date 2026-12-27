<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ParagraphResource;
use App\Models\Paragraph;
use App\Models\Section;
use App\Models\Story;
use App\Services\ParagraphAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ParagraphController extends ApiController
{
    private const LINKS = ['characters', 'locations', 'references'];

    public function __construct(private ParagraphAiService $paragraphAi) {}

    public function index(Section $section): AnonymousResourceCollection
    {
        $this->authorize('view', $section->chapter->story);

        return ParagraphResource::collection($section->paragraphs()->with(self::LINKS)->get());
    }

    public function store(Request $request, Section $section): JsonResponse
    {
        $story = $section->chapter->story;
        $this->authorize('update', $story);

        $validated = $request->validate([
            'content' => ['required', 'string'],
            'analyze' => ['sometimes', 'boolean'],
            ...$this->linkRules($story),
        ]);

        $maxOrder = $section->paragraphs()->max('order') ?? -1;

        $paragraph = $section->paragraphs()->create([
            'content' => $validated['content'],
            'order' => $maxOrder + 1,
        ]);

        $this->applyLinks($paragraph, $validated, $request->boolean('analyze'));

        return (new ParagraphResource($paragraph->load(self::LINKS)))->response()->setStatusCode(201);
    }

    public function show(Paragraph $paragraph): ParagraphResource
    {
        $this->authorize('view', $paragraph->section->chapter->story);

        return new ParagraphResource($paragraph->load(self::LINKS));
    }

    public function update(Request $request, Paragraph $paragraph): ParagraphResource|JsonResponse
    {
        $story = $paragraph->section->chapter->story;
        $this->authorize('update', $story);

        if ($stale = $this->staleResponse($request, $paragraph, ParagraphResource::class)) {
            return $stale;
        }

        $validated = $request->validate([
            'content' => ['sometimes', 'required', 'string'],
            'analyze' => ['sometimes', 'boolean'],
            ...$this->linkRules($story),
        ]);

        if (isset($validated['content'])) {
            $paragraph->update(['content' => $validated['content']]);
        }

        $this->applyLinks($paragraph, $validated, $request->boolean('analyze'));

        return new ParagraphResource($paragraph->fresh(self::LINKS));
    }

    public function destroy(Paragraph $paragraph): JsonResponse
    {
        $this->authorize('delete', $paragraph->section->chapter->story);

        $section = $paragraph->section;
        $paragraph->delete();
        $section->normalizeParagraphOrder();

        return $this->emptyResponse();
    }

    public function mergeWithPrevious(Paragraph $paragraph): ParagraphResource|JsonResponse
    {
        $this->authorize('update', $paragraph->section->chapter->story);

        $section = $paragraph->section;

        $previous = $section->paragraphs()
            ->where('order', '<', $paragraph->order)
            ->reorder('order', 'desc')
            ->first();

        if (! $previous) {
            return response()->json(['message' => 'No previous paragraph to merge with.'], 422);
        }

        $previous->update(['content' => $previous->content.'<br><br>'.$paragraph->content]);
        $paragraph->delete();
        $section->normalizeParagraphOrder();

        $this->paragraphAi->analyze($previous->refresh());

        return new ParagraphResource($previous->fresh(self::LINKS));
    }

    /**
     * Re-run character/location/reference detection for the paragraph.
     */
    public function analyze(Paragraph $paragraph): ParagraphResource
    {
        $this->authorize('update', $paragraph->section->chapter->story);

        $this->paragraphAi->analyze(
            $paragraph,
            $paragraph->characters()->pluck('characters.id')->all(),
            $paragraph->locations()->pluck('locations.id')->all(),
            $paragraph->references()->pluck('references.id')->all(),
        );

        return new ParagraphResource($paragraph->fresh(self::LINKS));
    }

    public function aiSuggestions(Paragraph $paragraph): JsonResponse
    {
        $story = $paragraph->section->chapter->story;
        $this->authorize('update', $story);

        if (! $story->grammar_prompt) {
            return response()->json([
                'error' => 'No grammar prompt set for this story. Set grammar_prompt on the story first.',
            ], 400);
        }

        if (! config('services.anthropic.api_key')) {
            return response()->json(['error' => 'Anthropic API key not configured.'], 400);
        }

        return response()->json($this->paragraphAi->grammarSuggestions($paragraph, $story->grammar_prompt));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function linkRules(Story $story): array
    {
        return [
            'characters' => ['sometimes', 'nullable', 'array'],
            'characters.*' => ['integer', $this->storyOwnedId('characters', $story)],
            'locations' => ['sometimes', 'nullable', 'array'],
            'locations.*' => ['integer', $this->storyOwnedId('locations', $story)],
            'references' => ['sometimes', 'nullable', 'array'],
            'references.*' => ['integer', $this->storyOwnedId('references', $story)],
        ];
    }

    /**
     * Sync entity links. With `analyze`, AI detection runs and takes precedence.
     *
     * @param  array<string, mixed>  $validated
     */
    private function applyLinks(Paragraph $paragraph, array $validated, bool $analyze): void
    {
        if ($analyze) {
            $this->paragraphAi->analyze(
                $paragraph,
                $validated['characters'] ?? $paragraph->characters()->pluck('characters.id')->all(),
                $validated['locations'] ?? $paragraph->locations()->pluck('locations.id')->all(),
                $validated['references'] ?? $paragraph->references()->pluck('references.id')->all(),
            );

            return;
        }

        $changed = false;

        foreach (self::LINKS as $relation) {
            if (array_key_exists($relation, $validated)) {
                $paragraph->{$relation}()->sync($validated[$relation] ?? []);
                $changed = true;
            }
        }

        if ($changed) {
            $paragraph->touch();
        }
    }
}
