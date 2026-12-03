<?php

use App\Enums\TranscriptStatus;
use App\Models\Item;
use App\Models\User;

it('stores a transcript copied from YouTube\'s transcript panel as timed paragraphs', function () {
    $item = Item::factory()->video()->create();

    $this->actingAs($item->user)
        ->put(route('items.transcript.update', $item), ['transcript' => "0:00\nToday we shape a boule.\n0:03\nFlour the bench lightly."])
        ->assertRedirect();

    expect($item->fresh())
        ->transcript_status->toBe(TranscriptStatus::Pasted)
        ->transcript->toEqual([['start' => 0, 'text' => 'Today we shape a boule. Flour the bench lightly.']]);
});

it('rejects a transcript for an article', function () {
    $item = Item::factory()->create();

    $this->actingAs($item->user)
        ->put(route('items.transcript.update', $item), ['transcript' => 'Hello'])
        ->assertSessionHasErrors(['transcript' => 'Only videos have transcripts.']);
});

it('returns 404 for another user\'s video', function () {
    $item = Item::factory()->video()->create();

    $this->actingAs(User::factory()->create())
        ->put(route('items.transcript.update', $item), ['transcript' => 'Hello'])
        ->assertNotFound();
});
