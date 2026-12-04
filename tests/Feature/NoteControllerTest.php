<?php

use App\Enums\NoteRelation;
use App\Models\Note;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function draftNote(array $attributes = []): Note
{
    return Note::factory()->create([
        'title' => 'Explaining from memory is the test of understanding',
        'body' => "## Idea\n\nIf I can explain it without the source, I understand it.\n\n## Reasoning\n",
        'filed_at' => null,
        ...$attributes,
    ]);
}

describe('index', function () {
    it('lists my notes with drafts first', function () {
        $user = User::factory()->create();
        $filed = Note::factory()->for($user)->create(['filed_at' => now()]);
        $draft = Note::factory()->for($user)->create(['filed_at' => null]);
        Note::factory()->fleeting()->for($user)->create();
        Note::factory()->create();

        $this->actingAs($user)
            ->get(route('notes.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('notes/Index')
                ->has('notes', 2)
                ->where('notes.0.id', $draft->id)
                ->where('notes.1.id', $filed->id)
                ->where('notesCount', 2));
    });
});

describe('store', function () {
    it('starts a draft with the Idea and Reasoning sections', function () {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('notes.store'));

        $note = $user->notes()->sole();
        $response->assertRedirect(route('notes.show', $note));
        expect($note->body)->toBe(Note::Template)->and($note->filed_at)->toBeNull();
    });

    it('can start a titled note that continues another note\'s line of thought', function () {
        $user = User::factory()->create();
        $before = Note::factory()->for($user)->create();

        $this->actingAs($user)->post(route('notes.store'), ['title' => ' Next step ', 'after' => $before->id]);

        $note = $user->notes()->latest('id')->first();
        expect($note->title)->toBe('Next step')
            ->and($note->outgoingLinks()->sole())
            ->relation->toBe(NoteRelation::Next)
            ->to_note_id->toBe($before->id);
    });
});

describe('show', function () {
    it('opens the editor with what the note needs before filing', function () {
        $note = draftNote(['title' => null, 'body' => Note::Template]);

        $this->actingAs($note->user)
            ->get(route('notes.show', $note))
            ->assertInertia(fn (Assert $page) => $page
                ->component('notes/Show')
                ->where('note.id', $note->id)
                ->where('missingForFiling', ['title', 'idea']));
    });

    it('does not open a fleeting note or someone else\'s note', function () {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('notes.show', Note::factory()->fleeting()->for($user)->create()))->assertNotFound();
        $this->actingAs($user)->get(route('notes.show', Note::factory()->create()))->assertNotFound();
    });
});

describe('update', function () {
    it('saves the title and body', function () {
        $note = draftNote();

        $this->actingAs($note->user)
            ->patch(route('notes.update', $note), ['title' => '  Recognition feels like knowing  ', 'body' => "## Idea\n\nNew words.\n"])
            ->assertRedirect();

        expect($note->fresh())
            ->title->toBe('Recognition feels like knowing')
            ->body->toBe("## Idea\n\nNew words.");
    });

    it('refuses someone else\'s note', function () {
        $note = draftNote();

        $this->actingAs(User::factory()->create())
            ->patch(route('notes.update', $note), ['title' => 'Mine now'])
            ->assertNotFound();
    });
});

describe('file', function () {
    it('files my first note without a place', function () {
        $note = draftNote();

        $this->actingAs($note->user)->post(route('notes.file', $note))->assertRedirect();

        expect($note->fresh()->filed_at)->not->toBeNull();
    });

    it('needs a title and an idea', function () {
        $note = draftNote(['title' => null, 'body' => "## Idea\n\n## Reasoning\n\nOnly reasons.\n"]);

        $this->actingAs($note->user)
            ->post(route('notes.file', $note))
            ->assertSessionHasErrors(['note' => 'This note still needs a title and an idea.']);

        expect($note->fresh()->filed_at)->toBeNull();
    });

    it('needs a place once other notes are filed', function () {
        $note = draftNote();
        Note::factory()->for($note->user)->create(['filed_at' => now()]);

        $this->actingAs($note->user)
            ->post(route('notes.file', $note))
            ->assertSessionHasErrors(['note' => 'This note still needs a place next to another note.']);

        expect($note->fresh()->filed_at)->toBeNull();
    });
});

describe('destroy', function () {
    it('deletes my note', function () {
        $note = draftNote();

        $this->actingAs($note->user)->delete(route('notes.destroy', $note))->assertRedirect(route('notes.index'));

        expect(Note::find($note->id))->toBeNull();
    });

    it('refuses someone else\'s note', function () {
        $note = draftNote();

        $this->actingAs(User::factory()->create())->delete(route('notes.destroy', $note))->assertNotFound();

        expect(Note::find($note->id))->not->toBeNull();
    });
});

describe('nearby', function () {
    it('suggests notes that share words with a draft that needs a place', function () {
        $user = User::factory()->create();
        $close = Note::factory()->for($user)->create(['title' => 'Highlighting creates an illusion of knowing', 'body' => "## Idea\n\nRecognition is mistaken for recall.", 'filed_at' => now()]);
        Note::factory()->for($user)->create(['title' => 'Gardens need patience', 'body' => "## Idea\n\nSoil first.", 'filed_at' => now()]);
        Note::factory()->create(['title' => 'Someone else on recognition', 'filed_at' => now()]);
        $draft = Note::factory()->for($user)->create(['title' => 'Recognition feels like knowing', 'body' => "## Idea\n\nFamiliar text feels understood.", 'filed_at' => null]);

        $this->actingAs($user)
            ->get(route('notes.show', $draft))
            ->assertInertia(fn (Assert $page) => $page
                ->has('nearby', 1)
                ->where('nearby.0', ['id' => $close->id, 'title' => 'Highlighting creates an illusion of knowing']));
    });
});
