<?php

namespace App\Http\Resources;

use App\Models\Item;
use Illuminate\Http\Request;

/**
 * @mixin Item
 */
class ItemResource extends ItemSummaryResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'content_html' => $this->content_html,
            'has_full_content' => $this->has_full_content,
            'video_id' => $this->video_id,
            'transcript' => $this->transcript,
            'transcript_status' => $this->transcript_status,
            'note' => $this->note,
            'source_overview' => $this->source_overview,
            'feed' => $this->whenLoaded('feed', fn () => $this->feed ? ['id' => $this->feed->id, 'title' => $this->feed->title] : null),
        ];
    }
}
