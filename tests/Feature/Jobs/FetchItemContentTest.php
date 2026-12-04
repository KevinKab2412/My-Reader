<?php

use App\Enums\FetchStatus;
use App\Enums\TranscriptStatus;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

beforeEach(fn () => Http::preventStrayRequests());

it('stores the readable article, cleaned of scripts, handlers and unsafe links', function () {
    Http::fake(['slow.example/bread' => Http::response(file_get_contents(fixture('article.html')), 200, ['Content-Type' => 'text/html; charset=utf-8'])]);
    $item = Item::factory()->create([
        'url' => 'https://slow.example/bread', 'fetch_status' => FetchStatus::Pending, 'title' => null,
        'excerpt' => null, 'site_name' => null, 'content_html' => null, 'has_full_content' => false, 'published_at' => null,
    ]);

    FetchItemContent::dispatchSync($item);

    $item->refresh();
    expect($item)
        ->fetch_status->toBe(FetchStatus::Ready)
        ->title->toBe('The Quiet Craft of Bread')
        ->author->toBe('Ada Baker')
        ->site_name->toBe('Slow Kitchen')
        ->excerpt->toBe('Why patient dough makes better loaves.')
        ->thumbnail_url->toBe('https://slow.example/images/bread.jpg')
        ->has_full_content->toBeTrue()
        ->word_count->toBeGreaterThan(100);
    expect($item->content_html)
        ->toContain('Good bread asks for patience')
        ->toContain('src="https://slow.example/images/dough.jpg"')
        ->toContain('href="https://slow.example/recipes/rye"')
        ->not->toContain('<script')
        ->not->toContain('onerror')
        ->not->toContain('javascript:')
        ->not->toContain('Copyright Slow Kitchen');
});

it('marks the item failed with the reason when the page cannot be loaded', function () {
    Http::fake(['slow.example/*' => Http::response('Gone', 404)]);
    $item = Item::factory()->create(['url' => 'https://slow.example/gone', 'fetch_status' => FetchStatus::Pending, 'title' => null, 'content_html' => null]);

    FetchItemContent::dispatchSync($item);

    expect($item->refresh())
        ->fetch_status->toBe(FetchStatus::Failed)
        ->fetch_error->toContain('404')
        ->title->toBe('https://slow.example/gone');
});

it('keeps a feed item\'s summary readable when the full article cannot be fetched', function () {
    Http::fake(['slow.example/*' => Http::failedConnection()]);
    $item = Item::factory()->create(['url' => 'https://slow.example/bread', 'has_full_content' => false, 'content_html' => '<p>Feed summary.</p>']);

    FetchItemContent::dispatchSync($item);

    expect($item->refresh())
        ->fetch_status->toBe(FetchStatus::Ready)
        ->content_html->toBe('<p>Feed summary.</p>')
        ->fetch_error->not->toBeNull()
        ->needsFetch()->toBeFalse();
});

it('rejects links that are not web pages', function () {
    Http::fake(['slow.example/*' => Http::response('%PDF-1.7', 200, ['Content-Type' => 'application/pdf'])]);
    $item = Item::factory()->create(['url' => 'https://slow.example/book.pdf', 'fetch_status' => FetchStatus::Pending, 'content_html' => null]);

    FetchItemContent::dispatchSync($item);

    expect($item->refresh())
        ->fetch_status->toBe(FetchStatus::Failed)
        ->fetch_error->toContain('not a web page');
});

it('fills in a video\'s details and stores the English transcript when YouTube provides one', function () {
    Http::fake([
        'www.youtube.com/oembed*' => Http::response(['title' => 'Shaping a Boule', 'author_name' => 'Bread Channel', 'thumbnail_url' => 'https://i.ytimg.com/vi/aaaaaaaaaaa/hqdefault.jpg']),
        'www.youtube.com/watch*' => Http::response(file_get_contents(fixture('youtube-watch.html'))),
        'www.youtube.com/api/timedtext?v=aaaaaaaaaaa&lang=en' => Http::response(file_get_contents(fixture('captions.xml'))),
    ]);
    $item = Item::factory()->video('aaaaaaaaaaa')->create(['title' => null, 'author' => null, 'fetch_status' => FetchStatus::Pending, 'transcript_status' => null]);

    FetchItemContent::dispatchSync($item);

    expect($item->refresh())
        ->fetch_status->toBe(FetchStatus::Ready)
        ->title->toBe('Shaping a Boule')
        ->author->toBe('Bread Channel')
        ->transcript_status->toBe(TranscriptStatus::Available)
        ->and($item->transcript)->toHaveCount(1)
        ->and($item->transcript[0])->toMatchArray(['start' => 0.5, 'text' => 'Today we shape a boule. Flour the bench lightly & turn the dough out. Tuck the edges underneath.']);
});

