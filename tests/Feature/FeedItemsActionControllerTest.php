<?php

use App\Enums\ItemLocation;
use App\Models\Feed;
use App\Models\Item;
use App\Models\User;

it('archives all of one feed\'s items in the library and nothing else', function () {
    $feed = Feed::factory()->create();
    $current = Item::factory()->fromFeed($feed)->count(3)->create();
    $alreadyArchived = Item::factory()->fromFeed($feed)->location(ItemLocation::Archive)->create(['location_changed_at' => now()->subWeek()]);
    $otherFeedItem = Item::factory()->fromFeed(Feed::factory()->for($feed->user)->create())->create();

    $this->actingAs($feed->user)
        ->post(route('feeds.items.action', $feed), ['action' => 'archive', 'scope' => 'all'])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Archived 3 items.');

    $current->each(fn (Item $item) => expect($item->fresh()->location)->toBe(ItemLocation::Archive));
    expect($alreadyArchived->fresh()->location_changed_at->isBefore(now()->subDay()))->toBeTrue()
        ->and($otherFeedItem->fresh()->location)->toBe(ItemLocation::Library);
});

it('deletes all of one feed\'s items in the library', function () {
    $feed = Feed::factory()->create();
    Item::factory()->fromFeed($feed)->count(2)->create();
    $otherFeedItem = Item::factory()->fromFeed(Feed::factory()->for($feed->user)->create())->create();

    $this->actingAs($feed->user)->post(route('feeds.items.action', $feed), ['action' => 'delete', 'scope' => 'all']);

    expect($feed->libraryItems()->count())->toBe(0)
        ->and($feed->items()->onlyTrashed()->count())->toBe(2);
    $this->assertNotSoftDeleted($otherFeedItem);
});

it('archives only the selected items', function () {
    $feed = Feed::factory()->create();
    [$first, $second, $untouched] = Item::factory()->fromFeed($feed)->count(3)->create();

    $this->actingAs($feed->user)->post(route('feeds.items.action', $feed), [
        'action' => 'archive', 'scope' => 'selected', 'ids' => [$first->id, $second->id],
    ]);

    expect($first->fresh()->location)->toBe(ItemLocation::Archive)
        ->and($second->fresh()->location)->toBe(ItemLocation::Archive)
        ->and($untouched->fresh()->location)->toBe(ItemLocation::Library);
});

it('deletes only the selected items', function () {
    $feed = Feed::factory()->create();
    [$selected, $untouched] = Item::factory()->fromFeed($feed)->count(2)->create();

    $this->actingAs($feed->user)->post(route('feeds.items.action', $feed), [
        'action' => 'delete', 'scope' => 'selected', 'ids' => [$selected->id],
    ]);

    $this->assertSoftDeleted($selected);
    $this->assertNotSoftDeleted($untouched);
});

it('ignores selected ids that belong to a different feed', function () {
    $feed = Feed::factory()->create();
    $foreign = Item::factory()->fromFeed(Feed::factory()->create())->create();

    $this->actingAs($feed->user)->post(route('feeds.items.action', $feed), [
        'action' => 'delete', 'scope' => 'selected', 'ids' => [$foreign->id],
    ]);

    $this->assertNotSoftDeleted($foreign);
});

it('requires a selection when acting on selected items', function () {
    $feed = Feed::factory()->create();

    $this->actingAs($feed->user)
        ->post(route('feeds.items.action', $feed), ['action' => 'archive', 'scope' => 'selected'])
        ->assertSessionHasErrors('ids');
});

it('rejects an unknown action', function () {
    $feed = Feed::factory()->create();
    $item = Item::factory()->fromFeed($feed)->create();

    $this->actingAs($feed->user)
        ->post(route('feeds.items.action', $feed), ['action' => 'keep', 'scope' => 'all'])
        ->assertSessionHasErrors('action');

    expect($item->fresh()->location)->toBe(ItemLocation::Library);
});

it('returns 404 for another user\'s feed', function () {
    $feed = Feed::factory()->create();
    $item = Item::factory()->fromFeed($feed)->create();

    $this->actingAs(User::factory()->create())
        ->post(route('feeds.items.action', $feed), ['action' => 'delete', 'scope' => 'all'])
        ->assertNotFound();

    $this->assertNotSoftDeleted($item);
});
