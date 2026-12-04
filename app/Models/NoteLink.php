<?php

namespace App\Models;

use App\Enums\NoteRelation;
use Database\Factories\NoteLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A link from one note to another, read as "from <relation> to": this note supports that one,
 * goes under it (up), or comes after it (next).
 *
 * @property int $id
 * @property int $from_note_id
 * @property int $to_note_id
 * @property NoteRelation $relation
 * @property string|null $reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['from_note_id', 'to_note_id', 'relation', 'reason'])]
class NoteLink extends Model
{
    /** @use HasFactory<NoteLinkFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'relation' => NoteRelation::class,
        ];
    }

    /**
     * @return BelongsTo<Note, $this>
     */
    public function from(): BelongsTo
    {
        return $this->belongsTo(Note::class, 'from_note_id');
    }

    /**
     * @return BelongsTo<Note, $this>
     */
    public function to(): BelongsTo
    {
        return $this->belongsTo(Note::class, 'to_note_id');
    }
}
