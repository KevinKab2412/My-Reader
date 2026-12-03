<?php

use App\Services\YouTube\YouTubeClient;

it('keeps timestamps that lead a pasted line', function () {
    expect(YouTubeClient::paragraphsFromText("1:02:03 Welcome back.\n\n0:05 Second part."))
        ->toEqual([
            ['start' => 3723, 'text' => 'Welcome back. Second part.'],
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
