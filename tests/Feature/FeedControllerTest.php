<?php

use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Jobs\RefreshFeed;
use App\Models\Feed;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Http::preventStrayRequests());

describe('store', function () {
    it('finds a website\'s feed and puts its entries in the Feed inbox', function () {
        Http::fake([
            'https://slow.example' => Http::response(file_get_contents(fixture('site.html'))),
            'https://slow.example/feed.xml' => Http::response(file_get_contents(fixture('rss.xml'))),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('feeds.store'), ['url' => 'slow.example']);

        $feed = $user->feeds()->sole();
        $response->assertRedirect(route('feeds.show', $feed))
            ->assertInertiaFlash('toast.message', 'Subscribed to Slow Kitchen (2 items).');
        expect($feed)->title->toBe('Slow Kitchen')->url->toBe('https://slow.example/feed.xml')->is_youtube->toBeFalse();

        $bread = $feed->items()->where('guid', 'https://slow.example/?p=2')->sole();
        expect($bread)
            ->location->toBe(ItemLocation::Library)
            ->kind->toBe(ItemKind::Article)
            ->title->toBe('The Quiet Craft of Bread')
            ->author->toBe('Ada Baker')
            ->thumbnail_url->toBe('https://slow.example/images/bread.jpg')
            ->has_full_content->toBeFalse()
            ->and($bread->content_html)->toContain('Good bread asks for patience.')->not->toContain('<script')
            ->and($feed->items()->where('guid', 'https://slow.example/?p=1')->sole()->url)->toBe('https://slow.example/soup');
    });

    it('subscribes to a YouTube channel by its channel URL and imports its videos', function () {
        Http::fake([
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv' => Http::response(file_get_contents(fixture('youtube-channel.xml'))),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('feeds.store'), ['url' => 'https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv']);

        $feed = $user->feeds()->sole();
        expect($feed)->title->toBe('Bread Channel')->is_youtube->toBeTrue()
            ->and($feed->items()->orderByDesc('published_at')->first())
            ->kind->toBe(ItemKind::Video)
            ->video_id->toBe('aaaaaaaaaaa')
            ->url->toBe('https://www.youtube.com/watch?v=aaaaaaaaaaa')
            ->thumbnail_url->toBe('https://i1.ytimg.com/vi/aaaaaaaaaaa/hqdefault.jpg');
    });

    it('resolves a YouTube @handle through the channel page\'s feed link', function () {
        Http::fake([
            'https://www.youtube.com/@breadchannel' => Http::response('<html><head><link rel="alternate" type="application/rss+xml" title="RSS" href="https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv"></head></html>'),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv' => Http::response(file_get_contents(fixture('youtube-channel.xml'))),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('feeds.store'), ['url' => '@breadchannel'])->assertSessionHasNoErrors();

        expect($user->feeds()->sole()->url)->toBe('https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv');
    });

    it('subscribes to the channel that posted a YouTube video link', function (string $videoLink) {
        Http::fake([
            'https://www.youtube.com/watch?v=aaaaaaaaaaa' => Http::response('<script>var ytInitialPlayerResponse = {"videoDetails":{"videoId":"aaaaaaaaaaa","title":"Shaping a loaf","channelId":"UCabcdefghijklmnopqrstuv"},"endscreen":{"channelId":"UCzzzzzzzzzzzzzzzzzzzzzz"}};</script>'),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv' => Http::response(file_get_contents(fixture('youtube-channel.xml'))),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('feeds.store'), ['url' => $videoLink])->assertSessionHasNoErrors();

        expect($user->feeds()->sole())
            ->url->toBe('https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv')
            ->title->toBe('Bread Channel');
    })->with([
        'watch link' => ['https://www.youtube.com/watch?v=aaaaaaaaaaa'],
        'short link' => ['youtu.be/aaaaaaaaaaa'],
    ]);

    it('subscribes to a YouTube channel by its bare channel ID', function () {
        Http::fake([
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv' => Http::response(file_get_contents(fixture('youtube-channel.xml'))),
        ]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('feeds.store'), ['url' => 'UCabcdefghijklmnopqrstuv'])->assertSessionHasNoErrors();

        expect($user->feeds()->sole()->title)->toBe('Bread Channel');
    });

    it('explains when a video\'s channel cannot be found', function () {
        Http::fake(['https://www.youtube.com/watch?v=aaaaaaaaaaa' => Http::response('<html>Video unavailable</html>')]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('feeds.store'), ['url' => 'https://www.youtube.com/watch?v=aaaaaaaaaaa'])
            ->assertSessionHasErrors(['url' => 'Could not find the channel that posted this video.']);
    });

    it('explains when a page has no feed', function () {
        Http::fake(['https://plain.example' => Http::response('<html><head><title>Plain</title></head></html>')]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('feeds.store'), ['url' => 'https://plain.example'])
            ->assertSessionHasErrors(['url' => 'No RSS or Atom feed was found at that address.']);

        expect($user->feeds()->count())->toBe(0);
    });

    it('does not subscribe twice to the same feed', function () {
        Http::fake(['https://slow.example/feed.xml' => Http::response(file_get_contents(fixture('rss.xml')))]);
        $feed = Feed::factory()->create(['url' => 'https://slow.example/feed.xml']);

        $this->actingAs($feed->user)
            ->post(route('feeds.store'), ['url' => 'https://slow.example/feed.xml'])
            ->assertRedirect(route('feeds.show', $feed));

        expect($feed->user->feeds()->count())->toBe(1)->and($feed->items()->count())->toBe(0);
    });
});

it('lists followed feeds with their count of items in the library', function () {
    $feed = Feed::factory()->create();
    Item::factory()->fromFeed($feed)->count(2)->create();
    Item::factory()->fromFeed($feed)->location(ItemLocation::Archive)->create();
    Feed::factory()->create();

    $this->actingAs($feed->user)
        ->get(route('feeds.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Index')
            ->has('feeds', 1)
            ->where('feeds.0.library_count', 2));
});

it('shows only one feed\'s items in the library', function () {
    $feed = Feed::factory()->create();
    $current = Item::factory()->fromFeed($feed)->create();
    Item::factory()->fromFeed($feed)->location(ItemLocation::Archive)->create();
    Item::factory()->fromFeed(Feed::factory()->for($feed->user)->create())->create();

    $this->actingAs($feed->user)
        ->get(route('feeds.show', $feed))
        ->assertInertia(fn (Assert $page) => $page
            ->component('feeds/Show')
            ->where('feed.library_count', 1)
            ->has('items.data', 1)
            ->where('items.data.0.id', $current->id));
});

it('returns 404 for another user\'s feed', function () {
    $feed = Feed::factory()->create();

    $this->actingAs(User::factory()->create())->get(route('feeds.show', $feed))->assertNotFound();
});

describe('refresh all', function () {
    it('imports new items immediately for my feeds even when one feed fails', function () {
        config(['queue.default' => 'database']);

        $user = User::factory()->create();
        $unavailable = Feed::factory()->for($user)->create(['url' => 'https://offline.example/feed.xml']);
        $blog = Feed::factory()->for($user)->create(['url' => 'https://slow.example/feed.xml']);
        $channel = Feed::factory()->for($user)->create(['url' => 'https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv']);
        $otherFeed = Feed::factory()->create(['last_fetched_at' => null]);

        Http::fake([
            $unavailable->url => Http::response('Down', 503),
            $blog->url => Http::response(file_get_contents(fixture('rss.xml'))),
            $channel->url => Http::response(file_get_contents(fixture('youtube-channel.xml'))),
        ]);

        $this->actingAs($user)
            ->post(route('feeds.refresh-all'))
            ->assertRedirect(route('feeds.index'))
            ->assertInertiaFlash('toast.type', 'warning')
            ->assertInertiaFlash('toast.message', 'Refreshed 2 feeds. 1 feed failed.');

        Http::assertSentCount(3);
        $this->assertDatabaseCount('jobs', 0);
        expect($unavailable->fresh()->last_error)->toContain('503')
            ->and($blog->libraryItems()->count())->toBe(2)
            ->and($channel->libraryItems()->count())->toBe(2)
            ->and($otherFeed->fresh()->last_fetched_at)->toBeNull();
    });

    it('reports when there are no feeds to refresh', function () {
        $this->actingAs(User::factory()->create())
            ->post(route('feeds.refresh-all'))
            ->assertRedirect(route('feeds.index'))
            ->assertInertiaFlash('toast.message', 'No feeds to refresh.');

        Http::assertNothingSent();
    });
});

it('does not bring back items that were deleted or archived when the feed refreshes', function () {
    Http::fake(['https://slow.example/feed.xml' => Http::response(file_get_contents(fixture('rss.xml')))]);
    $feed = Feed::factory()->create(['url' => 'https://slow.example/feed.xml']);
    Item::factory()->fromFeed($feed)->create(['guid' => 'https://slow.example/?p=2'])->delete();
    Item::factory()->fromFeed($feed)->location(ItemLocation::Archive)->create(['guid' => 'https://slow.example/?p=1']);

    $this->actingAs($feed->user)->post(route('feeds.refresh', $feed))->assertRedirect();

    expect($feed->items()->withTrashed()->count())->toBe(2)
        ->and($feed->libraryItems()->count())->toBe(0);
});

it('links a post the user already saved to the feed instead of importing it twice', function () {
    Http::fake(['https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv' => Http::response(file_get_contents(fixture('youtube-channel.xml')))]);
    $user = User::factory()->create();
    $clipped = Item::factory()->for($user)->video('aaaaaaaaaaa')->location(ItemLocation::Archive)->create();

    $this->actingAs($user)->post(route('feeds.store'), ['url' => 'https://www.youtube.com/channel/UCabcdefghijklmnopqrstuv']);

    $feed = $user->feeds()->sole();
    expect($user->items()->count())->toBe(2)
        ->and($feed->items()->orderBy('video_id')->pluck('video_id')->all())->toBe(['aaaaaaaaaaa', 'bbbbbbbbbbb'])
        ->and($clipped->fresh())->feed_id->toBe($feed->id)->location->toBe(ItemLocation::Archive);
});

it('brings a feed\'s posts back to its page after unsubscribing and subscribing again', function () {
    Http::fake(['https://slow.example/feed.xml' => Http::response(file_get_contents(fixture('rss.xml')))]);
    $user = User::factory()->create();
    $this->actingAs($user)->post(route('feeds.store'), ['url' => 'https://slow.example/feed.xml']);
    $this->actingAs($user)->delete(route('feeds.destroy', $user->feeds()->sole()));

    $this->actingAs($user)
        ->post(route('feeds.store'), ['url' => 'https://slow.example/feed.xml'])
        ->assertInertiaFlash('toast.message', 'Subscribed to Slow Kitchen (2 items).');

    expect($user->items()->count())->toBe(2)
        ->and($user->feeds()->sole()->libraryItems()->count())->toBe(2);
});

it('does not re-import entries the user deleted before resubscribing', function () {
    Http::fake(['https://slow.example/feed.xml' => Http::response(file_get_contents(fixture('rss.xml')))]);
    $user = User::factory()->create();
    Item::factory()->for($user)->create(['url' => 'https://slow.example/bread'])->delete();

    $this->actingAs($user)->post(route('feeds.store'), ['url' => 'https://slow.example/feed.xml']);

    expect($user->feeds()->sole()->items()->pluck('url')->all())->toBe(['https://slow.example/soup'])
        ->and($user->items()->withTrashed()->count())->toBe(2);
});

it('imports a link once when the feed lists it twice', function () {
    Http::fake(['https://slow.example/feed.xml' => Http::response(rssFeed(
        '<item><title>Bread</title><link>https://slow.example/bread</link><guid>a</guid></item>'.
        '<item><title>Bread again</title><link>https://slow.example/bread</link><guid>b</guid></item>',
    ))]);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('feeds.store'), ['url' => 'https://slow.example/feed.xml']);

    expect($user->items()->count())->toBe(1);
});

it('keeps the feed\'s site link only when it is a web address', function (string $link, ?string $expected) {
    Http::fake(['https://slow.example/feed.xml' => Http::response(rssFeed('', $link))]);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('feeds.store'), ['url' => 'https://slow.example/feed.xml']);

    expect($user->feeds()->sole()->site_url)->toBe($expected);
})->with([
    'script link' => ['javascript:alert(document.cookie)', null],
    'relative link' => ['/about', 'https://slow.example/about'],
    'web address' => ['https://slow.example', 'https://slow.example'],
]);

it('uses media content as a thumbnail only when it is an image', function () {
    Http::fake(['https://slow.example/feed.xml' => Http::response(rssFeed(
        '<item><title>Episode</title><link>https://slow.example/episode</link>'.
        '<media:content url="https://slow.example/episode.mp3" medium="audio"/>'.
        '<description><![CDATA[<img src="https://slow.example/cover.jpg">]]></description></item>',
    ))]);
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('feeds.store'), ['url' => 'https://slow.example/feed.xml']);

    expect($user->items()->sole()->thumbnail_url)->toBe('https://slow.example/cover.jpg');
});

it('records the error when a feed cannot be refreshed', function () {
    Http::fake(['https://slow.example/feed.xml' => Http::response('Down', 503)]);
    $feed = Feed::factory()->create(['url' => 'https://slow.example/feed.xml']);

    RefreshFeed::dispatchSync($feed);

    expect($feed->fresh()->last_error)->toContain('503');
});

it('unsubscribes and deletes all of the feed\'s posts and their highlights', function () {
    $feed = Feed::factory()->create(['title' => 'Slow Kitchen']);
    $post = Item::factory()->fromFeed($feed)->create();
    $archived = Item::factory()->fromFeed($feed)->location(ItemLocation::Archive)->create();
    $highlight = Highlight::factory()->for($post)->create();
    $clipped = Item::factory()->for($feed->user)->create();
    $otherFeedPost = Item::factory()->fromFeed(Feed::factory()->for($feed->user)->create())->create();

    $this->actingAs($feed->user)
        ->delete(route('feeds.destroy', $feed))
        ->assertRedirect(route('feeds.index'))
        ->assertInertiaFlash('toast.message', 'Unsubscribed from Slow Kitchen and deleted its 2 posts.');

    $this->assertModelMissing($feed);
    $this->assertModelMissing($post);
    $this->assertModelMissing($archived);
    $this->assertModelMissing($highlight);
    $this->assertNotSoftDeleted($clipped);
    $this->assertNotSoftDeleted($otherFeedPost);
});

function rssFeed(string $items, string $link = 'https://slow.example'): string
{
    return '<?xml version="1.0"?><rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel>'.
        '<title>Slow Kitchen</title><link>'.htmlspecialchars($link).'</link>'.$items.'</channel></rss>';
}
