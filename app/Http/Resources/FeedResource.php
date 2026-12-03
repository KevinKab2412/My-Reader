<?php

namespace App\Http\Resources;

use App\Models\Feed;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Feed
 */
class FeedResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'url' => $this->url,
            'site_url' => $this->site_url,
            'is_youtube' => $this->is_youtube,
            'last_fetched_at' => $this->last_fetched_at?->toIso8601String(),
            'last_error' => $this->last_error,
            'unprocessed_count' => $this->whenCounted('unprocessedItems'),
        ];
    }
}
