<?php

use App\Enums\ItemLocation;
use App\Models\Feed;
use App\Models\Item;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('lists the user\'s inbox items, newest first, with counts per location', function () {
    $user = User::factory()->create();
    $older = Item::factory()->for($user)->create(['location_changed_at' => now()->subDay()]);
    $newer = Item::factory()->for($user)->create(['location_changed_at' => now()]);
    Item::factory()->for($user)->location(ItemLocation::Archive)->create();
    Item::factory()->fromFeed(Feed::factory()->for($user)->create())->create();
    Item::factory()->create();

    $this->actingAs($user)
        ->get(route('library'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('library/Index')
            ->where('location', 'inbox')
            ->where('items.data.0.id', $newer->id)
            ->where('items.data.1.id', $older->id)
            ->has('items.data', 2)
            ->where('counts.inbox', 2)
            ->where('counts.archive', 1)
            ->missing('counts.feed'));
});

it('filters the library to videos in a location', function () {
    $user = User::factory()->create();
    $video = Item::factory()->for($user)->video()->location(ItemLocation::Later)->create();
    Item::factory()->for($user)->location(ItemLocation::Later)->create();
    Item::factory()->for($user)->video('ccccccccccc')->create();

    $this->actingAs($user)
        ->get(route('library', ['location' => 'later', 'kind' => 'video']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('kind', 'video')
            ->has('items.data', 1)
            ->where('items.data.0.id', $video->id));
});

it('falls back to the inbox when asked for the feed location', function () {
    $user = User::factory()->create();
    Item::factory()->fromFeed(Feed::factory()->for($user)->create())->create();

    $this->actingAs($user)
        ->get(route('library', ['location' => 'feed']))
        ->assertInertia(fn (Assert $page) => $page->where('location', 'inbox')->has('items.data', 0));
});
