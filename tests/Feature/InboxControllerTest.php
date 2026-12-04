<?php

use App\Enums\NoteType;
use App\Models\Item;
use App\Models\Note;
use App\Models\ProjectAction;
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
            ->type->toBe(NoteType::Atomic)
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

it('sets a capture aside, excludes it from the Inbox badge and returns it on request', function () {
    $capture = Note::factory()->fleeting()->create();

    $this->actingAs($capture->user)
        ->patch(route('notes.fleeting.later', $capture))->assertRedirect();
    $this->get(route('notes.inbox'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('notes', 0)
            ->has('later', 1)
            ->where('later.0.id', $capture->id)
            ->where('inboxCount', 0));

    $this->patch(route('notes.fleeting.restore', $capture))->assertRedirect();
    $this->get(route('notes.inbox'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('later', 0)
            ->where('notes.0.id', $capture->id)
            ->where('inboxCount', 1));
});

it('turns a capture into one Project checkbox and preserves its original text and source', function () {
    $source = Item::factory()->create(['title' => 'Onboarding ideas']);
    $capture = Note::factory()->fleeting()->for($source->user)->create([
        'body' => 'Ask Maya what confused her.',
        'item_id' => $source->id,
    ]);
    $project = Note::factory()->for($capture->user)->create(['type' => NoteType::Project]);
    $payload = ['project_id' => $project->id, 'body' => 'Ask Maya about onboarding'];

    $this->actingAs($capture->user)
        ->post(route('notes.fleeting.task', $capture), $payload)->assertRedirect();
    $this->post(route('notes.fleeting.task', $capture), $payload)->assertRedirect();

    $this->get(route('notes.inbox'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('notes', 0)
            ->has('later', 0)
            ->where('inboxCount', 0));
    $this->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->has('actions', 1)
            ->where('actions.0.body', 'Ask Maya about onboarding')
            ->where('actions.0.done', false)
            ->where('actions.0.capture.body', 'Ask Maya what confused her.')
            ->where('actions.0.capture.source.href', route('items.show', $source)));

    $action = ProjectAction::forProject($project)->sole();
    $this->delete(route('projects.actions.destroy', [$project, $action]))->assertRedirect();
    $this->get(route('notes.inbox'))
        ->assertInertia(fn (Assert $page) => $page->where('notes.0.id', $capture->id)->where('inboxCount', 1));
});

it('refuses to turn a capture into a checkbox on another user’s project', function () {
    $capture = Note::factory()->fleeting()->create();
    $project = Note::factory()->create(['type' => NoteType::Project]);

    $this->actingAs($capture->user)
        ->post(route('notes.fleeting.task', $capture), ['project_id' => $project->id, 'body' => $capture->body])
        ->assertSessionHasErrors('project_id');

    expect($capture->fresh()->reviewed_at)->toBeNull();
});
