<?php

namespace App\Models;

use App\Enums\ThreadKind;
use Database\Factories\NoteThreadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A conversation in a note's margin, anchored to the passage it is about. The margin's words live
 * here and never in the note itself.
 *
 * @property int $id
 * @property int $note_id
 * @property ThreadKind $kind
 * @property string $quote
 * @property string|null $prefix
 * @property string|null $suffix
 * @property int $position
 * @property Carbon|null $resolved_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['kind', 'quote', 'prefix', 'suffix', 'position', 'resolved_at'])]
class NoteThread extends Model
{
    /** @use HasFactory<NoteThreadFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ThreadKind::class,
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Note, $this>
     */
    public function note(): BelongsTo
    {
        return $this->belongsTo(Note::class);
    }

    /**
     * @return HasMany<NoteThreadMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(NoteThreadMessage::class)->orderBy('id');
    }
}
