<?php

use App\Enums\NoteType;
use App\Models\Highlight;
use App\Models\Item;
use App\Models\Note;
use App\Models\NoteLink;
use App\Models\NoteThread;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

it('develops an Atomic draft with independent copies of every Literature reference', function () {
    $user = User::factory()->create();
    $item = Item::factory()->for($user)->create();
    $literature = Note::factory()->for($user)->for($item)->create([
        'type' => NoteType::Literature,
        'title' => 'What the speaker says',
        'body' => 'The two passages explain different parts of the claim.',
    ]);
    $first = Highlight::factory()->for($item)->create(['quote' => 'First exact passage', 'position' => 27, 'note' => 'My annotation']);
    $second = Highlight::factory()->for($item)->create(['quote' => 'Second exact passage', 'position' => 65]);

    foreach ([$first, $second] as $highlight) {
        $literature->references()->create([
            'item_id' => $item->id,
            'highlight_id' => $highlight->id,
            'quote' => $highlight->quote,
            'position' => $highlight->position,
            'source_url' => $item->url,
            'source_title' => $item->title,
        ]);
    }

    $this->actingAs($user)->post(route('notes.literature.develop', $literature))
        ->assertRedirect();

    $draft = Note::query()->where('type', NoteType::Atomic)->sole();

    expect($draft)->origin_note_id->toBe($literature->id)
        ->filed_at->toBeNull()
        ->body->toBe(Note::Template)
        ->and($draft->references()->orderBy('id')->pluck('highlight_id')->all())->toBe([$first->id, $second->id]);

    $this->get(route('notes.show', $draft))
        ->assertInertia(fn (Assert $page) => $page
            ->where('origin.id', $literature->id)
            ->where('references.0.highlight_id', $first->id)
            ->where('references.1.quote', $second->quote));

    $this->delete(route('notes.references.destroy', [$draft, $draft->references()->where('highlight_id', $first->id)->sole()]))
        ->assertRedirect();
    $this->delete(route('notes.references.destroy', [$draft, $literature->references()->firstOrFail()]))
        ->assertNotFound();

    expect($draft->references()->pluck('highlight_id')->all())->toBe([$second->id])
        ->and($literature->references()->count())->toBe(2)
        ->and($first->fresh()->note)->toBe('My annotation');
});

it('keeps a saved quote and source link when both the highlight and saved item are gone', function () {
    $note = Note::factory()->create();
    $item = Item::factory()->for($note->user)->create(['url' => 'https://example.com/reading']);
    $highlight = Highlight::factory()->for($item)->create(['quote' => 'The exact original text.']);

    $note->references()->create([
        'item_id' => $item->id,
        'highlight_id' => $highlight->id,
        'quote' => $highlight->quote,
        'source_url' => $item->url,
    ]);

    $item->forceDelete();

    $this->actingAs($note->user)->get(route('notes.show', $note))
        ->assertInertia(fn (Assert $page) => $page
            ->where('references.0.quote', 'The exact original text.')
            ->where('references.0.highlight_id', null)
            ->where('references.0.item', null)
            ->where('references.0.source_url', 'https://example.com/reading'));
});

it('keeps reference and note identities when classifying existing notes as Atomic', function () {
    $item = Item::factory()->create(['note' => 'Whole-source summary']);
    $note = Note::factory()->for($item->user)->for($item)->create([
        'title' => 'Existing draft or filed work',
        'body' => "## Idea\n\nExisting words.\n\n## Reasoning\n\nExisting example.",
        'filed_at' => now()->subDay()->startOfSecond(),
    ]);
    $draft = Note::factory()->for($item->user)->create(['filed_at' => null]);
    $link = NoteLink::factory()->create(['from_note_id' => $draft->id, 'to_note_id' => $note->id, 'reason' => 'This is the underlying claim.']);
    $entry = $item->user->indexEntries()->create(['note_id' => $note->id, 'keyword' => 'understanding']);
    $thread = NoteThread::factory()->for($note)->create(['quote' => 'Existing words.']);
    $message = $thread->messages()->create(['role' => 'assistant', 'content' => 'What supports this example?']);
    $capture = Note::factory()->for($item->user)->create(['type' => NoteType::Fleeting]);
    $highlight = Highlight::factory()->for($item)->create(['quote' => 'Exact passage', 'position' => 57, 'note' => 'Passage annotation']);

    $reference = $note->references()->create(['highlight_id' => $highlight->id, 'item_id' => $item->id, 'quote' => $highlight->quote]);
    DB::table('notes')->whereIn('id', [$note->id, $draft->id])->update(['type' => 'note']);

    $migration = require database_path('migrations/2026_12_04_173239_classify_existing_notes_as_atomic.php');
    $migration->up();

    expect($note->fresh())->type->toBe(NoteType::Atomic)
        ->body->toBe($note->body)
        ->and($note->fresh()->filed_at->equalTo($note->filed_at))->toBeTrue()
        ->and($note->fresh()->references()->sole()->id)->toBe($reference->id)
        ->and($reference->fresh())->position->toBe(57)->source_url->toBe($item->url)
        ->and($draft->fresh())->type->toBe(NoteType::Atomic)->filed_at->toBeNull()
        ->and($link->fresh())->from_note_id->toBe($draft->id)->to_note_id->toBe($note->id)->reason->toBe('This is the underlying claim.')
        ->and($entry->fresh())->note_id->toBe($note->id)->keyword->toBe('understanding')
        ->and($thread->fresh())->note_id->toBe($note->id)->quote->toBe('Existing words.')
        ->and($message->fresh()->content)->toBe('What supports this example?')
        ->and($capture->fresh()->type)->toBe(NoteType::Fleeting)
        ->and($item->fresh()->note)->toBe('Whole-source summary')
        ->and($highlight->fresh()->note)->toBe('Passage annotation');
});
