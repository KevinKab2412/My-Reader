<?php

namespace App\Services\YouTube;

/**
 * Recognises YouTube video and channel URLs.
 */
class YouTube
{
    private const VIDEO_ID = '/^[A-Za-z0-9_-]{11}$/';

    public static function videoId(string $url): ?string
    {
        $parts = parse_url(trim($url));
        $host = strtolower(preg_replace('/^(www|m|music)\./', '', $parts['host'] ?? '') ?? '');
        $path = $parts['path'] ?? '';
        $candidate = null;

        if ($host === 'youtu.be') {
            $candidate = explode('/', ltrim($path, '/'))[0];
        } elseif (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            parse_str($parts['query'] ?? '', $query);

            if ($path === '/watch' && is_string($query['v'] ?? null)) {
                $candidate = $query['v'];
            } elseif (preg_match('#^/(shorts|embed|live|v)/([^/?]+)#', $path, $matches)) {
                $candidate = $matches[2];
            }
        }

        return $candidate !== null && preg_match(self::VIDEO_ID, $candidate) ? $candidate : null;
    }

    public static function watchUrl(string $videoId): string
    {
        return 'https://www.youtube.com/watch?v='.$videoId;
    }

    public static function thumbnailUrl(string $videoId): string
    {
        return 'https://i.ytimg.com/vi/'.$videoId.'/hqdefault.jpg';
    }

    /**
     * The channel's RSS feed, when the URL names a channel by its UC… id.
     */
    public static function channelFeedUrl(string $url): ?string
    {
        if (preg_match('#^https?://(www\.|m\.)?youtube\.com/channel/(UC[A-Za-z0-9_-]{22})#', trim($url), $matches)) {
            return 'https://www.youtube.com/feeds/videos.xml?channel_id='.$matches[2];
        }

        return null;
    }

    /**
     * Expand shorthand for a channel (a bare @handle or UC… channel ID) into its youtube.com address.
     */
    public static function expandChannelShorthand(string $input): string
    {
        return match (true) {
            (bool) preg_match('/^@[\w.-]+$/', $input) => 'https://www.youtube.com/'.$input,
            (bool) preg_match('/^UC[A-Za-z0-9_-]{22}$/', $input) => 'https://www.youtube.com/channel/'.$input,
            default => $input,
        };
    }

    /**
     * Whether the URL is a YouTube channel page (by @handle, channel ID, or an old /c/ or /user/ name)
     * rather than a single video.
     */
    public static function isChannelUrl(string $url): bool
    {
        $parts = parse_url(trim($url));
        $host = strtolower(preg_replace('/^(www|m)\./', '', $parts['host'] ?? '') ?? '');

        return $host === 'youtube.com' && (bool) preg_match('#^/(@[\w.-]+|channel/UC[A-Za-z0-9_-]{22}|c/[^/]+|user/[^/]+)(/|$)#', $parts['path'] ?? '');
    }

    /**
     * The ID of the channel that uploaded the video on a watch page.
     */
    public static function channelIdFromWatchPage(string $html): ?string
    {
        if (preg_match('/"videoDetails":\{.{0,2000}?"channelId":"(UC[A-Za-z0-9_-]{22})"/s', $html, $matches)
            || preg_match('/"externalChannelId":"(UC[A-Za-z0-9_-]{22})"/', $html, $matches)) {
            return $matches[1];
        }

        return null;
    }

    public static function isYouTubeUrl(string $url): bool
    {
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?: '');

        return in_array(preg_replace('/^(www|m|music)\./', '', $host), ['youtube.com', 'youtu.be'], true);
    }
}
