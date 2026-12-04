<?php

namespace App\Http\Resources;

use App\Models\Note;
use App\Models\NoteReference;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Note */
class LiteratureNoteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'created_at' => $this->created_at?->toIso8601String(),
            'item' => $this->whenLoaded('item', fn () => [
                'id' => $this->item->id,
                'title' => $this->item->title ?? $this->item->url,
            ]),
            'references' => $this->whenLoaded('references', fn () => $this->references->map(fn (NoteReference $reference): array => [
                'id' => $reference->id,
                'highlight_id' => $reference->highlight_id,
                'quote' => $reference->quote,
                'position' => $reference->position,
                'source_title' => $reference->source_title,
                'source_url' => $reference->source_url,
                'point' => $reference->point,
                'context' => $reference->context,
                'response' => $reference->response,
            ])),
            'developed_notes' => $this->whenLoaded('developedNotes', fn () => $this->developedNotes->map(fn (Note $note): array => [
                'id' => $note->id,
                'title' => $note->title ?? 'Untitled draft',
            ])),
        ];
    }
}
