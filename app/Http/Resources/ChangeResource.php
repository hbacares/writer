<?php

namespace App\Http\Resources;

use App\Models\Change;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Change
 */
class ChangeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'story_id' => $this->story_id,
            'action' => $this->action,
            'summary' => $this->summary,
            'affected_rows' => count($this->entries),
            'undone' => $this->undone_at !== null,
            'undone_at' => $this->undone_at,
            'created_at' => $this->created_at,
        ];
    }
}
