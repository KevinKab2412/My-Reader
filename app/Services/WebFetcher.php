<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Fetches public web pages and feeds the way a browser would, with bounded timeouts.
 */
class WebFetcher
{
    public const USER_AGENT = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 MyReader/1.0';

    /**
     * Fetch the URL and throw when the server answers with an error status.
     */
    public function get(string $url): Response
    {
        return Http::withUserAgent(self::USER_AGENT)
            ->withHeaders(['Accept-Language' => 'en-US,en;q=0.9'])
            ->connectTimeout(5)
            ->timeout(20)
            ->get($url)
            ->throw();
    }

    /**
     * Resolve a possibly relative link against the page it appeared on.
     */
    public static function resolveUrl(string $href, string $base): string
    {
        $href = trim(html_entity_decode($href));

        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }

        $parts = parse_url($base);
        $scheme = $parts['scheme'] ?? 'https';
        $origin = $scheme.'://'.($parts['host'] ?? '').(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($href, '//')) {
            return $scheme.':'.$href;
        }

        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }

        $directory = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/');

        return $origin.$directory.$href;
    }
}
