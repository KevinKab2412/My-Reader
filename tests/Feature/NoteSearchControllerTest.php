<?php

use App\Models\Item;
use App\Models\Note;
use App\Models\User;

it('finds my notes, sources and captures by their words', function () {
    $user = User::factory()->create();
    $note = Note::factory()->for($user)->create(['title' => 'Explaining from memory', 'body' => "## Idea\n\nRecall beats review."]);
    Note::factory()->for($user)->create(['title' => 'Something else', 'body' => '']);
    $item = Item::factory()->for($user)->create(['title' => 'Memory and learning']);
    $capture = Note::factory()->fleeting()->for($user)->create(['body' => 'A memory palace?']);
    Note::factory()->create(['title' => 'Memory, but not mine']);

    $this->actingAs($user)
        ->getJson(route('notes.search', ['q' => 'memory']))
        ->assertOk()
        ->assertJsonPath('results.0', ['kind' => 'note', 'id' => $note->id, 'title' => 'Explaining from memory', 'snippet' => 'Recall beats review.'])
        ->assertJsonPath('results.1.kind', 'source')
        ->assertJsonPath('results.1.id', $item->id)
        ->assertJsonPath('results.2.kind', 'fleeting')
        ->assertJsonPath('results.2.id', $capture->id)
        ->assertJsonCount(3, 'results');
});

it('can look only at other notes, for connecting', function () {
    $user = User::factory()->create();
    $current = Note::factory()->for($user)->create(['title' => 'Memory one']);
    $other = Note::factory()->for($user)->create(['title' => 'Memory two']);
    Item::factory()->for($user)->create(['title' => 'Memory source']);

    $this->actingAs($user)
        ->getJson(route('notes.search', ['q' => 'memory', 'only' => 'notes', 'except' => $current->id]))
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.id', $other->id);
});

it('treats wildcards as plain text', function () {
    $user = User::factory()->create();
    Note::factory()->for($user)->create(['title' => 'Nothing special']);

    $this->actingAs($user)
        ->getJson(route('notes.search', ['q' => '%']))
        ->assertJsonCount(0, 'results');
});
