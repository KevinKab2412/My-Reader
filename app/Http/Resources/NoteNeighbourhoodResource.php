<?php

namespace App\Http\Resources;

use App\Enums\NoteRelation;
use App\Models\Note;
use App\Models\NoteLink;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/**
 * The notes around a note: the note it goes under, the notes before and after it in its line of
 * thought (a next link reads "this note comes after that one"), the notes
 * under and beside it, the connections it makes, and the notes that link to it.
 *
 * @mixin Note
 */
class NoteNeighbourhoodResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->loadMissing(['outgoingLinks.to', 'incomingLinks.from']);

        /** @var Collection<int, NoteLink> $outgoing */
        $outgoing = $this->outgoingLinks;
        /** @var Collection<int, NoteLink> $incoming */
        $incoming = $this->incomingLinks;

        $out = fn (NoteRelation $relation): Collection => $outgoing->where('relation', $relation)->values();
        $in = fn (NoteRelation $relation): Collection => $incoming->where('relation', $relation)->values();

        return [
            'trail' => $this->trail(),
            'up' => $out(NoteRelation::Up)->map($this->towards(...))->first(),
            'prev' => $out(NoteRelation::Next)->map($this->towards(...))->first(),
            'next' => $in(NoteRelation::Next)->map($this->awayFrom(...))->first(),
            'down' => $in(NoteRelation::Up)->map($this->awayFrom(...))->all(),
            'same' => $out(NoteRelation::Same)->map($this->towards(...))
                ->concat($in(NoteRelation::Same)->map($this->awayFrom(...)))
                ->all(),
            'connections' => $outgoing->filter(fn (NoteLink $link): bool => $link->relation->isConnection())
                ->values()->map($this->towards(...))->all(),
            'linkedFrom' => $incoming->filter(fn (NoteLink $link): bool => $link->relation->isConnection())
                ->values()->map($this->awayFrom(...))->all(),
        ];
    }

    /**
     * @return array{link_id: int, relation: string, reason: string|null, note: array{id: int, title: string}}
     */
    private function towards(NoteLink $link): array
    {
        return $this->entry($link, $link->to);
    }

    /**
     * @return array{link_id: int, relation: string, reason: string|null, note: array{id: int, title: string}}
     */
    private function awayFrom(NoteLink $link): array
    {
        return $this->entry($link, $link->from);
    }

    /**
     * @return array{link_id: int, relation: string, reason: string|null, note: array{id: int, title: string}}
     */
    private function entry(NoteLink $link, Note $note): array
    {
        return [
            'link_id' => $link->id,
            'relation' => $link->relation->value,
            'reason' => $link->reason,
            'note' => self::brief($note),
        ];
    }

    /**
     * The notes above this one, broadest first, following up links.
     *
     * @return list<array{id: int, title: string}>
     */
    private function trail(): array
    {
        $trail = [];
        $seen = [$this->id];
        $current = $this->resource;

        while (count($trail) < 10) {
            $up = NoteLink::query()
                ->with('to')
                ->where('from_note_id', $current->id)
                ->where('relation', NoteRelation::Up)
                ->first();

            if ($up === null || in_array($up->to_note_id, $seen, true)) {
                break;
            }

            $seen[] = $up->to_note_id;
            $current = $up->to;
            array_unshift($trail, self::brief($current));
        }

        return $trail;
    }

    /**
     * @return array{id: int, title: string}
     */
    public static function brief(Note $note): array
    {
        return ['id' => $note->id, 'title' => $note->title ?? 'Untitled draft'];
    }
}
