<?php

use App\Enums\NoteRelation;
use App\Models\Highlight;
use App\Models\IndexEntry;
use App\Models\Item;
use App\Models\Note;
use App\Models\NoteLink;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

describe('index', function () {
    it('lists each keyword with its notes and how many notes sit below them', function () {
        $user = User::factory()->create();
        $top = Note::factory()->for($user)->create(['title' => 'Understanding needs generation']);
        $middle = Note::factory()->for($user)->create();
        $bottom = Note::factory()->for($user)->create();
        NoteLink::factory()->relation(NoteRelation::Up)->create(['from_note_id' => $middle->id, 'to_note_id' => $top->id]);
        NoteLink::factory()->relation(NoteRelation::Up)->create(['from_note_id' => $bottom->id, 'to_note_id' => $middle->id]);
        IndexEntry::factory()->for($user)->create(['keyword' => 'Learning', 'note_id' => $top->id]);
        IndexEntry::factory()->create(['keyword' => 'Someone else']);

        $this->actingAs($user)
            ->get(route('notes.keywords.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('notes/Keywords')
                ->has('keywords', 1)
                ->where('keywords.0.keyword', 'Learning')
                ->where('keywords.0.entries.0.note.title', 'Understanding needs generation')
                ->where('keywords.0.entries.0.below', 2));
    });

    it('shows the loose ends still to tie in', function () {
        $user = User::factory()->create();
        $draft = Note::factory()->for($user)->create(['filed_at' => null, 'title' => 'Unplaced draft']);
        $lonely = Note::factory()->for($user)->create(['filed_at' => now(), 'title' => 'Lonely note']);
        $other = Note::factory()->for($user)->create(['filed_at' => now()]);
        NoteLink::factory()->create(['from_note_id' => $lonely->id, 'to_note_id' => $other->id]);
        $undeveloped = Highlight::factory()->for(Item::factory()->for($user))->create();
        $developed = Highlight::factory()->for(Item::factory()->for($user))->create();
        $other->references()->create(['highlight_id' => $developed->id, 'item_id' => $developed->item_id, 'quote' => 'q']);

        $this->actingAs($user)
            ->get(route('notes.keywords.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('looseEnds.unplaced.count', 1)
                ->where('looseEnds.unplaced.items.0.id', $draft->id)
                ->where('looseEnds.lonely.count', 2)
                ->where('looseEnds.sources.count', 1)
                ->where('looseEnds.sources.items.0.id', $undeveloped->item_id));
    });
});

describe('store', function () {
    it('points a keyword at a note', function () {
        $note = Note::factory()->create();

        $this->actingAs($note->user)
            ->post(route('notes.keywords.store'), ['keyword' => '  Writing ', 'note_id' => $note->id])
            ->assertRedirect();

        expect(IndexEntry::sole())->keyword->toBe('Writing')->note_id->toBe($note->id);
    });

    it('keeps each keyword to three notes', function () {
        $user = User::factory()->create();
        IndexEntry::factory()->for($user)->count(3)->create(['keyword' => 'Writing']);

        $this->actingAs($user)
            ->post(route('notes.keywords.store'), ['keyword' => 'Writing', 'note_id' => Note::factory()->for($user)->create()->id])
            ->assertSessionHasErrors('keyword');
    });

    it('refuses someone else\'s note and the same note twice', function () {
        $user = User::factory()->create();
        $mine = Note::factory()->for($user)->create();
        IndexEntry::factory()->for($user)->create(['keyword' => 'Writing', 'note_id' => $mine->id]);

        $this->actingAs($user)
            ->post(route('notes.keywords.store'), ['keyword' => 'Writing', 'note_id' => $mine->id])
            ->assertSessionHasErrors('note_id');

        $this->post(route('notes.keywords.store'), ['keyword' => 'Writing', 'note_id' => Note::factory()->create()->id])
            ->assertSessionHasErrors('note_id');
    });
});

describe('destroy', function () {
    it('removes my entry but not someone else\'s', function () {
        $entry = IndexEntry::factory()->create();

        $this->actingAs(User::factory()->create())
            ->delete(route('notes.keywords.destroy', $entry))
            ->assertNotFound();

        $this->actingAs($entry->user)
            ->delete(route('notes.keywords.destroy', $entry))
            ->assertRedirect();

        expect(IndexEntry::count())->toBe(0);
    });
});
