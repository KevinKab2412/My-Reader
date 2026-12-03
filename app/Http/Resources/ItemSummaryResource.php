<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Item
 */
class ItemSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'kind' => $this->kind,
            'location' => $this->location,
            'fetch_status' => $this->fetch_status,
            'fetch_error' => $this->fetch_error,
            'title' => $this->title ?? $this->url,
            'excerpt' => $this->excerpt,
            'author' => $this->author,
            'source' => $this->site_name ?? parse_url($this->url, PHP_URL_HOST),
            'thumbnail_url' => $this->thumbnail_url,
            'published_at' => $this->published_at?->toIso8601String(),
            'saved_at' => $this->created_at?->toIso8601String(),
            'word_count' => $this->word_count,
            'feed_id' => $this->feed_id,
        ];
    }
}
