<?php

namespace App\Http\Resources;

use App\Models\Paragraph;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Paragraph
 */
class ParagraphResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'section_id' => $this->section_id,
            'content' => $this->content,
            'order' => $this->order,
            'word_count' => $this->word_count,
            'character_ids' => $this->whenLoaded('characters', fn () => $this->characters->pluck('id')->values()),
            'location_ids' => $this->whenLoaded('locations', fn () => $this->locations->pluck('id')->values()),
            'reference_ids' => $this->whenLoaded('references', fn () => $this->references->pluck('id')->values()),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'deleted_at' => $this->deleted_at,
        ];
    }
}
