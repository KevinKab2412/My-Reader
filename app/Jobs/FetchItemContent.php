<?php

namespace App\Jobs;

use App\Enums\FetchStatus;
use App\Enums\ItemKind;
use App\Enums\TranscriptStatus;
use App\Models\Item;
use App\Services\Articles\ArticleExtractor;
use App\Services\WebFetcher;
use App\Services\YouTube\YouTube;
use App\Services\YouTube\YouTubeClient;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * Downloads a saved item's readable content: the cleaned article, or a video's details and transcript.
 */
class FetchItemContent implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Item $item) {}

    public function uniqueId(): string
    {
        return (string) $this->item->id;
    }

    public function handle(WebFetcher $fetcher, ArticleExtractor $extractor, YouTubeClient $youTube): void
    {
        $this->item->kind === ItemKind::Video
            ? $this->fetchVideo($youTube)
            : $this->fetchArticle($fetcher, $extractor);
    }

    private function fetchVideo(YouTubeClient $youTube): void
    {
        $item = $this->item;
        $videoId = (string) $item->video_id;

        try {
            $metadata = $youTube->metadata($videoId);
        } catch (Throwable) {
            $metadata = ['title' => null, 'author' => null, 'thumbnail_url' => null];
        }

        $transcript = $youTube->transcript($videoId);

        $item->update([
            'title' => $item->title ?? $metadata['title'] ?? 'YouTube video '.$videoId,
            'author' => $item->author ?? $metadata['author'],
            'site_name' => $item->site_name ?? 'YouTube',
            'thumbnail_url' => $item->thumbnail_url ?? $metadata['thumbnail_url'] ?? YouTube::thumbnailUrl($videoId),
            'transcript' => $transcript ?? $item->transcript,
            'transcript_status' => $transcript !== null ? TranscriptStatus::Available : ($item->transcript_status ?? TranscriptStatus::Unavailable),
            'fetch_status' => FetchStatus::Ready,
            'fetch_error' => null,
        ]);
    }

    private function fetchArticle(WebFetcher $fetcher, ArticleExtractor $extractor): void
    {
        $item = $this->item;

        try {
            $response = $fetcher->get($item->url);
            $contentType = (string) $response->header('Content-Type');

            if ($contentType !== '' && ! str_contains($contentType, 'html')) {
                throw new \RuntimeException('This link is not a web page ('.Str::before($contentType, ';').').');
            }

            $article = $extractor->extract($response->body(), $item->url);
        } catch (Throwable $exception) {
            $item->update([
                'fetch_status' => $item->content_html !== null ? FetchStatus::Ready : FetchStatus::Failed,
                'fetch_error' => Str::limit($exception->getMessage(), 250),
                'title' => $item->title ?? $item->url,
            ]);

            return;
        }

        $hasContent = $article['content_html'] !== null;

        $item->update([
            'title' => $item->title ?? ($article['title'] !== null ? Str::limit($article['title'], 250) : $item->url),
            'excerpt' => $item->excerpt ?? $article['excerpt'],
            'author' => $item->author ?? ($article['author'] !== null ? Str::limit($article['author'], 250) : null),
            'site_name' => $item->site_name ?? ($article['site_name'] !== null ? Str::limit($article['site_name'], 250) : parse_url($item->url, PHP_URL_HOST)),
            'thumbnail_url' => $item->thumbnail_url ?? $article['thumbnail_url'],
            'published_at' => $item->published_at ?? $article['published_at'],
            'content_html' => $hasContent ? $article['content_html'] : $item->content_html,
            'word_count' => $hasContent ? $article['word_count'] : $item->word_count,
            'has_full_content' => $hasContent,
            'fetch_status' => $hasContent || $item->content_html !== null ? FetchStatus::Ready : FetchStatus::Failed,
            'fetch_error' => $hasContent ? null : 'No readable article text was found on this page.',
        ]);
    }

    /**
     * Mark the item failed when the job dies unexpectedly, so it never stays pending.
     */
    public function failed(?Throwable $exception): void
    {
        if ($this->item->fetch_status !== FetchStatus::Pending) {
            return;
        }

        $this->item->update([
            'fetch_status' => $this->item->content_html !== null ? FetchStatus::Ready : FetchStatus::Failed,
            'fetch_error' => 'Fetching this item stopped unexpectedly. Save the link again to retry.',
            'title' => $this->item->title ?? $this->item->url,
        ]);
    }
}
