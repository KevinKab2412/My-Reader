<?php

use App\Enums\NoteRelation;
use App\Models\Note;
use App\Models\NoteLink;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function notePair(): array
{
    $user = User::factory()->create();

    return [$user, Note::factory()->for($user)->create(), Note::factory()->for($user)->create()];
}

describe('store', function () {
    it('connects two notes with a reason', function () {
        [$user, $from, $to] = notePair();

        $this->actingAs($user)
            ->post(route('notes.links.store', $from), ['to_note_id' => $to->id, 'relation' => 'extends', 'reason' => '  Adds the way to catch it.  '])
            ->assertRedirect();

        expect(NoteLink::sole())
            ->from_note_id->toBe($from->id)
            ->to_note_id->toBe($to->id)
            ->relation->toBe(NoteRelation::Extends)
            ->reason->toBe('Adds the way to catch it.');
    });

    it('needs a reason for a connection but not for a place', function () {
        [$user, $from, $to] = notePair();

        $this->actingAs($user)
            ->post(route('notes.links.store', $from), ['to_note_id' => $to->id, 'relation' => 'supports'])
            ->assertSessionHasErrors(['reason' => 'Say why, in one sentence.']);

        $this->actingAs($user)
            ->post(route('notes.links.store', $from), ['to_note_id' => $to->id, 'relation' => 'up'])
            ->assertSessionHasNoErrors();

        expect(NoteLink::sole()->relation)->toBe(NoteRelation::Up);
    });

    it('keeps one note above and one note after', function () {
        [$user, $note, $first] = notePair();
        $second = Note::factory()->for($user)->create();

        foreach (['up', 'next'] as $relation) {
            $this->actingAs($user)->post(route('notes.links.store', $note), ['to_note_id' => $first->id, 'relation' => $relation]);
            $this->actingAs($user)->post(route('notes.links.store', $note), ['to_note_id' => $second->id, 'relation' => $relation]);
        }

        expect($note->outgoingLinks()->orderBy('relation')->pluck('to_note_id', 'relation')->all())
            ->toBe(['next' => $second->id, 'up' => $second->id]);
    });

    it('refuses to put a note under one of its own notes', function () {
        [$user, $parent, $child] = notePair();
        NoteLink::factory()->relation(NoteRelation::Up)->create(['from_note_id' => $child->id, 'to_note_id' => $parent->id]);

        $this->actingAs($user)
            ->post(route('notes.links.store', $parent), ['to_note_id' => $child->id, 'relation' => 'up'])
            ->assertSessionHasErrors('relation');

        expect(NoteLink::count())->toBe(1);
    });

    it('refuses links to itself, to captures, and to someone else\'s notes', function () {
        [$user, $note] = notePair();
        $capture = Note::factory()->fleeting()->for($user)->create();
        $theirs = Note::factory()->create();

        foreach ([$note, $capture, $theirs] as $target) {
            $this->actingAs($user)
                ->post(route('notes.links.store', $note), ['to_note_id' => $target->id, 'relation' => 'up'])
                ->assertSessionHasErrors('to_note_id');
        }

        $this->actingAs($user)
            ->post(route('notes.links.store', $theirs), ['to_note_id' => $note->id, 'relation' => 'up'])
            ->assertNotFound();

        expect(NoteLink::count())->toBe(0);
    });
});

describe('destroy', function () {
    it('removes a link from my note', function () {
        [$user, $from, $to] = notePair();
        $link = NoteLink::factory()->create(['from_note_id' => $from->id, 'to_note_id' => $to->id]);

        $this->actingAs($user)->delete(route('notes.links.destroy', $link))->assertRedirect();

        expect(NoteLink::count())->toBe(0);
    });

    it('refuses someone else\'s link', function () {
        $link = NoteLink::factory()->create();

        $this->actingAs(User::factory()->create())->delete(route('notes.links.destroy', $link))->assertNotFound();

        expect(NoteLink::count())->toBe(1);
    });
});

describe('neighbourhood', function () {
    it('shows the notes around a note on its page', function () {
        $user = User::factory()->create();
        [$root, $parent, $note, $prev, $child, $other] = Note::factory()->for($user)->count(6)->create()->all();
        NoteLink::factory()->relation(NoteRelation::Up)->create(['from_note_id' => $parent->id, 'to_note_id' => $root->id]);
        NoteLink::factory()->relation(NoteRelation::Up)->create(['from_note_id' => $note->id, 'to_note_id' => $parent->id]);
        NoteLink::factory()->relation(NoteRelation::Next)->create(['from_note_id' => $note->id, 'to_note_id' => $prev->id]);
        NoteLink::factory()->relation(NoteRelation::Up)->create(['from_note_id' => $child->id, 'to_note_id' => $note->id]);
        NoteLink::factory()->create(['from_note_id' => $note->id, 'to_note_id' => $other->id, 'relation' => NoteRelation::Supports, 'reason' => 'Same claim.']);
        NoteLink::factory()->create(['from_note_id' => $other->id, 'to_note_id' => $note->id, 'relation' => NoteRelation::Challenges, 'reason' => 'Not always.']);

        $this->actingAs($user)
            ->get(route('notes.show', $note))
            ->assertInertia(fn (Assert $page) => $page
                ->where('neighbourhood.trail', [['id' => $root->id, 'title' => $root->title], ['id' => $parent->id, 'title' => $parent->title]])
                ->where('neighbourhood.up.note.id', $parent->id)
                ->where('neighbourhood.prev.note.id', $prev->id)
                ->where('neighbourhood.next', null)
                ->where('neighbourhood.down.0.note.id', $child->id)
                ->where('neighbourhood.connections.0.relation', 'supports')
                ->where('neighbourhood.connections.0.reason', 'Same claim.')
                ->where('neighbourhood.linkedFrom.0.relation', 'challenges')
                ->where('neighbourhood.linkedFrom.0.note.id', $other->id));
    });

    it('lets a placed note be filed', function () {
        [$user, $draft, $filed] = notePair();
        $filed->update(['filed_at' => now()]);
        $draft->update(['title' => 'A title', 'body' => "## Idea\n\nAn idea."]);
        NoteLink::factory()->relation(NoteRelation::Up)->create(['from_note_id' => $draft->id, 'to_note_id' => $filed->id]);

        $this->actingAs($user)->post(route('notes.file', $draft))->assertSessionHasNoErrors();

        expect($draft->fresh()->filed_at)->not->toBeNull();
    });
});
