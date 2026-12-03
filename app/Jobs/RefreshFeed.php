<?php

namespace App\Jobs;

use App\Models\Feed;
use App\Services\Feeds\FeedImporter;
use App\Services\Feeds\FeedParser;
use App\Services\WebFetcher;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

class RefreshFeed implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public Feed $feed) {}

    public function uniqueId(): string
    {
        return (string) $this->feed->id;
    }

    public function handle(WebFetcher $fetcher, FeedParser $parser, FeedImporter $importer): void
    {
        try {
            $parsed = $parser->parse($fetcher->get($this->feed->url)->body(), $this->feed->url);
        } catch (Throwable $exception) {
            $this->feed->update(['last_fetched_at' => now(), 'last_error' => Str::limit($exception->getMessage(), 250)]);

            return;
        }

        if ($parsed === null) {
            $this->feed->update(['last_fetched_at' => now(), 'last_error' => 'The address no longer returns a feed.']);

            return;
        }

        $importer->import($this->feed, $parsed);
    }
}
