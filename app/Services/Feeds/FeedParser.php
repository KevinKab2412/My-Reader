<?php

namespace App\Services\Feeds;

use App\Services\WebFetcher;
use App\Services\YouTube\YouTube;
use Carbon\CarbonImmutable;
use SimpleXMLElement;
use Throwable;

/**
 * Reads RSS 2.0, RSS 1.0 (RDF) and Atom documents, including YouTube's channel feeds.
 */
class FeedParser
{
    private const NS_CONTENT = 'http://purl.org/rss/1.0/modules/content/';

    private const NS_DC = 'http://purl.org/dc/elements/1.1/';

    private const NS_MEDIA = 'http://search.yahoo.com/mrss/';

    private const NS_ATOM = 'http://www.w3.org/2005/Atom';

    private const NS_YOUTUBE = 'http://www.youtube.com/xml/schemas/2015';

    /**
     * Parse a feed document, or return null when the text is not a feed.
     */
    public function parse(string $xml, string $feedUrl): ?ParsedFeed
    {
        if (! preg_match('/<(rss|feed|rdf:RDF)[\s>]/i', substr($xml, 0, 2000))) {
            return null;
        }

        $document = @simplexml_load_string($xml, options: LIBXML_NOCDATA | LIBXML_NONET | LIBXML_NOERROR);

        if ($document === false) {
            return null;
        }

        return match (strtolower($document->getName())) {
            'feed' => $this->parseAtom($document, $feedUrl),
            'rss', 'rdf' => $this->parseRss($document, $feedUrl),
            default => null,
        };
    }

    private function parseRss(SimpleXMLElement $document, string $feedUrl): ParsedFeed
    {
        $channel = $document->channel;
        $items = isset($channel->item) ? $channel->item : $document->children()->item;
        $entries = [];

        foreach ($items ?? [] as $item) {
            $link = trim((string) $item->link) ?: trim((string) $item->guid);

            if ($link === '') {
                continue;
            }

            $url = WebFetcher::resolveUrl($link, $feedUrl);
            $content = (string) $item->children(self::NS_CONTENT)->encoded ?: (string) $item->description;
            $dc = $item->children(self::NS_DC);

            $entries[] = new FeedEntry(
                guid: trim((string) $item->guid) ?: $url,
                url: $url,
                title: $this->text((string) $item->title),
                contentHtml: trim($content) !== '' ? $content : null,
                author: $this->text((string) $item->author) ?? $this->text((string) $dc->creator),
                publishedAt: $this->date((string) $item->pubDate ?: (string) $dc->date),
                thumbnailUrl: $this->mediaThumbnail($item) ?? $this->enclosureImage($item) ?? $this->firstImage($content),
                videoId: YouTube::videoId($url),
            );
        }

        return new ParsedFeed(
            title: $this->text((string) $channel->title) ?? (parse_url($feedUrl, PHP_URL_HOST) ?: $feedUrl),
            siteUrl: $this->siteUrl($this->text((string) $channel->link), $feedUrl),
            entries: $entries,
        );
    }

    private function parseAtom(SimpleXMLElement $document, string $feedUrl): ParsedFeed
    {
        $atom = $document->children(self::NS_ATOM);
        $entries = [];

        foreach ($atom->entry as $entry) {
            $url = $this->atomLink($entry);

            if ($url === null) {
                continue;
            }

            $url = WebFetcher::resolveUrl($url, $feedUrl);
            $videoId = (string) $entry->children(self::NS_YOUTUBE)->videoId ?: YouTube::videoId($url);
            $media = $entry->children(self::NS_MEDIA);
            $content = (string) $entry->content ?: (string) $entry->summary;

            if ($content === '' && isset($media->group->description)) {
                $content = nl2br(e((string) $media->group->description));
            }

            $entries[] = new FeedEntry(
                guid: trim((string) $entry->id) ?: $url,
                url: $url,
                title: $this->text((string) $entry->title),
                contentHtml: trim($content) !== '' ? $content : null,
                author: $this->text((string) $entry->author->name),
                publishedAt: $this->date((string) $entry->published ?: (string) $entry->updated),
                thumbnailUrl: $this->mediaThumbnail($entry) ?? ($videoId ? YouTube::thumbnailUrl($videoId) : $this->firstImage($content)),
                videoId: $videoId ?: null,
            );
        }

        return new ParsedFeed(
            title: $this->text((string) $atom->title) ?? (parse_url($feedUrl, PHP_URL_HOST) ?: $feedUrl),
            siteUrl: $this->siteUrl($this->atomLink($atom), $feedUrl),
            entries: $entries,
        );
    }

    /**
     * Keep the feed's site link only when it is a web address, so it is safe to render as a link.
     */
    private function siteUrl(?string $link, string $feedUrl): ?string
    {
        if ($link === null || (preg_match('#^([a-z][a-z0-9+.-]*):#i', $link, $scheme) && ! in_array(strtolower($scheme[1]), ['http', 'https'], true))) {
            return null;
        }

        return WebFetcher::resolveUrl($link, $feedUrl);
    }

    private function atomLink(SimpleXMLElement $element): ?string
    {
        foreach ($element->link as $link) {
            $attributes = $link->attributes();
            $rel = (string) $attributes['rel'];

            if ($rel === '' || $rel === 'alternate') {
                return (string) $attributes['href'] ?: null;
            }
        }

        return null;
    }

    private function mediaThumbnail(SimpleXMLElement $element): ?string
    {
        $media = $element->children(self::NS_MEDIA);

        foreach ([$media->thumbnail, $media->group->thumbnail] as $thumbnail) {
            $url = isset($thumbnail[0]) ? (string) $thumbnail[0]->attributes()['url'] : '';

            if ($url !== '') {
                return $url;
            }
        }

        foreach ($media->content as $content) {
            $url = (string) $content->attributes()['url'];
            $isImage = (string) $content->attributes()['medium'] === 'image' || preg_match('/\.(jpe?g|png|webp|gif)(\?|$)/i', $url);

            if ($url !== '' && $isImage) {
                return $url;
            }
        }

        return null;
    }

    private function enclosureImage(SimpleXMLElement $item): ?string
    {
        $enclosure = $item->enclosure;

        if (isset($enclosure[0]) && str_starts_with((string) $enclosure['type'], 'image/')) {
            return (string) $enclosure['url'] ?: null;
        }

        return null;
    }

    private function firstImage(string $html): ?string
    {
        return preg_match('/<img[^>]+src=["\']([^"\']+)["\']/i', $html, $matches) && str_starts_with($matches[1], 'http')
            ? html_entity_decode($matches[1])
            : null;
    }

    private function text(string $value): ?string
    {
        $value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5));

        return $value === '' ? null : $value;
    }

    private function date(string $value): ?CarbonImmutable
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
