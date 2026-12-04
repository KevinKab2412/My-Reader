<?php

use App\Enums\ItemLocation;
use App\Jobs\RefreshFeed;
use App\Models\Feed;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => Queue::fake([RefreshFeed::class]));

it('shows saved links and feed posts in one stream, newest arrivals first', function () {
    $user = User::factory()->create();
    $feed = Feed::factory()->for($user)->create(['last_fetched_at' => now()]);
    $clippedYesterday = Item::factory()->for($user)->create(['location_changed_at' => now()->subDay()]);
    $olderPost = Item::factory()->fromFeed($feed)->create(['location_changed_at' => now(), 'published_at' => now()->subWeek()]);
    $newerPost = Item::factory()->fromFeed($feed)->create(['location_changed_at' => now(), 'published_at' => now()->subHour()]);
    Item::factory()->for($user)->location(ItemLocation::Archive)->create();
    Item::factory()->create();

    $this->actingAs($user)
        ->get(route('library'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('library/Index')
            ->where('location', 'library')
            ->has('items.data', 3)
            ->where('items.data.0.id', $newerPost->id)
            ->where('items.data.1.id', $olderPost->id)
            ->where('items.data.2.id', $clippedYesterday->id)
            ->where('counts.library', 3)
            ->where('counts.archive', 1));
});

it('filters the archive to videos', function () {
    $user = User::factory()->create();
    $video = Item::factory()->for($user)->video()->location(ItemLocation::Archive)->create();
    Item::factory()->for($user)->location(ItemLocation::Archive)->create();
    Item::factory()->for($user)->video('ccccccccccc')->create();

    $this->actingAs($user)
        ->get(route('library', ['location' => 'archive', 'kind' => 'video']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('kind', 'video')
            ->has('items.data', 1)
            ->where('items.data.0.id', $video->id));
});

it('shows the library stream when asked for an unknown location', function () {
    $user = User::factory()->create();
    Item::factory()->for($user)->create();

    $this->actingAs($user)
        ->get(route('library', ['location' => 'later']))
        ->assertInertia(fn (Assert $page) => $page->where('location', 'library')->has('items.data', 1));
});

it('refreshes feeds that have not been checked recently', function () {
    $stale = Feed::factory()->create(['last_fetched_at' => now()->subHour()]);
    Feed::factory()->for($stale->user)->create(['last_fetched_at' => now()->subMinutes(5)]);

    $this->actingAs($stale->user)->get(route('library'))->assertOk();

    Queue::assertPushed(RefreshFeed::class, 1);
    Queue::assertPushed(RefreshFeed::class, fn (RefreshFeed $job) => $job->feed->is($stale));
});
