<?php

namespace App\Models;

use Database\Factories\IndexEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A way into the slip-box: a keyword pointing at a note where a line of thought begins. Each
 * keyword points at three notes at most, so the Index stays a few entry points and not a catalogue.
 *
 * @property int $id
 * @property int $user_id
 * @property int $note_id
 * @property string $keyword
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['note_id', 'keyword'])]
class IndexEntry extends Model
{
    /** @use HasFactory<IndexEntryFactory> */
    use HasFactory;

    /**
     * The most notes one keyword may point at.
     */
    public const int MaxNotesPerKeyword = 3;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Note, $this>
     */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }
}
