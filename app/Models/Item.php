<?php

namespace App\Models;

use App\Enums\FetchStatus;
use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Enums\NoteType;
use App\Enums\TranscriptStatus;
use Database\Factories\ItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int|null $feed_id
 * @property string|null $guid
 * @property string $url
 * @property ItemKind $kind
 * @property ItemLocation $location
 * @property FetchStatus $fetch_status
 * @property string|null $fetch_error
 * @property string|null $title
 * @property string|null $excerpt
 * @property string|null $author
 * @property string|null $site_name
 * @property string|null $thumbnail_url
 * @property Carbon|null $published_at
 * @property string|null $content_html
 * @property bool $has_full_content
 * @property int|null $word_count
 * @property string|null $video_id
 * @property list<array{start: float|null, text: string, lines?: list<array{start: float|null, text: string}>}>|null $transcript
 * @property TranscriptStatus|null $transcript_status
 * @property string|null $note
 * @property array{capture?: string|null, questions?: string|null, follow_up?: string|null}|null $source_overview
 * @property Carbon|null $location_changed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable([
    'guid', 'url', 'kind', 'location', 'fetch_status', 'fetch_error', 'title', 'excerpt', 'author',
    'site_name', 'thumbnail_url', 'published_at', 'content_html', 'has_full_content', 'word_count',
    'video_id', 'transcript', 'transcript_status', 'note', 'source_overview', 'location_changed_at',
])]
class Item extends Model
{
    /** @use HasFactory<ItemFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ItemKind::class,
            'location' => ItemLocation::class,
            'fetch_status' => FetchStatus::class,
            'transcript_status' => TranscriptStatus::class,
            'transcript' => 'array',
            'source_overview' => 'array',
            'has_full_content' => 'boolean',
            'published_at' => 'datetime',
            'location_changed_at' => 'datetime',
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
     * @return BelongsTo<Feed, $this>
     */
    public function feed(): BelongsTo
    {
        return $this->belongsTo(Feed::class);
    }

    /**
     * @return HasMany<Highlight, $this>
     */
    public function highlights(): HasMany
    {
        return $this->hasMany(Highlight::class)->orderBy('position');
    }

    /** @return HasMany<Note, $this> */
    public function literatureNotes(): HasMany
    {
        return $this->hasMany(Note::class)->where('type', NoteType::Literature);
    }

    /**
     * Move the item to a new location, recording when it moved.
     */
    public function moveTo(ItemLocation $location): void
    {
        $this->update(['location' => $location, 'location_changed_at' => now()]);
    }

    /**
     * Whether the item still needs its full content (article text, or a video's transcript) fetched.
     */
    public function needsFetch(): bool
    {
        if ($this->fetch_status !== FetchStatus::Ready) {
            return false;
        }

        return $this->kind === ItemKind::Video
            ? $this->transcript_status === null
            : ! $this->has_full_content && $this->fetch_error === null;
    }
}
