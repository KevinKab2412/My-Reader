<?php

use App\Enums\NoteType;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\Note;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('lets one Literature note use several passages and lets another reuse a passage', function () {
    $source = Item::factory()->create(['note' => 'My whole-source summary']);
    $first = Highlight::factory()->for($source)->create(['quote' => 'First exact passage', 'position' => 12, 'note' => 'My existing annotation']);
    $second = Highlight::factory()->for($source)->create(['quote' => 'Second exact passage', 'position' => 37]);

    $this->actingAs($source->user)->from(route('items.show', $source))
        ->post(route('highlights.literature.store', $first), ['title' => 'What the two passages say'])
        ->assertRedirect();

    $literature = Note::query()->sole();

    $this->post(route('highlights.literature.store', $second), [
        'note_id' => $literature->id,
        'point' => 'What the author says here',
    ])->assertRedirect();
    $this->post(route('highlights.literature.store', $second), ['note_id' => $literature->id])->assertRedirect();
    $this->post(route('highlights.literature.store', $first), ['title' => 'Another reading of the first passage'])->assertRedirect();

    expect($literature->references()->orderBy('id')->pluck('highlight_id')->all())->toBe([$first->id, $second->id])
        ->and($literature->references()->where('highlight_id', $second->id)->sole()->point)->toBe('What the author says here')
        ->and($first->fresh()->note)->toBe('My existing annotation');

    $this->get(route('items.show', $source))
        ->assertInertia(fn (Assert $page) => $page
            ->where('item.note', 'My whole-source summary')
            ->has('literatureNotes', 2)
            ->where('literatureNotes.1.references.1.highlight_id', $second->id)
            ->where('literatureNotes.1.references.1.position', 37));
});

it('requires all passages on a Literature note to belong to the same accessible source', function () {
    $user = User::factory()->create();
    $source = Item::factory()->for($user)->create();
    $otherSource = Item::factory()->for($user)->create();
    $highlight = Highlight::factory()->for($otherSource)->create();
    $literature = Note::factory()->for($user)->for($source)->create(['type' => NoteType::Literature]);

    $this->actingAs($user)->post(route('highlights.literature.store', $highlight), ['note_id' => $literature->id])
        ->assertSessionHasErrors('note_id');

    $this->actingAs(User::factory()->create())
        ->patch(route('notes.literature.update', $literature), ['title' => 'Unauthorized'])
        ->assertNotFound();

    expect($literature->references()->count())->toBe(0);
});

it('saves Source overview fields beside the existing summary', function () {
    $source = Item::factory()->create(['note' => 'My existing summary']);

    $this->actingAs($source->user)
        ->patch(route('items.update', $source), ['source_overview' => ['capture' => 'Questions to revisit']])
        ->assertRedirect();
    $this->patch(route('items.update', $source), ['source_overview' => ['follow_up' => 'Find a second example']])
        ->assertRedirect();

    expect($source->fresh())->note->toBe('My existing summary')
        ->source_overview->toBe([
            'capture' => 'Questions to revisit',
            'follow_up' => 'Find a second example',
        ]);
});
