<?php

use App\Services\YouTube\YouTube;

it('extracts the video id from every common YouTube link shape', function (string $url) {
    expect(YouTube::videoId($url))->toBe('aZBP6Ay8YX4');
})->with([
    'https://www.youtube.com/watch?v=aZBP6Ay8YX4',
    'https://youtube.com/watch?v=aZBP6Ay8YX4&t=42s&list=PL123',
    'https://m.youtube.com/watch?v=aZBP6Ay8YX4',
    'https://youtu.be/aZBP6Ay8YX4?si=abc',
    'https://www.youtube.com/shorts/aZBP6Ay8YX4',
    'https://www.youtube.com/embed/aZBP6Ay8YX4',
    'https://www.youtube.com/live/aZBP6Ay8YX4?feature=share',
    'https://music.youtube.com/watch?v=aZBP6Ay8YX4',
]);

it('does not treat other links as videos', function (string $url) {
    expect(YouTube::videoId($url))->toBeNull();
})->with([
    'https://www.youtube.com/@GoogleDevelopers',
    'https://www.youtube.com/watch?v=short',
    'https://notyoutube.com/watch?v=aZBP6Ay8YX4',
    'https://slow.example/bread',
]);

it('builds a channel feed URL only from a UC channel id', function () {
    expect(YouTube::channelFeedUrl('https://www.youtube.com/channel/UC_x5XG1OV2P6uZZ5FSM9Ttw/videos'))
        ->toBe('https://www.youtube.com/feeds/videos.xml?channel_id=UC_x5XG1OV2P6uZZ5FSM9Ttw')
        ->and(YouTube::channelFeedUrl('https://www.youtube.com/@GoogleDevelopers'))->toBeNull();
});

it('recognises YouTube channel pages', function (string $url, bool $isChannel) {
    expect(YouTube::isChannelUrl($url))->toBe($isChannel);
})->with([
    'handle' => ['https://www.youtube.com/@betterstack', true],
    'handle tab' => ['https://www.youtube.com/@betterstack/videos', true],
    'channel id' => ['https://www.youtube.com/channel/UC_x5XG1OV2P6uZZ5FSM9Ttw', true],
    'old custom name' => ['https://youtube.com/c/GoogleDevelopers', true],
    'old user name' => ['https://m.youtube.com/user/GoogleDevelopers', true],
    'video' => ['https://www.youtube.com/watch?v=aZBP6Ay8YX4', false],
    'short' => ['https://www.youtube.com/shorts/aZBP6Ay8YX4', false],
    'other site' => ['https://slow.example/@bread', false],
]);
