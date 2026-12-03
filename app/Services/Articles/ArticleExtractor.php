<?php

namespace App\Services\Articles;

use Carbon\CarbonImmutable;
use fivefilters\Readability\ParseException;
use fivefilters\Readability\Readability;
use Illuminate\Support\Str;
use Throwable;

/**
 * Pulls the readable article out of a web page with Readability (a port of Mozilla's Readability.js).
 */
class ArticleExtractor
{
    public function __construct(private HtmlCleaner $cleaner) {}

    /**
     * @return array{title: string|null, excerpt: string|null, author: string|null, site_name: string|null, thumbnail_url: string|null, published_at: CarbonImmutable|null, content_html: string|null, word_count: int}
     *
     * @throws ParseException
     */
    public function extract(string $html, string $url): array
    {
        $article = (new Readability(fixRelativeURLs: true, originalURL: $url))->parse($html);

        $content = $article->hasContent() ? $this->cleaner->clean((string) $article->content) : null;
        $text = $content !== null ? HtmlCleaner::plainText($content) : '';

        return [
            'title' => $this->nonEmpty($article->title),
            'excerpt' => $this->nonEmpty($article->excerpt) ?? ($text !== '' ? Str::limit($text, 280) : null),
            'author' => $this->nonEmpty($article->byline),
            'site_name' => $this->nonEmpty($article->siteName),
            'thumbnail_url' => $this->nonEmpty($article->image),
            'published_at' => $this->date($article->publishedTime),
            'content_html' => $content !== '' ? $content : null,
            'word_count' => $content !== null ? HtmlCleaner::wordCount($content) : 0,
        ];
    }

    private function nonEmpty(?string $value): ?string
    {
        $value = $value !== null ? trim($value) : null;

        return $value === '' ? null : $value;
    }

    private function date(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
