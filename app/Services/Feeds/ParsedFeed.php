<?php

namespace App\Services\Feeds;

class ParsedFeed
{
    /**
     * @param  list<FeedEntry>  $entries
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $siteUrl,
        public readonly array $entries,
    ) {}
}
