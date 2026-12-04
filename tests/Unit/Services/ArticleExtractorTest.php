<?php

use App\Services\Articles\ArticleExtractor;
use App\Services\Articles\HtmlCleaner;

function articlePage(string $header, string $footer = ''): string
{
    $paragraphs = str_repeat('<p>Good software teams use source control, make builds in one step, and fix bugs before writing new code, because every one of those habits saves time later.</p>', 8);

    return "<html><head><title>The Joel Test</title></head><body><article>{$header}<div class=\"entry-content\">{$paragraphs}</div>{$footer}</article></body></html>";
}

it('uses the author link when the byline is an author box heading', function () {
    $html = articlePage(
        '<h1>The Joel Test</h1><div class="entry-meta"><span class="byline"> by </span><span class="author vcard"><a class="url fn n" href="/author/joel/">Joel Spolsky</a></span></div>',
        '<div class="author-info"><h2 class="author-title"><span class="author-heading">About the author.</span></h2><p class="author-bio">Founder.</p></div>',
    );

    $article = (new ArticleExtractor(new HtmlCleaner))->extract($html, 'https://joel.example/the-joel-test');

    expect($article['author'])->toBe('Joel Spolsky');
});

it('keeps a real byline found by Readability, without its leading "By"', function () {
    $html = articlePage('<h1>The Joel Test</h1><p class="byline">By Ada Baker</p>');

    $article = (new ArticleExtractor(new HtmlCleaner))->extract($html, 'https://joel.example/the-joel-test');

    expect($article['author'])->toBe('Ada Baker');
});
