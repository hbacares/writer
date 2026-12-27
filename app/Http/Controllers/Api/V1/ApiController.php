<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Story;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

abstract class ApiController extends Controller
{
    /**
     * Return a 409 response when the client edited a stale copy.
     *
     * Clients opt in by sending `base_updated_at`, the `updated_at` they last saw.
     *
     * @param  class-string<JsonResource>  $resource
     */
    protected function staleResponse(Request $request, Model $model, string $resource): ?JsonResponse
    {
        $request->validate(['base_updated_at' => ['nullable', 'date']]);

        $base = $request->input('base_updated_at');

        if ($base === null || ! $model->updated_at->gt(Carbon::parse($base))) {
            return null;
        }

        return response()->json([
            'message' => 'The resource was changed on the server after the version you edited.',
            'data' => (new $resource($model))->resolve(),
        ], 409);
    }

    protected function emptyResponse(): JsonResponse
    {
        return response()->json(null, 204);
    }

    /**
     * Validation rule: an id of a live (not soft-deleted) row of $table belonging to the story.
     */
    protected function storyOwnedId(string $table, Story $story): Exists
    {
        return Rule::exists($table, 'id')->where('story_id', $story->id)->whereNull('deleted_at');
    }
}
