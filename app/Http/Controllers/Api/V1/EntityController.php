<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\CharacterResource;
use App\Http\Resources\LocationResource;
use App\Http\Resources\ReferenceResource;
use App\Models\Character;
use App\Models\Location;
use App\Models\Reference;
use App\Models\Story;
use App\Services\EntityConversionService;
use App\Services\EntityUsage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One controller for characters, locations and references: they share the same
 * lifecycle and differ only in model, resource and the name of the title field.
 * The route's `entity` default (character|location|reference) selects the type.
 */
class EntityController extends ApiController
{
    private const TYPES = [
        'character' => [Character::class, CharacterResource::class, 'name', 'description'],
        'location' => [Location::class, LocationResource::class, 'name', 'description'],
        'reference' => [Reference::class, ReferenceResource::class, 'title', 'content'],
    ];

    public function index(Request $request, Story $story, string $entity): AnonymousResourceCollection
    {
        $this->authorize('view', $story);

        [$model, $resource] = self::TYPES[$entity];

        $request->validate(['status' => ['nullable', 'in:confirmed,ai_created,rejected']]);

        $items = $model::where('story_id', $story->id)
            ->when($request->query('status'), fn ($query, $status) => $query->where('status', $status))
            ->orderBy('id')
            ->get();

        return $resource::collection($items);
    }

    public function store(Request $request, Story $story, string $entity): JsonResponse
    {
        $this->authorize('update', $story);

        [$model, $resource] = self::TYPES[$entity];

        $validated = $request->validate($this->rules($entity, creating: true));

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store($entity.'s', 'public');
        }

        $item = $model::create([...$validated, 'story_id' => $story->id])->refresh();

        return (new $resource($item))->response()->setStatusCode(201);
    }

    public function show(int $id, string $entity): JsonResource
    {
        [, $resource] = self::TYPES[$entity];

        $item = $this->find($entity, $id, 'view');
        $item->load('paragraphs');

        return new $resource($item);
    }

    /**
     * Every paragraph this item is linked to, in reading order.
     */
    public function usage(int $id, string $entity): JsonResponse
    {
        $item = $this->find($entity, $id, 'view');

        return response()->json(['data' => app(EntityUsage::class)->for($item)]);
    }

    public function update(Request $request, int $id, string $entity): JsonResource|JsonResponse
    {
        [, $resource] = self::TYPES[$entity];

        $item = $this->find($entity, $id, 'update');

        if ($stale = $this->staleResponse($request, $item, $resource)) {
            return $stale;
        }

        $validated = $request->validate($this->rules($entity, creating: false));

        if ($request->hasFile('image')) {
            $validated['image'] = $request->file('image')->store($entity.'s', 'public');
        } elseif ($request->boolean('remove_image')) {
            $validated['image'] = null;
        }

        $item->update($validated);

        return new $resource($item->fresh());
    }

    public function destroy(int $id, string $entity): JsonResponse
    {
        $item = $this->find($entity, $id, 'delete');

        $item->delete();

        return $this->emptyResponse();
    }

    public function confirm(int $id, string $entity): JsonResource
    {
        return $this->setStatus($entity, $id, 'confirmed');
    }

    public function reject(int $id, string $entity): JsonResource
    {
        return $this->setStatus($entity, $id, 'rejected');
    }

    /**
     * Convert to another entity type. The new row gets a new id; paragraph links move across.
     */
    public function convert(int $id, string $target, string $entity, EntityConversionService $converter): JsonResponse
    {
        $item = $this->find($entity, $id, 'update');

        $method = 'convert'.ucfirst($entity).'To'.ucfirst($target);

        abort_unless($target !== $entity && isset(self::TYPES[$target]) && method_exists($converter, $method), 404);

        $converted = $converter->{$method}($item);
        $resource = self::TYPES[$target][1];

        return response()->json([
            'data' => (new $resource($converted->load('paragraphs')))->resolve(),
            'replaced' => ['type' => $entity, 'id' => $id],
        ], 201);
    }

    private function setStatus(string $entity, int $id, string $status): JsonResource
    {
        [, $resource] = self::TYPES[$entity];

        $item = $this->find($entity, $id, 'update');
        $item->update(['status' => $status]);

        return new $resource($item->fresh());
    }

    private function find(string $entity, int $id, string $ability): Model
    {
        [$model] = self::TYPES[$entity];

        $item = $model::findOrFail($id);
        $this->authorize($ability, $item->story);

        return $item;
    }

    /**
     * @return array<string, array<int, string>>
     */
    private function rules(string $entity, bool $creating): array
    {
        [, , $titleField, $bodyField] = self::TYPES[$entity];

        $required = $creating ? ['required'] : ['sometimes', 'required'];

        $rules = [
            $titleField => [...$required, 'string', 'max:255'],
            $bodyField => ['sometimes', 'nullable', 'string'],
            'image' => ['nullable', 'image', 'max:2048'],
            'status' => ['sometimes', 'in:confirmed,ai_created,rejected'],
        ];

        if ($entity === 'reference') {
            $rules['url'] = ['sometimes', 'nullable', 'url'];
        }

        return $rules;
    }
}
