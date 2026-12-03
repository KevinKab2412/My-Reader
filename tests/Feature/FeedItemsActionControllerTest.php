<?php

use App\Enums\ItemLocation;
use App\Models\Feed;
use App\Models\Item;
use App\Models\User;

it('archives all of one feed\'s current items and nothing else', function () {
    $feed = Feed::factory()->create();
    $current = Item::factory()->fromFeed($feed)->count(3)->create();
    $alreadyKept = Item::factory()->fromFeed($feed)->location(ItemLocation::Later)->create();
    $otherFeedItem = Item::factory()->fromFeed(Feed::factory()->for($feed->user)->create())->create();

    $this->actingAs($feed->user)
        ->post(route('feeds.items.action', $feed), ['action' => 'archive', 'scope' => 'all'])
        ->assertRedirect()
        ->assertInertiaFlash('toast.message', 'Archived 3 items.');

    $current->each(fn (Item $item) => expect($item->fresh()->location)->toBe(ItemLocation::Archive));
    expect($alreadyKept->fresh()->location)->toBe(ItemLocation::Later)
        ->and($otherFeedItem->fresh()->location)->toBe(ItemLocation::Feed);
});

it('deletes all of one feed\'s current items', function () {
    $feed = Feed::factory()->create();
    Item::factory()->fromFeed($feed)->count(2)->create();
    $otherFeedItem = Item::factory()->fromFeed(Feed::factory()->for($feed->user)->create())->create();

    $this->actingAs($feed->user)->post(route('feeds.items.action', $feed), ['action' => 'delete', 'scope' => 'all']);

    expect($feed->unprocessedItems()->count())->toBe(0)
        ->and($feed->items()->onlyTrashed()->count())->toBe(2);
    $this->assertNotSoftDeleted($otherFeedItem);
});

it('applies an action to only the selected items', function (string $action, ItemLocation $expected) {
    $feed = Feed::factory()->create();
    [$first, $second, $untouched] = Item::factory()->fromFeed($feed)->count(3)->create();

    $this->actingAs($feed->user)->post(route('feeds.items.action', $feed), [
        'action' => $action, 'scope' => 'selected', 'ids' => [$first->id, $second->id],
    ]);

    expect($first->fresh()->location)->toBe($expected)
        ->and($second->fresh()->location)->toBe($expected)
        ->and($untouched->fresh()->location)->toBe(ItemLocation::Feed);
})->with([
    'keep' => ['keep', ItemLocation::Later],
    'archive' => ['archive', ItemLocation::Archive],
]);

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
        ->post(route('feeds.items.action', $feed), ['action' => 'publish', 'scope' => 'all'])
        ->assertSessionHasErrors('action');

    expect($item->fresh()->location)->toBe(ItemLocation::Feed);
});

it('returns 404 for another user\'s feed', function () {
    $feed = Feed::factory()->create();
    $item = Item::factory()->fromFeed($feed)->create();

    $this->actingAs(User::factory()->create())
        ->post(route('feeds.items.action', $feed), ['action' => 'delete', 'scope' => 'all'])
        ->assertNotFound();

    $this->assertNotSoftDeleted($item);
});
