<?php

namespace App\Models;

use App\Enums\NoteType;
use Database\Factories\NoteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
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
 * @property int|null $origin_note_id
 * @property Carbon|null $later_at
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $start_date
 * @property Carbon|null $due_date
 * @property string|null $project_state
 * @property Carbon|null $filed_at
 * @property bool $nudges_enabled
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'type', 'title', 'body', 'capture', 'item_id', 'filed_at', 'nudges_enabled', 'origin_note_id',
    'later_at', 'reviewed_at', 'start_date', 'due_date', 'project_state',
])]
class Note extends Model
{
    /**
     * The sections a new note starts with: the idea in my own words, then why I believe it.
     */
    public const string Template = "## Idea\n\n## Reasoning / example\n";

    /**
     * Words too common to say two notes are about the same thing.
     *
     * @var list<string>
     */
    private const array CommonWords = ['about', 'after', 'again', 'also', 'because', 'been', 'before', 'being', 'could', 'does', 'each', 'even', 'every', 'from', 'have', 'into', 'just', 'like', 'make', 'makes', 'more', 'most', 'much', 'only', 'other', 'over', 'same', 'should', 'some', 'such', 'than', 'that', 'their', 'them', 'then', 'there', 'these', 'they', 'this', 'those', 'through', 'very', 'want', 'what', 'when', 'where', 'which', 'while', 'will', 'with', 'without', 'would', 'your'];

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
            'later_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'start_date' => 'date',
            'due_date' => 'date',
            'nudges_enabled' => 'boolean',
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
     * Conversations in this note's margin.
     *
     * @return HasMany<NoteThread, $this>
     */
    public function threads(): HasMany
    {
        return $this->hasMany(NoteThread::class);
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

    /** @return BelongsTo<Note, $this> */
    public function origin(): BelongsTo
    {
        return $this->belongsTo(self::class, 'origin_note_id');
    }

    /** @return HasMany<Note, $this> */
    public function developedNotes(): HasMany
    {
        return $this->hasMany(self::class, 'origin_note_id')->where('type', NoteType::Atomic);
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
     * The passages this note draws on.
     *
     * @return HasMany<NoteReference, $this>
     */
    public function references(): HasMany
    {
        return $this->hasMany(NoteReference::class);
    }

    /**
     * Filed notes that share the most words with this note's title and idea, as places it might sit.
     *
     * @return Collection<int, Note>
     */
    public function nearby(int $limit = 3): Collection
    {
        $words = Str::of($this->title.' '.$this->ideaText())
            ->lower()
            ->matchAll('/[\pL\pN]{4,}/u')
            ->unique()
            ->reject(fn (string $word): bool => in_array($word, self::CommonWords, true))
            ->take(12)
            ->values();

        if ($words->isEmpty()) {
            return new Collection;
        }

        return self::query()
            ->where('user_id', $this->user_id)
            ->where('type', NoteType::Atomic)
            ->whereKeyNot($this->getKey())
            ->where(function (Builder $query) use ($words): void {
                foreach ($words as $word) {
                    $query->orWhereLike('title', "%{$word}%")->orWhereLike('body', "%{$word}%");
                }
            })
            ->get()
            ->sortByDesc(fn (Note $note): int => $words->filter(fn (string $word): bool => Str::contains(Str::lower($note->title.' '.$note->body), $word))->count())
            ->take($limit)
            ->values();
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
            ->where('type', NoteType::Atomic)
            ->whereNotNull('filed_at')
            ->whereKeyNot($this->getKey())
            ->exists();
    }
}
