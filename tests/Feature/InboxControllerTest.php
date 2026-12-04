<?php

use App\Enums\NoteType;
use App\Models\Item;
use App\Models\Note;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

describe('index', function () {
    it('lists my fleeting notes oldest first, with the item each came from', function () {
        $user = User::factory()->create();
        $item = Item::factory()->for($user)->create(['title' => 'The Collector\'s Fallacy']);
        $newer = Note::factory()->fleeting()->for($user)->create(['created_at' => now()->subHour()]);
        $older = Note::factory()->fleeting()->for($user)->create(['created_at' => now()->subDays(3), 'item_id' => $item->id]);
        Note::factory()->for($user)->create();
        Note::factory()->fleeting()->create();

        $this->actingAs($user)
            ->get(route('notes.inbox'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('notes/Inbox')
                ->has('notes', 2)
                ->where('notes.0.id', $older->id)
                ->where('notes.0.item.title', 'The Collector\'s Fallacy')
                ->where('notes.1.id', $newer->id)
                ->where('notes.1.item', null)
                ->where('inboxCount', 2));
    });
});

describe('store', function () {
    it('keeps a capture in the Inbox, tied to the item I was reading', function () {
        $item = Item::factory()->create();

        $this->actingAs($item->user)
            ->post(route('notes.fleeting.store'), ['body' => "  The pile of saves is a debt.\n", 'item_id' => $item->id])
            ->assertRedirect();

        expect($item->user->notes()->sole())
            ->type->toBe(NoteType::Fleeting)
            ->body->toBe('The pile of saves is a debt.')
            ->item_id->toBe($item->id)
            ->title->toBeNull();
    });

    it('requires some text', function () {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('notes.fleeting.store'), ['body' => '   '])
            ->assertSessionHasErrors('body');

        expect($user->notes()->count())->toBe(0);
    });

    it('refuses to tie a capture to another user\'s item', function () {
        $user = User::factory()->create();
        $item = Item::factory()->create();

        $this->actingAs($user)
            ->post(route('notes.fleeting.store'), ['body' => 'x', 'item_id' => $item->id])
            ->assertSessionHasErrors('item_id');

        expect($user->notes()->count())->toBe(0);
    });
});

describe('destroy', function () {
    it('lets a fleeting note go', function () {
        $note = Note::factory()->fleeting()->create();

        $this->actingAs($note->user)
            ->delete(route('notes.fleeting.destroy', $note))
            ->assertRedirect();

        expect(Note::count())->toBe(0);
    });

    it('does not delete a developed note', function () {
        $note = Note::factory()->create();

        $this->actingAs($note->user)
            ->delete(route('notes.fleeting.destroy', $note))
            ->assertNotFound();

        expect(Note::count())->toBe(1);
    });

    it('returns 404 for another user\'s note', function () {
        $note = Note::factory()->fleeting()->create();

        $this->actingAs(User::factory()->create())
            ->delete(route('notes.fleeting.destroy', $note))
            ->assertNotFound();

        expect(Note::count())->toBe(1);
    });
});

describe('develop', function () {
    it('turns a fleeting note into an empty draft, keeping the capture beside it', function () {
        $note = Note::factory()->fleeting()->create(['body' => 'Collecting is not knowing.']);

        $this->actingAs($note->user)
            ->post(route('notes.fleeting.develop', $note))
            ->assertRedirect(route('notes.show', $note));

        expect($note->fresh())
            ->type->toBe(NoteType::Note)
            ->capture->toBe('Collecting is not knowing.')
            ->body->toBe(Note::Template)
            ->title->toBeNull()
            ->filed_at->toBeNull();
    });

    it('refuses to develop someone else\'s capture', function () {
        $note = Note::factory()->fleeting()->create();

        $this->actingAs(User::factory()->create())
            ->post(route('notes.fleeting.develop', $note))
            ->assertNotFound();

        expect($note->fresh()->type)->toBe(NoteType::Fleeting);
    });
});
