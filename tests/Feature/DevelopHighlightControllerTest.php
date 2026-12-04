<?php

use App\Enums\NoteType;
use App\Models\Highlight;
use App\Models\Note;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('develops a highlight into an empty draft that references it', function () {
    $highlight = Highlight::factory()->create(['quote' => 'Collecting is not knowing.']);
    $user = $highlight->item->user;

    $response = $this->actingAs($user)->post(route('highlights.develop', $highlight));

    $note = $user->notes()->sole();
    $response->assertRedirect(route('notes.show', $note));
    expect($note)
        ->type->toBe(NoteType::Note)
        ->body->toBe(Note::Template)
        ->item_id->toBe($highlight->item_id)
        ->and($note->references()->sole())
        ->highlight_id->toBe($highlight->id)
        ->quote->toBe('Collecting is not knowing.');
});

it('shows the reference on the note and the note on the highlight', function () {
    $highlight = Highlight::factory()->create(['quote' => 'Collecting is not knowing.']);
    $user = $highlight->item->user;
    $this->actingAs($user)->post(route('highlights.develop', $highlight));
    $note = $user->notes()->sole();
    $note->update(['title' => 'Collecting feels like learning']);

    $this->actingAs($user)
        ->get(route('notes.show', $note))
        ->assertInertia(fn (Assert $page) => $page
            ->where('references.0.quote', 'Collecting is not knowing.')
            ->where('references.0.item.id', $highlight->item_id));

    $this->actingAs($user)
        ->get(route('items.show', $highlight->item))
        ->assertInertia(fn (Assert $page) => $page
            ->where('highlights.0.developed_into', ['id' => $note->id, 'title' => 'Collecting feels like learning']));
});

it('keeps the reference when the highlight is removed', function () {
    $highlight = Highlight::factory()->create(['quote' => 'Collecting is not knowing.']);
    $this->actingAs($highlight->item->user)->post(route('highlights.develop', $highlight));

    $highlight->delete();

    expect(Note::sole()->references()->sole())->highlight_id->toBeNull()->quote->toBe('Collecting is not knowing.');
});

it('refuses someone else\'s highlight', function () {
    $highlight = Highlight::factory()->create();

    $this->actingAs(User::factory()->create())
        ->post(route('highlights.develop', $highlight))
        ->assertNotFound();

    expect(Note::count())->toBe(0);
});
