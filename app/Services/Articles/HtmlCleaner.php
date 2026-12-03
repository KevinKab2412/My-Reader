<?php

namespace App\Services\Articles;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/**
 * Reduces untrusted article HTML to safe, presentational markup before it is stored.
 */
class HtmlCleaner
{
    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $this->sanitizer = new HtmlSanitizer(
            (new HtmlSanitizerConfig)
                ->allowSafeElements()
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowMediaSchemes(['http', 'https'])
                ->allowRelativeLinks(false)
                ->allowRelativeMedias(false)
                ->dropAttribute('class', '*')
                ->dropAttribute('id', '*')
                ->dropAttribute('style', '*')
                ->forceAttribute('a', 'target', '_blank')
                ->forceAttribute('a', 'rel', 'noopener noreferrer')
                ->withMaxInputLength(5_000_000),
        );
    }

    public function clean(string $html): string
    {
        return trim($this->sanitizer->sanitize($html));
    }

    public static function plainText(string $html): string
    {
        $text = html_entity_decode(strip_tags(preg_replace('#<(br|/p|/div|/li|/h\d)[^>]*>#i', '$0 ', $html) ?? $html), ENT_QUOTES | ENT_HTML5);

        return trim(preg_replace('/\s+/u', ' ', $text) ?? $text);
    }

    public static function wordCount(string $html): int
    {
        $text = self::plainText($html);

        return $text === '' ? 0 : count(preg_split('/\s+/u', $text) ?: []);
    }
}
