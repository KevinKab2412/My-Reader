<?php

namespace App\Models;

use App\Enums\NoteType;
use Database\Factories\HighlightFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Support\Carbon;

/**
 * A highlighted passage, anchored to the item's saved content by its quote plus
 * the text immediately before and after it.
 *
 * @property int $id
 * @property int $item_id
 * @property string $quote
 * @property string $prefix
 * @property string $suffix
 * @property int $position
 * @property string|null $note
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['quote', 'prefix', 'suffix', 'position', 'note'])]
class Highlight extends Model
{
    /** @use HasFactory<HighlightFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * The latest note developed from this highlight.
     *
     * @return HasOneThrough<Note, NoteReference, $this>
     */
    public function developedInto(): HasOneThrough
    {
        return $this->hasOneThrough(Note::class, NoteReference::class, 'highlight_id', 'id', 'id', 'note_id')
            ->where('notes.type', NoteType::Atomic)
            ->latest('note_references.id');
    }
}
