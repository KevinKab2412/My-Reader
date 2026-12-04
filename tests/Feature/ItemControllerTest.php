<?php

use App\Enums\FetchStatus;
use App\Enums\ItemKind;
use App\Enums\ItemLocation;
use App\Jobs\FetchItemContent;
use App\Models\Feed;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

describe('store', function () {
    it('saves an article link to the inbox and queues fetching it', function () {
        Queue::fake([FetchItemContent::class]);
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->post(route('items.store'), ['url' => 'https://slow.example/bread'])
            ->assertRedirect(route('dashboard'))
            ->assertInertiaFlash('toast.message', 'Saved to your library.');

        $item = $user->items()->sole();
        expect($item)
            ->url->toBe('https://slow.example/bread')
            ->kind->toBe(ItemKind::Article)
            ->location->toBe(ItemLocation::Library)
            ->fetch_status->toBe(FetchStatus::Pending);
        Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $job) => $job->item->is($item));
    });

    it('recognises a YouTube link as a video and stores its canonical watch URL', function () {
        Queue::fake([FetchItemContent::class]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('items.store'), ['url' => 'https://youtu.be/aaaaaaaaaaa?si=share']);

        expect($user->items()->sole())
            ->kind->toBe(ItemKind::Video)
            ->video_id->toBe('aaaaaaaaaaa')
            ->url->toBe('https://www.youtube.com/watch?v=aaaaaaaaaaa');
    });

    it('adds https to a pasted address without a scheme', function () {
        Queue::fake([FetchItemContent::class]);
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('items.store'), ['url' => 'slow.example/bread']);

        expect($user->items()->sole()->url)->toBe('https://slow.example/bread');
    });

    it('moves an archived item back to the library instead of saving it twice', function () {
        Queue::fake([FetchItemContent::class]);
        $item = Item::factory()->location(ItemLocation::Archive)->create(['url' => 'https://slow.example/bread']);

        $this->actingAs($item->user)->post(route('items.store'), ['url' => 'https://slow.example/bread']);

        expect($item->user->items()->count())->toBe(1)
            ->and($item->fresh()->location)->toBe(ItemLocation::Library);
        Queue::assertNotPushed(FetchItemContent::class);
    });

    it('does not save a feed post twice when its link is clipped', function () {
        Queue::fake([FetchItemContent::class]);
        $feed = Feed::factory()->create();
        $item = Item::factory()->fromFeed($feed)->create(['url' => 'https://slow.example/bread']);

        $this->actingAs($feed->user)->post(route('items.store'), ['url' => 'https://slow.example/bread']);

        expect($feed->user->items()->count())->toBe(1)
            ->and($item->fresh()->location)->toBe(ItemLocation::Library);
    });

    it('rejects text that is not a web address', function (string $url) {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('items.store'), ['url' => $url])
            ->assertSessionHasErrors(['url' => 'Enter a full web address starting with http:// or https://.']);

        expect($user->items()->count())->toBe(0);
    })->with(['not a link', 'ftp://slow.example/file', 'javascript:alert(1)']);

    it('sends the bookmarklet window to the saved confirmation', function () {
        Queue::fake([FetchItemContent::class]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('items.store'), [
            'url' => 'https://slow.example/bread',
            'title' => 'The Quiet Craft of Bread',
            'from_bookmarklet' => true,
        ]);

        $item = $user->items()->sole();
        $response->assertRedirect(route('save.done', $item));
        expect($item->title)->toBe('The Quiet Craft of Bread');
    });

    it('tries fetching again when a link whose fetch failed is saved again', function () {
        Queue::fake([FetchItemContent::class]);
        $item = Item::factory()->create([
            'url' => 'https://slow.example/bread', 'fetch_status' => FetchStatus::Failed,
            'fetch_error' => 'Timed out', 'content_html' => null, 'has_full_content' => false,
        ]);

        $this->actingAs($item->user)->post(route('items.store'), ['url' => 'https://slow.example/bread']);

        expect($item->fresh()->fetch_status)->toBe(FetchStatus::Pending);
        Queue::assertPushed(FetchItemContent::class, fn (FetchItemContent $job) => $job->item->is($item));
    });

    it('subscribes to a YouTube channel pasted into the save box instead of saving its page', function (string $input) {
        Queue::fake([FetchItemContent::class]);
        Http::preventStrayRequests();
        Http::fake([
            'https://www.youtube.com/@breadchannel' => Http::response('<html><head><link rel="alternate" type="application/rss+xml" href="https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv"></head></html>'),
            'https://www.youtube.com/feeds/videos.xml?channel_id=UCabcdefghijklmnopqrstuv' => Http::response(file_get_contents(fixture('youtube-channel.xml'))),
        ]);
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('items.store'), ['url' => $input]);

        $feed = $user->feeds()->sole();
        $response->assertRedirect(route('feeds.show', $feed));
        expect($feed->title)->toBe('Bread Channel')
            ->and($user->items()->whereNull('feed_id')->count())->toBe(0);
        Queue::assertNotPushed(FetchItemContent::class);
    })->with([
        'channel link' => ['https://www.youtube.com/@breadchannel'],
        'bare handle' => ['@breadchannel'],
    ]);

    it('redirects guests to the login page', function () {
        $this->post(route('items.store'), ['url' => 'https://slow.example/bread'])->assertRedirect(route('login'));
    });
});

