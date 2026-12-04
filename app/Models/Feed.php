<?php

namespace App\Models;

use App\Enums\ItemLocation;
use Database\Factories\FeedFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $title
 * @property string $url
 * @property string|null $site_url
 * @property bool $is_youtube
 * @property Carbon|null $last_fetched_at
 * @property string|null $last_error
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['title', 'url', 'site_url', 'is_youtube', 'last_fetched_at', 'last_error'])]
class Feed extends Model
{
    /** @use HasFactory<FeedFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_youtube' => 'boolean',
            'last_fetched_at' => 'datetime',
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
     * @return HasMany<Item, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class);
    }

    /**
     * Items from this feed that are in the library stream (not archived).
     *
     * @return HasMany<Item, $this>
     */
    public function libraryItems(): HasMany
    {
        return $this->items()->where('location', ItemLocation::Library);
    }
}
