<?php

use App\Services\YouTube\YouTubeClient;

it('keeps timestamps that lead a pasted line', function () {
    expect(YouTubeClient::paragraphsFromText("1:02:03 Welcome back.\n\n0:05 Second part."))
        ->toEqual([
            ['start' => 3723, 'text' => 'Welcome back. Second part.', 'lines' => [
                ['start' => 3723, 'text' => 'Welcome back.'],
                ['start' => 5, 'text' => 'Second part.'],
            ]],
        ]);
});

it('keeps untimed pasted text as one paragraph per block', function () {
    expect(YouTubeClient::paragraphsFromText("First paragraph\ncontinues here.\n\nSecond paragraph."))
        ->toBe([
            ['start' => null, 'text' => 'First paragraph continues here.'],
            ['start' => null, 'text' => 'Second paragraph.'],
        ]);
});

it('starts a new paragraph once the text is long and a sentence ends', function () {
    $sentence = str_repeat('word ', 95).'end.';
    $lines = [
        ['start' => 0.0, 'text' => $sentence],
        ['start' => 10.0, 'text' => 'Next thought.'],
    ];

    $paragraphs = YouTubeClient::paragraphs([...$lines, ['start' => 20.0, 'text' => 'More.']]);

    expect($paragraphs)->toHaveCount(2)
        ->and($paragraphs[1]['start'])->toBe(20.0);
});

it('keeps each caption line and its start time inside the paragraph', function () {
    $paragraphs = YouTubeClient::paragraphs([
        ['start' => 0.5, 'text' => 'Should this PR merge?'],
        ['start' => 2.25, 'text' => 'Thanks to all the tools,'],
    ]);

    expect($paragraphs)->toBe([[
        'start' => 0.5,
        'text' => 'Should this PR merge? Thanks to all the tools,',
        'lines' => [
            ['start' => 0.5, 'text' => 'Should this PR merge?'],
            ['start' => 2.25, 'text' => 'Thanks to all the tools,'],
        ],
    ]]);
});

it('prefers the uploader\'s English captions, then automatic English, then the video\'s own language', function (array $subtitles, array $automatic, ?string $expected) {
    expect(YouTubeClient::pickCaptionUrl($subtitles, $automatic))->toBe($expected);
})->with([
    'uploaded English' => [
        ['en-GB' => [['ext' => 'json3', 'url' => 'uploaded-en']], 'fr' => [['ext' => 'json3', 'url' => 'uploaded-fr']]],
        ['en-orig' => [['ext' => 'json3', 'url' => 'auto-en']]],
        'uploaded-en',
    ],
    'automatic English' => [
        ['live_chat' => [['ext' => 'json3', 'url' => 'chat']]],
        ['de' => [['ext' => 'json3', 'url' => 'auto-de']], 'en-orig' => [['ext' => 'json3', 'url' => 'auto-en']]],
        'auto-en',
    ],
    'original English before a translation' => [
        [],
        ['en' => [['ext' => 'json3', 'url' => 'timedtext?lang=ar&tlang=en']], 'en-orig' => [['ext' => 'json3', 'url' => 'timedtext?lang=en']]],
        'timedtext?lang=en',
    ],
    'only a translation' => [
        [],
        ['en' => [['ext' => 'json3', 'url' => 'timedtext?lang=de&tlang=en']], 'de-orig' => [['ext' => 'json3', 'url' => 'timedtext?lang=de']]],
        'timedtext?lang=de',
    ],
    'uploaded in another language' => [
        ['fr' => [['ext' => 'json3', 'url' => 'uploaded-fr']]],
        ['fr-orig' => [['ext' => 'json3', 'url' => 'auto-fr']]],
        'uploaded-fr',
    ],
    'automatic in the video\'s language' => [
        [],
        ['de' => [['ext' => 'json3', 'url' => 'auto-de']], 'fr-orig' => [['ext' => 'json3', 'url' => 'auto-fr']]],
        'auto-fr',
    ],
    'no json3 track' => [
        [],
        ['en' => [['ext' => 'vtt', 'url' => 'auto-en-vtt']]],
        null,
    ],
]);

it('reads caption lines from YouTube\'s json3 format, skipping blank line breaks', function () {
    $json = json_encode(['events' => [
        ['tStartMs' => 0, 'dDurationMs' => 5000],
        ['tStartMs' => 1500, 'segs' => [['utf8' => 'Hello'], ['utf8' => '  there']]],
        ['tStartMs' => 2000, 'segs' => [['utf8' => "\n"]]],
    ]]);

    expect(YouTubeClient::parseJson3($json))->toBe([['start' => 1.5, 'text' => 'Hello there']])
        ->and(YouTubeClient::parseJson3('not json'))->toBe([]);
});
