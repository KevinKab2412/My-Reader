<?php

namespace App\Models;

use App\Enums\NoteType;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A note in the slip-box. A fleeting note is a quick capture waiting in the Inbox; once developed
 * it becomes a note, with the original capture kept beside it.
 *
 * @property int $id
 * @property int $user_id
 * @property NoteType $type
 * @property string|null $title
 * @property string|null $body
 * @property string|null $capture
 * @property int|null $item_id
 * @property Carbon|null $filed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['type', 'title', 'body', 'capture', 'item_id', 'filed_at'])]
class Note extends Model
{
    /**
     * The sections a new note starts with: the idea in my own words, then why I believe it.
     */
    public const string Template = "## Idea\n\n## Reasoning\n";

    /** @use HasFactory<NoteFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => NoteType::class,
            'filed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The item I was reading when I wrote this.
     *
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * Links this note makes to others.
     *
     * @return HasMany<NoteLink, $this>
     */
    public function outgoingLinks(): HasMany
    {
        return $this->hasMany(NoteLink::class, 'from_note_id');
    }

    /**
     * Links other notes make to this one.
     *
     * @return HasMany<NoteLink, $this>
     */
    public function incomingLinks(): HasMany
    {
        return $this->hasMany(NoteLink::class, 'to_note_id');
    }

    /**
     * The text written under the note's "Idea" heading, as plain words.
     */
    public function ideaText(): string
    {
        if (! preg_match('/^##\s+Idea\s*$(.*?)(?=^##\s|\z)/ims', (string) $this->body, $matches)) {
            return '';
        }

        return trim(Str::of($matches[1])->stripTags()->replaceMatches('/[*_`>#\[\]]/', '')->squish()->toString());
    }

    /**
     * Whether the note sits next to another note: under it, after it, beside it, or connected to it.
     */
    public function isPlaced(): bool
    {
        return $this->outgoingLinks()->exists() || $this->incomingLinks()->exists();
    }

    /**
     * What the note still needs before it can be filed in the slip-box: a title, an idea and a
     * place beside another note. The very first note has nothing to sit beside, so it needs no place.
     *
     * @return list<'title'|'idea'|'place'>
     */
    public function missingForFiling(): array
    {
        $missing = [];

        if (blank($this->title)) {
            $missing[] = 'title';
        }

        if ($this->ideaText() === '') {
            $missing[] = 'idea';
        }

        if (! $this->isPlaced() && $this->hasFiledNeighbours()) {
            $missing[] = 'place';
        }

        return $missing;
    }

    private function hasFiledNeighbours(): bool
    {
        return self::query()
            ->where('user_id', $this->user_id)
            ->where('type', NoteType::Note)
            ->whereNotNull('filed_at')
            ->whereKeyNot($this->getKey())
            ->exists();
    }
}
