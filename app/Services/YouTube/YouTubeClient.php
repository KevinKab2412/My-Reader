<?php

namespace App\Services\YouTube;

use App\Services\WebFetcher;
use Throwable;

/**
 * Reads public metadata and, when YouTube serves one, the caption track for a video.
 */
class YouTubeClient
{
    /** Group caption lines into paragraphs of roughly this many characters. */
    private const PARAGRAPH_LENGTH = 450;

    public function __construct(private WebFetcher $fetcher) {}

    /**
     * Title, channel and thumbnail from YouTube's oEmbed endpoint.
     *
     * @return array{title: string|null, author: string|null, thumbnail_url: string|null}
     */
    public function metadata(string $videoId): array
    {
        $data = $this->fetcher
            ->get('https://www.youtube.com/oembed?format=json&url='.urlencode(YouTube::watchUrl($videoId)))
            ->json();

        return [
            'title' => $data['title'] ?? null,
            'author' => $data['author_name'] ?? null,
            'thumbnail_url' => $data['thumbnail_url'] ?? null,
        ];
    }

    /**
     * The video's transcript as timed paragraphs, or null when YouTube does not hand one out.
     *
     * Caption downloads frequently come back empty (YouTube now gates them behind a proof-of-origin
     * token and blocks datacenter IPs), so callers must treat a null result as normal.
     *
     * @return list<array{start: float|null, text: string}>|null
     */
    public function transcript(string $videoId): ?array
    {
        try {
            $page = $this->fetcher->get(YouTube::watchUrl($videoId).'&hl=en')->body();
            $track = $this->pickTrack($this->captionTracks($page));

            if ($track === null) {
                return null;
            }

            $xml = $this->fetcher->get($track)->body();
        } catch (Throwable) {
            return null;
        }

        $paragraphs = self::paragraphs($this->parseCaptions($xml));

        return $paragraphs === [] ? null : $paragraphs;
    }

    /**
     * @return list<array{baseUrl: string, languageCode?: string, kind?: string}>
     */
    public function captionTracks(string $page): array
    {
        $marker = strpos($page, '"captionTracks":');

        if ($marker === false) {
            return [];
        }

        $start = $marker + strlen('"captionTracks":');
        $depth = 0;
        $inString = false;

        for ($i = $start, $length = strlen($page); $i < $length; $i++) {
            $char = $page[$i];

            if ($inString) {
                if ($char === '\\') {
                    $i++;
                } elseif ($char === '"') {
                    $inString = false;
                }

                continue;
            }

            if ($char === '"') {
                $inString = true;
            } elseif ($char === '[') {
                $depth++;
            } elseif ($char === ']' && --$depth === 0) {
                $tracks = json_decode(substr($page, $start, $i - $start + 1), true);

                return is_array($tracks) ? array_values(array_filter($tracks, fn ($track) => is_array($track) && isset($track['baseUrl']))) : [];
            }
        }

        return [];
    }

    /**
     * Prefer human-written English captions, then auto-generated English, then anything.
     *
     * @param  list<array{baseUrl: string, languageCode?: string, kind?: string}>  $tracks
     */
    private function pickTrack(array $tracks): ?string
    {
        $english = array_filter($tracks, fn (array $track) => str_starts_with($track['languageCode'] ?? '', 'en'));
        $manual = array_filter($english, fn (array $track) => ($track['kind'] ?? '') !== 'asr');

        $track = reset($manual) ?: reset($english) ?: ($tracks[0] ?? null);

        return $track['baseUrl'] ?? null;
    }

    /**
     * @return list<array{start: float, text: string}>
     */
    public function parseCaptions(string $xml): array
    {
        if (trim($xml) === '') {
            return [];
        }

        $document = @simplexml_load_string($xml, options: LIBXML_NONET | LIBXML_NOERROR);

        if ($document === false) {
            return [];
        }

        $lines = [];

        foreach ($document->text as $text) {
            $lines[] = ['start' => (float) $text['start'], 'text' => (string) $text];
        }

        foreach ($document->body->p ?? [] as $p) {
            $lines[] = ['start' => ((int) $p['t']) / 1000, 'text' => strip_tags($p->asXML() ?: '')];
        }

        return array_values(array_filter(array_map(fn (array $line) => [
            'start' => $line['start'],
            'text' => trim(preg_replace('/\s+/u', ' ', html_entity_decode(html_entity_decode($line['text'], ENT_QUOTES | ENT_HTML5), ENT_QUOTES | ENT_HTML5)) ?? ''),
        ], $lines), fn (array $line) => $line['text'] !== ''));
    }

    /**
     * @param  list<array{start: float, text: string}>  $lines
     * @return list<array{start: float|null, text: string}>
     */
    public static function paragraphs(array $lines): array
    {
        $paragraphs = [];
        $current = null;

        foreach ($lines as $line) {
            if ($current === null) {
                $current = $line;

                continue;
            }

            $current['text'] .= ' '.$line['text'];

            $length = mb_strlen($current['text']);

            if (($length >= self::PARAGRAPH_LENGTH && preg_match('/[.!?]$/u', $line['text'])) || $length >= self::PARAGRAPH_LENGTH * 2) {
                $paragraphs[] = $current;
                $current = null;
            }
        }

        if ($current !== null) {
            $paragraphs[] = $current;
        }

        return $paragraphs;
    }

    /**
     * Turn pasted transcript text into paragraphs. Timestamps such as "1:23" (on their own line, as
     * YouTube's transcript panel copies them, or leading a line) become paragraph start times.
     *
     * @return list<array{start: float|null, text: string}>
     */
    public static function paragraphsFromText(string $text): array
    {
        $segments = [];
        $current = null;

        foreach (preg_split('/\R/u', trim($text)) ?: [] as $line) {
            $line = trim($line);

            if ($line === '') {
                $segments[] = $current;
                $current = null;

                continue;
            }

            if (preg_match('/^(?:(\d+):)?(\d{1,2}):(\d{2})(?:\s+(.*))?$/u', $line, $matches)) {
                $segments[] = $current;
                $current = [
                    'start' => (float) (((int) $matches[1]) * 3600 + ((int) $matches[2]) * 60 + (int) $matches[3]),
                    'text' => $matches[4] ?? '',
                ];

                continue;
            }

            $current ??= ['start' => null, 'text' => ''];
            $current['text'] = trim($current['text'].' '.$line);
        }

        $segments[] = $current;
        $segments = array_values(array_filter($segments, fn (?array $segment) => $segment !== null && $segment['text'] !== ''));
        $timed = array_filter($segments, fn (array $segment) => $segment['start'] !== null);

        return $timed === [] ? $segments : self::paragraphs($segments);
    }
}
