<?php

use App\Enums\ItemLocation;
use App\Jobs\RefreshFeed;
use App\Models\Feed;
use App\Models\Item;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

it('lists unprocessed items from every followed feed, newest first', function () {
    Queue::fake([RefreshFeed::class]);
    $feed = Feed::factory()->create();
    $older = Item::factory()->fromFeed($feed)->create(['published_at' => now()->subDays(2)]);
    $newer = Item::factory()->fromFeed(Feed::factory()->for($feed->user)->create())->create(['published_at' => now()]);
    Item::factory()->for($feed->user)->create();
    Item::factory()->fromFeed(Feed::factory()->create())->create();

    $this->actingAs($feed->user)
        ->get(route('feed'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('feed/Index')
            ->has('items.data', 2)
            ->where('items.data.0.id', $newer->id)
            ->where('items.data.1.id', $older->id));
});

it('refreshes feeds that have not been checked recently', function () {
    Queue::fake([RefreshFeed::class]);
    $stale = Feed::factory()->create(['last_fetched_at' => now()->subHour()]);
    Feed::factory()->for($stale->user)->create(['last_fetched_at' => now()->subMinutes(5)]);

    $this->actingAs($stale->user)->get(route('feed'))->assertOk();

    Queue::assertPushed(RefreshFeed::class, 1);
    Queue::assertPushed(RefreshFeed::class, fn (RefreshFeed $job) => $job->feed->is($stale));
});

it('processes a feed item: keep moves it to Later, archive archives it, delete removes it', function () {
    $feed = Feed::factory()->create();
    [$keep, $archive, $delete] = Item::factory()->fromFeed($feed)->count(3)->create();

    $this->actingAs($feed->user)->patch(route('items.update', $keep), ['location' => 'later']);
    $this->actingAs($feed->user)->patch(route('items.update', $archive), ['location' => 'archive']);
    $this->actingAs($feed->user)->delete(route('items.destroy', $delete));

    expect($keep->fresh()->location)->toBe(ItemLocation::Later)
        ->and($archive->fresh()->location)->toBe(ItemLocation::Archive)
        ->and($feed->unprocessedItems()->count())->toBe(0);
    $this->assertSoftDeleted($delete);
});
