<?php

namespace App\Actions;

use App\Enums\NoteRelation;
use App\Models\Note;
use App\Models\NoteLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Links one note to another. A note goes under at most one note and continues at most one line
 * of thought, so a new up or next replaces the old one; same-level links are kept one per pair.
 */
class LinkNotes
{
    /**
     * @throws ValidationException when the link would put a note under itself
     */
    public function handle(Note $from, Note $to, NoteRelation $relation, ?string $reason): NoteLink
    {
        $reason = filled($reason) ? trim($reason) : null;

        if ($relation === NoteRelation::Up && $this->isBelow($to, $from)) {
            throw ValidationException::withMessages([
                'relation' => 'That note already sits under this one, so this one can\'t go under it.',
            ]);
        }

        return DB::transaction(function () use ($from, $to, $relation, $reason): NoteLink {
            if ($relation === NoteRelation::Up) {
                $from->outgoingLinks()->where('relation', NoteRelation::Up)->delete();
            }

            if ($relation === NoteRelation::Next) {
                $from->outgoingLinks()->where('relation', NoteRelation::Next)->delete();
                NoteLink::query()->where('to_note_id', $to->id)->where('relation', NoteRelation::Next)->delete();
            }

            if ($relation === NoteRelation::Same) {
                $from->incomingLinks()->where('from_note_id', $to->id)->where('relation', NoteRelation::Same)->delete();
            }

            return NoteLink::query()->updateOrCreate(
                ['from_note_id' => $from->id, 'to_note_id' => $to->id, 'relation' => $relation],
                ['reason' => $reason],
            );
        });
    }

    /**
     * Whether $note sits somewhere under $ancestor, following up links.
     */
    private function isBelow(Note $note, Note $ancestor): bool
    {
        $seen = [];
        $current = $note->id;

        while ($current !== null && ! in_array($current, $seen, true)) {
            if ($current === $ancestor->id) {
                return true;
            }

            $seen[] = $current;
            $current = NoteLink::query()
                ->where('from_note_id', $current)
                ->where('relation', NoteRelation::Up)
                ->value('to_note_id');
        }

        return false;
    }
}
