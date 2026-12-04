<?php

namespace App\Services\Feeds;

use App\Services\WebFetcher;
use App\Services\YouTube\YouTube;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;

/**
 * Turns whatever the user pastes (a feed, a website, a YouTube channel, @handle, channel ID or video link) into a feed URL.
 */
class FeedDiscovery
{
    public function __construct(private WebFetcher $fetcher, private FeedParser $parser) {}

    /**
     * @return array{url: string, feed: ParsedFeed}
     *
     * @throws FeedNotFoundException
     */
    public function discover(string $url): array
    {
        $url = YouTube::channelFeedUrl($url) ?? $this->uploaderFeedUrl($url) ?? $url;
        $body = $this->fetch($url);

        if ($feed = $this->parser->parse($body, $url)) {
            return ['url' => $url, 'feed' => $feed];
        }

        foreach ($this->alternateLinks($body, $url) as $candidate) {
            $feed = $this->parser->parse($this->fetch($candidate), $candidate);

            if ($feed !== null) {
                return ['url' => $candidate, 'feed' => $feed];
            }
        }

        throw new FeedNotFoundException('No RSS or Atom feed was found at that address.');
    }

    /**
     * Feed links a page advertises with <link rel="alternate" type="application/rss+xml">.
     *
     * @return list<string>
     */
    public function alternateLinks(string $html, string $pageUrl): array
    {
        preg_match_all('/<link\b[^>]*>/i', $html, $tags);
        $links = [];

        foreach ($tags[0] as $tag) {
            if (preg_match('/\btype=["\']application\/(rss|atom)\+xml["\']/i', $tag)
                && preg_match('/\brel=["\'][^"\']*alternate/i', $tag)
                && preg_match('/\bhref=["\']([^"\']+)["\']/i', $tag, $href)) {
                $links[] = WebFetcher::resolveUrl($href[1], $pageUrl);
            }
        }

        return array_values(array_unique($links));
    }

    /**
     * For a YouTube video link, the feed of the channel that uploaded it.
     *
     * @throws FeedNotFoundException
     */
    private function uploaderFeedUrl(string $url): ?string
    {
        $videoId = YouTube::videoId($url);

        if ($videoId === null) {
            return null;
        }

        $channelId = YouTube::channelIdFromWatchPage($this->fetch(YouTube::watchUrl($videoId)));

        if ($channelId === null) {
            throw new FeedNotFoundException('Could not find the channel that posted this video.');
        }

        return 'https://www.youtube.com/feeds/videos.xml?channel_id='.$channelId;
    }

    private function fetch(string $url): string
    {
        try {
            return $this->fetcher->get($url)->body();
        } catch (RequestException|ConnectionException) {
            throw new FeedNotFoundException('Could not load '.$url.'.');
        }
    }
}
