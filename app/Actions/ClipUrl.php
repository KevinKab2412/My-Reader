<?php

namespace App\Actions;

use App\Enums\FetchStatus;
use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Models\User;
use App\Services\YouTube\YouTube;
use Illuminate\Support\Str;

/**
 * Saves a URL to the user's library inbox and queues fetching its content.
 */
class ClipUrl
{
    public function handle(User $user, string $url, ?string $title = null): Item
    {
        $videoId = YouTube::videoId($url);
        $url = $videoId !== null ? YouTube::watchUrl($videoId) : trim($url);

        $existing = $user->items()->withTrashed()
            ->when($videoId !== null,
                fn ($query) => $query->where('video_id', $videoId),
                fn ($query) => $query->where('url', $url))
            ->latest('id')
            ->first();

        if ($existing !== null) {
            $existing->restore();

            if (in_array($existing->location, [ItemLocation::Feed, ItemLocation::Archive], true)) {
                $existing->moveTo(ItemLocation::Inbox);
            }

            if ($existing->needsFetch() || $existing->fetch_status === FetchStatus::Failed) {
                $existing->update(['fetch_status' => FetchStatus::Pending]);
                FetchItemContent::dispatch($existing);
            }

            return $existing;
        }

        $title = $title !== null ? trim($title) : null;

        $item = $user->items()->create([
            'url' => $url,
            'kind' => $videoId !== null ? ItemKind::Video : ItemKind::Article,
            'location' => ItemLocation::Inbox,
            'fetch_status' => FetchStatus::Pending,
            'title' => $title !== null && $title !== '' && $videoId === null ? Str::limit($title, 250) : null,
            'video_id' => $videoId,
            'thumbnail_url' => $videoId !== null ? YouTube::thumbnailUrl($videoId) : null,
            'location_changed_at' => now(),
        ]);

        FetchItemContent::dispatch($item);

        return $item;
    }
}
