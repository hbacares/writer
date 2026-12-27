<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ChangeException;
use App\Http\Resources\ChangeResource;
use App\Models\Change;
use App\Models\Story;
use App\Services\ChangeLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ChangeController extends ApiController
{
    public function __construct(private ChangeLog $changes) {}

    /**
     * Recent changes, newest first. Undone ones (available for redo) are flagged `undone`.
     */
    public function index(Story $story): AnonymousResourceCollection
    {
        $this->authorize('view', $story);

        return ChangeResource::collection(
            Change::where('story_id', $story->id)->orderByDesc('id')->get()
        );
    }

    public function undo(Request $request, Story $story): JsonResponse
    {
        $this->authorize('update', $story);

        return $this->run(fn () => $this->changes->undo($story, $request->boolean('force')));
    }

    public function redo(Request $request, Story $story): JsonResponse
    {
        $this->authorize('update', $story);

        return $this->run(fn () => $this->changes->redo($story, $request->boolean('force')));
    }

    private function run(callable $operation): JsonResponse
    {
        try {
            $change = $operation();
        } catch (ChangeException $e) {
            return response()->json(['message' => $e->getMessage(), 'conflicts' => $e->conflicts], $e->status);
        }

        return response()->json(['data' => (new ChangeResource($change->refresh()))->resolve()]);
    }
}