it('stores the transcript of a video through yt-dlp', function () {
    config(['services.yt_dlp.path' => '/opt/tools/yt-dlp']);
    Process::fake(['*' => Process::result(json_encode([
        'id' => 'aaaaaaaaaaa',
        'subtitles' => [],
        'automatic_captions' => [
            'de' => [['ext' => 'json3', 'url' => 'https://www.youtube.com/api/timedtext?v=aaaaaaaaaaa&lang=de&fmt=json3']],
            'en-orig' => [['ext' => 'vtt', 'url' => 'https://www.youtube.com/api/timedtext?v=aaaaaaaaaaa&lang=en&fmt=vtt'], ['ext' => 'json3', 'url' => 'https://www.youtube.com/api/timedtext?v=aaaaaaaaaaa&lang=en&fmt=json3']],
        ],
    ]))]);
    Http::fake([
        'www.youtube.com/oembed*' => Http::response(['title' => 'Shaping a Boule', 'author_name' => 'Bread Channel']),
        'www.youtube.com/api/timedtext?v=aaaaaaaaaaa&lang=en&fmt=json3' => Http::response(['events' => [
            ['tStartMs' => 80, 'segs' => [['utf8' => 'Today we shape'], ['utf8' => ' a boule.']]],
            ['tStartMs' => 2389, 'segs' => [['utf8' => "\n"]]],
            ['tStartMs' => 2400, 'segs' => [['utf8' => 'Flour the bench lightly.']]],
        ]]),
    ]);
    $item = Item::factory()->video('aaaaaaaaaaa')->create(['fetch_status' => FetchStatus::Pending, 'transcript_status' => null]);

    FetchItemContent::dispatchSync($item);

    expect($item->refresh())
        ->transcript_status->toBe(TranscriptStatus::Available)
        ->transcript->toBe([[
            'start' => 0.08,
            'text' => 'Today we shape a boule. Flour the bench lightly.',
            'lines' => [
                ['start' => 0.08, 'text' => 'Today we shape a boule.'],
                ['start' => 2.4, 'text' => 'Flour the bench lightly.'],
            ],
        ]]);
    Process::assertRan(fn ($process) => $process->command === ['/opt/tools/yt-dlp', '--dump-json', '--skip-download', '--no-playlist', '--no-warnings', 'https://www.youtube.com/watch?v=aaaaaaaaaaa']);
});

it('falls back to the watch page when yt-dlp fails', function () {
    config(['services.yt_dlp.path' => '/opt/tools/yt-dlp']);
    Process::fake(['*' => Process::result(errorOutput: 'ERROR: Sign in to confirm you are not a bot', exitCode: 1)]);
    Http::fake([
        'www.youtube.com/oembed*' => Http::response(['title' => 'Shaping a Boule', 'author_name' => 'Bread Channel']),
        'www.youtube.com/watch*' => Http::response(file_get_contents(fixture('youtube-watch.html'))),
        'www.youtube.com/api/timedtext?v=aaaaaaaaaaa&lang=en' => Http::response(file_get_contents(fixture('captions.xml'))),
    ]);
    $item = Item::factory()->video('aaaaaaaaaaa')->create(['fetch_status' => FetchStatus::Pending, 'transcript_status' => null]);

    FetchItemContent::dispatchSync($item);

    expect($item->refresh()->transcript_status)->toBe(TranscriptStatus::Available);
});

it('leaves a video playable without a transcript when captions come back empty', function () {
    Http::fake([
        'www.youtube.com/oembed*' => Http::response(['title' => 'Shaping a Boule', 'author_name' => 'Bread Channel']),
        'www.youtube.com/watch*' => Http::response(file_get_contents(fixture('youtube-watch.html'))),
        'www.youtube.com/api/timedtext*' => Http::response(''),
    ]);
    $item = Item::factory()->video('aaaaaaaaaaa')->create(['title' => null, 'fetch_status' => FetchStatus::Pending, 'transcript_status' => null]);

    FetchItemContent::dispatchSync($item);

    expect($item->refresh())
        ->fetch_status->toBe(FetchStatus::Ready)
        ->title->toBe('Shaping a Boule')
        ->transcript->toBeNull()
        ->transcript_status->toBe(TranscriptStatus::Unavailable)
        ->needsFetch()->toBeFalse();
});

it('still marks a video ready when YouTube cannot be reached at all', function () {
    Http::fake(['www.youtube.com/*' => Http::failedConnection()]);
    $item = Item::factory()->video('aaaaaaaaaaa')->create(['title' => null, 'fetch_status' => FetchStatus::Pending, 'transcript_status' => null]);

    FetchItemContent::dispatchSync($item);

    expect($item->refresh())
        ->fetch_status->toBe(FetchStatus::Ready)
        ->title->toBe('YouTube video aaaaaaaaaaa')
        ->transcript_status->toBe(TranscriptStatus::Unavailable);
});

it('marks the item failed when the job dies unexpectedly', function () {
    $item = Item::factory()->create(['fetch_status' => FetchStatus::Pending, 'content_html' => null]);

    (new FetchItemContent($item))->failed(new RuntimeException('Worker timed out'));

    expect($item->fresh())
        ->fetch_status->toBe(FetchStatus::Failed)
        ->fetch_error->toContain('Save the link again');
});
