<?php

namespace App\Services\Feeds;

use App\Enums\FetchStatus;
use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Models\Feed;
use App\Models\Item;
use App\Services\Articles\HtmlCleaner;
use App\Services\YouTube\YouTube;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Adds a feed's new entries to the user's library, skipping anything seen before or already saved, including items the user deleted.
 */
class FeedImporter
{
    /** Never import more than this many entries from one fetch. */
    public const MAX_ENTRIES = 50;

    public function __construct(private HtmlCleaner $cleaner) {}

    /**
     * @return int The number of new items.
     */
    public function import(Feed $feed, ParsedFeed $parsed): int
    {
        $entries = array_slice($parsed->entries, 0, self::MAX_ENTRIES);
        $known = $feed->items()->withTrashed()
            ->whereIn('guid', array_map(fn (FeedEntry $entry) => $entry->guid, $entries))
            ->pluck('guid')
            ->all();

        $saved = Item::query()
            ->withTrashed()
            ->where('user_id', $feed->user_id)
            ->whereIn('url', array_map(fn (FeedEntry $entry) => $this->canonicalUrl($entry), $entries))
            ->orderByRaw('feed_id is not null')
            ->get()
            ->unique('url')
            ->keyBy('url');
        $alreadySaved = $saved->keys()->all();

        $created = 0;

        foreach ($entries as $entry) {
            if (in_array($entry->guid, $known, true)) {
                continue;
            }

            if (in_array($this->canonicalUrl($entry), $alreadySaved, true)) {
                $this->linkToFeed($saved->get($this->canonicalUrl($entry)), $feed, $entry);
                $known[] = $entry->guid;

                continue;
            }

            $content = $entry->contentHtml !== null ? $this->cleaner->clean($entry->contentHtml) : null;
            $text = $content !== null ? HtmlCleaner::plainText($content) : '';

            $item = $feed->items()->make([
                'guid' => $entry->guid,
                'url' => $this->canonicalUrl($entry),
                'kind' => $entry->videoId ? ItemKind::Video : ItemKind::Article,
                'location' => ItemLocation::Library,
                'fetch_status' => FetchStatus::Ready,
                'title' => $entry->title !== null ? Str::limit($entry->title, 250) : null,
                'excerpt' => $text !== '' ? Str::limit($text, 280) : null,
                'author' => $entry->author !== null ? Str::limit($entry->author, 250) : null,
                'site_name' => Str::limit($feed->title, 250),
                'thumbnail_url' => $entry->thumbnailUrl,
                'published_at' => $entry->publishedAt,
                'content_html' => $content !== '' ? $content : null,
                'word_count' => $content !== null ? HtmlCleaner::wordCount($content) : null,
                'video_id' => $entry->videoId,
                'location_changed_at' => now(),
            ]);
            $item->user()->associate($feed->user_id);
            $known[] = $entry->guid;
            $alreadySaved[] = $item->url;

            try {
                $item->save();
            } catch (UniqueConstraintViolationException) {
                continue;
            }

            $created++;
        }

        $feed->update(['last_fetched_at' => now(), 'last_error' => null]);

        return $created;
    }

    /**
     * A post the user already has (saved by hand, or kept after unsubscribing from this feed) joins the
     * feed instead of being imported twice. It keeps its place: deleted stays deleted, archived stays archived.
     */
    private function linkToFeed(?Item $item, Feed $feed, FeedEntry $entry): void
    {
        if ($item === null || $item->feed_id !== null) {
            return;
        }

        $item->forceFill(['feed_id' => $feed->id, 'guid' => $entry->guid]);

        try {
            $item->saveQuietly();
        } catch (UniqueConstraintViolationException) {
            // Another refresh linked this post at the same moment.
        }
    }

    private function canonicalUrl(FeedEntry $entry): string
    {
        return $entry->videoId !== null ? YouTube::watchUrl($entry->videoId) : $entry->url;
    }
}
