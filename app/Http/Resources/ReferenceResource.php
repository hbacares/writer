<?php

namespace App\Http\Resources;

use App\Models\Reference;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Reference
 */
class ReferenceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'story_id' => $this->story_id,
            'title' => $this->title,
            'content' => $this->content,
            'url' => $this->url,
            'image_url' => $this->image ? Storage::disk('public')->url($this->image) : null,
            'status' => $this->status,
            'paragraph_ids' => $this->whenLoaded('paragraphs', fn () => $this->paragraphs->pluck('id')->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