describe('show', function () {
    it('renders the cleaned article with its highlights', function () {
        $item = Item::factory()->create(['content_html' => '<p>Patience is the main ingredient.</p>']);
        $item->highlights()->create(['quote' => 'Patience', 'prefix' => '', 'suffix' => ' is the', 'position' => 0]);

        $this->actingAs($item->user)
            ->get(route('items.show', $item))
            ->assertInertia(fn (Assert $page) => $page
                ->component('items/Show')
                ->where('item.id', $item->id)
                ->where('item.content_html', '<p>Patience is the main ingredient.</p>')
                ->has('highlights', 1)
                ->where('highlights.0.quote', 'Patience'));
    });

    it('renders a video with its transcript', function () {
        $item = Item::factory()->video('aaaaaaaaaaa')->create([
            'transcript' => [['start' => 0.5, 'text' => 'Today we shape a boule.']],
        ]);

        $this->actingAs($item->user)
            ->get(route('items.show', $item))
            ->assertInertia(fn (Assert $page) => $page
                ->where('item.video_id', 'aaaaaaaaaaa')
                ->where('item.transcript.0.text', 'Today we shape a boule.'));
    });

    it('queues fetching the full article for a feed item that only has the feed summary', function () {
        Queue::fake([FetchItemContent::class]);
        $feed = Feed::factory()->create();
        $item = Item::factory()->fromFeed($feed)->create(['has_full_content' => false]);

        $this->actingAs($feed->user)->get(route('items.show', $item))->assertOk();

        expect($item->fresh()->fetch_status)->toBe(FetchStatus::Pending);
        Queue::assertPushed(FetchItemContent::class);
    });

    it('does not queue another fetch when the item already has its content', function () {
        Queue::fake([FetchItemContent::class]);
        $item = Item::factory()->create();

        $this->actingAs($item->user)->get(route('items.show', $item))->assertOk();

        Queue::assertNotPushed(FetchItemContent::class);
    });

    it('returns 404 for another user\'s item', function () {
        $item = Item::factory()->create();

        $this->actingAs(User::factory()->create())->get(route('items.show', $item))->assertNotFound();
    });
});

describe('update', function () {
    it('archives an item and brings it back to the library', function () {
        $item = Item::factory()->create();

        $this->actingAs($item->user)->patch(route('items.update', $item), ['location' => 'archive'])->assertRedirect();
        expect($item->fresh()->location)->toBe(ItemLocation::Archive);

        $this->actingAs($item->user)->patch(route('items.update', $item), ['location' => 'library'])->assertRedirect();
        expect($item->fresh()->location)->toBe(ItemLocation::Library);
    });

    it('rejects a location that no longer exists', function () {
        $item = Item::factory()->create();

        $this->actingAs($item->user)
            ->patch(route('items.update', $item), ['location' => 'later'])
            ->assertSessionHasErrors('location');

        expect($item->fresh()->location)->toBe(ItemLocation::Library);
    });

    it('saves a document note', function () {
        $item = Item::factory()->video()->create();

        $this->actingAs($item->user)->patch(route('items.update', $item), ['note' => 'Watch the shaping at 3:00.']);

        expect($item->fresh()->note)->toBe('Watch the shaping at 3:00.');
    });

    it('returns 404 when updating another user\'s item', function () {
        $item = Item::factory()->create();

        $this->actingAs(User::factory()->create())
            ->patch(route('items.update', $item), ['location' => 'archive'])
            ->assertNotFound();

        expect($item->fresh()->location)->toBe(ItemLocation::Library);
    });
});

describe('destroy', function () {
    it('deletes an item and returns to the library when leaving its page', function () {
        $item = Item::factory()->create();

        $this->actingAs($item->user)
            ->delete(route('items.destroy', [$item, 'leave' => 1]))
            ->assertRedirect(route('library'));

        $this->assertSoftDeleted($item);
    });

    it('treats deleting an already deleted item as done', function () {
        $item = Item::factory()->create();
        $item->delete();
        $deletedAt = $item->fresh()->deleted_at;
        $this->travel(5)->minutes();

        $this->actingAs($item->user)
            ->from(route('library'))
            ->delete(route('items.destroy', $item))
            ->assertRedirect(route('library'))
            ->assertInertiaFlash('toast.message', 'Deleted.');

        expect($item->fresh()->deleted_at->equalTo($deletedAt))->toBeTrue();
    });

    it('returns 404 when deleting another user\'s item', function () {
        $item = Item::factory()->create();

        $this->actingAs(User::factory()->create())->delete(route('items.destroy', $item))->assertNotFound();

        $this->assertNotSoftDeleted($item);
    });
});
