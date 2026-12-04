<?php

namespace App\Http\Resources;

use App\Models\Highlight;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Highlight
 */
class HighlightResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'quote' => $this->quote,
            'prefix' => $this->prefix,
            'suffix' => $this->suffix,
            'position' => $this->position,
            'note' => $this->note,
            'developed_into' => $this->whenLoaded('developedInto', fn () => $this->developedInto ? NoteNeighbourhoodResource::brief($this->developedInto) : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
