<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A passage a note draws on. The quote is kept here, beside the note, and never copied into the
 * note's own words; it outlives the highlight it came from.
 *
 * @property int $id
 * @property int $note_id
 * @property int|null $highlight_id
 * @property int|null $item_id
 * @property string $quote
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['highlight_id', 'item_id', 'quote'])]
class NoteReference extends Model
{
    /**
     * @return BelongsTo<Note, $this>
     */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    /**
     * @return BelongsTo<Highlight, $this>
     */
    public function highlight(): BelongsTo
    {
        return $this->belongsTo(Highlight::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
