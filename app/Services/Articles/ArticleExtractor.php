<?php

namespace App\Services\Articles;

use Carbon\CarbonImmutable;
use Dom\HTMLDocument;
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
            'author' => $this->author($article->byline, $html),
            'site_name' => $this->nonEmpty($article->siteName),
            'thumbnail_url' => $this->nonEmpty($article->image),
            'published_at' => $this->date($article->publishedTime),
            'content_html' => $content !== '' ? $content : null,
            'word_count' => $content !== null ? HtmlCleaner::wordCount($content) : 0,
        ];
    }

    /**
     * Readability treats any element whose class mentions "author" as the byline, which can pick up the
     * heading of an author box ("About the author.") or a bare "by" label. Fall back to the page's author markup when it does.
     */
    private function author(?string $byline, string $html): ?string
    {
        $byline = $this->nonEmpty(preg_replace('/^by\s+/i', '', trim((string) $byline)));

        if ($byline !== null && ! preg_match('/^(by|about|meet|more from|posts by|written by)?\s*(the\s+)?(authors?)?\W*$/i', $byline)) {
            return Str::limit($byline, 250);
        }

        try {
            $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        } catch (Throwable) {
            return null;
        }

        foreach (['[rel~="author"]', '.vcard .fn', '[itemprop="author"] [itemprop="name"]', '[itemprop="author"]'] as $selector) {
            $name = $this->nonEmpty(preg_replace('/\s+/', ' ', (string) $document->querySelector($selector)?->textContent));

            if ($name !== null && mb_strlen($name) <= 100) {
                return $name;
            }
        }

        return null;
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
