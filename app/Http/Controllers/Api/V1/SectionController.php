<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ParagraphResource;
use App\Http\Resources\SectionResource;
use App\Models\Chapter;
use App\Models\Section;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

class SectionController extends ApiController
{
    public function index(Chapter $chapter): AnonymousResourceCollection
    {
        $this->authorize('view', $chapter->story);

        return SectionResource::collection($chapter->sections()->get());
    }

    public function store(Request $request, Chapter $chapter): JsonResponse
    {
        $this->authorize('update', $chapter->story);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
        ]);

        $maxOrder = $chapter->sections()->max('order') ?? -1;

        $section = $chapter->sections()->create([...$validated, 'order' => $maxOrder + 1]);

        return (new SectionResource($section))->response()->setStatusCode(201);
    }

    public function show(Section $section): SectionResource
    {
        $this->authorize('view', $section->chapter->story);

        $section->load(['paragraphs.characters', 'paragraphs.locations', 'paragraphs.references']);

        return new SectionResource($section);
    }

    public function update(Request $request, Section $section): SectionResource|JsonResponse
    {
        $this->authorize('update', $section->chapter->story);

        if ($stale = $this->staleResponse($request, $section, SectionResource::class)) {
            return $stale;
        }

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
        ]);

        $section->update($validated);

        return new SectionResource($section->fresh());
    }

    public function destroy(Section $section): JsonResponse
    {
        $this->authorize('delete', $section->chapter->story);

        $section->delete();

        return $this->emptyResponse();
    }

    public function reorderParagraphs(Request $request, Section $section): AnonymousResourceCollection
    {
        $this->authorize('update', $section->chapter->story);

        $validated = $request->validate([
            'paragraphs' => ['required', 'array'],
            'paragraphs.*' => ['required', 'integer', Rule::exists('paragraphs', 'id')->where('section_id', $section->id)->whereNull('deleted_at')],
        ]);

        foreach ($validated['paragraphs'] as $order => $paragraphId) {
            $section->paragraphs()->where('id', $paragraphId)->update(['order' => $order]);
        }

        $section->normalizeParagraphOrder();

        return ParagraphResource::collection(
            $section->paragraphs()->with(['characters', 'locations', 'references'])->get()
        );
    }
}
