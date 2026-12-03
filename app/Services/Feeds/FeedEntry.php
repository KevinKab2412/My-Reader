<?php

namespace App\Services\Feeds;

use Carbon\CarbonImmutable;

class FeedEntry
{
    public function __construct(
        public readonly string $guid,
        public readonly string $url,
        public readonly ?string $title,
        public readonly ?string $contentHtml,
        public readonly ?string $author,
        public readonly ?CarbonImmutable $publishedAt,
        public readonly ?string $thumbnailUrl,
        public readonly ?string $videoId,
    ) {}
}
