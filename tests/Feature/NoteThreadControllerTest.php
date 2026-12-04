<?php

use App\Ai\Agents\MarginAgent;
use App\Enums\ThreadKind;
use App\Models\Note;
use App\Models\NoteThread;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Prompts\AgentPrompt;

beforeEach(function () {
    config(['ai.providers.anthropic.key' => 'test-key']);
});

function noteForMargin(): Note
{
    return Note::factory()->for(User::factory())->create([
        'title' => 'Explaining from memory is the test of understanding',
        'body' => "## Idea\n\nIf I can explain it without the source, I understand it.\n\n## Reasoning\n\nSo every note should be written for a stranger.",
    ]);
}

/**
 * @return array<string, mixed>
 */
function passage(array $overrides = []): array
{
    return [
        'kind' => 'question',
        'quote' => 'So every note should be written for a stranger.',
        'prefix' => 'Reasoning ',
        'suffix' => '',
        'position' => 80,
        ...$overrides,
    ];
}

describe('store', function () {
    it('questions a passage beside the note without touching the note', function () {
        MarginAgent::fake(['Is the reader a stranger, or you in a year?']);
        $note = noteForMargin();
        $body = $note->body;

        $this->actingAs($note->user)
            ->post(route('notes.threads.store', $note), passage())
            ->assertRedirect();

        $thread = NoteThread::sole();
        expect($thread)
            ->kind->toBe(ThreadKind::Question)
            ->quote->toBe('So every note should be written for a stranger.')
            ->and($thread->messages->pluck('role')->all())->toBe(['user', 'assistant'])
            ->and($thread->messages->last()->content)->toBe('Is the reader a stranger, or you in a year?')
            ->and($note->fresh()->body)->toBe($body);

        MarginAgent::assertPrompted(fn (AgentPrompt $prompt): bool => str_contains($prompt->agent->instructions(), 'So every note should be written for a stranger.')
            && str_contains($prompt->agent->instructions(), 'you do not write my note'));
    });

    it('asks my own question about a selection', function () {
        MarginAgent::fake(['About the writing: it is meant to last as written.']);
        $note = noteForMargin();

        $this->actingAs($note->user)
            ->post(route('notes.threads.store', $note), passage(['kind' => 'ask', 'question' => 'Is "permanent" about storage?']))
            ->assertRedirect();

        expect(NoteThread::sole()->messages->first()->content)->toBe('Is "permanent" about storage?');
        MarginAgent::assertPrompted('Is "permanent" about storage?');
    });

    it('needs a question to ask', function () {
        MarginAgent::fake()->preventStrayPrompts();
        $note = noteForMargin();

        $this->actingAs($note->user)
            ->post(route('notes.threads.store', $note), passage(['kind' => 'ask', 'question' => '']))
            ->assertSessionHasErrors('question');

        MarginAgent::assertNeverPrompted();
    });

    it('stays silent when a nudge has nothing worth saying', function () {
        MarginAgent::fake([MarginAgent::Silent]);
        $note = noteForMargin();

        $this->actingAs($note->user)
            ->post(route('notes.threads.store', $note), passage(['kind' => 'nudge']))
            ->assertRedirect();

        expect(NoteThread::count())->toBe(0);
    });

    it('nudges on its own only when nudges are on and none is open', function () {
        MarginAgent::fake(['What idea does this position express?', 'Another nudge']);
        $note = noteForMargin();
        $automatic = passage(['kind' => 'nudge', 'automatic' => true]);

        $this->actingAs($note->user)->post(route('notes.threads.store', $note), $automatic);
        expect(NoteThread::count())->toBe(0);

        $note->update(['nudges_enabled' => true]);
        $this->post(route('notes.threads.store', $note), $automatic);
        $this->post(route('notes.threads.store', $note), $automatic);

        expect(NoteThread::count())->toBe(1);
        MarginAgent::assertPromptedTimes(1);
    });

    it('says the margin is not set up when there is no API key', function () {
        config(['ai.providers.anthropic.key' => null]);
        MarginAgent::fake()->preventStrayPrompts();
        $note = noteForMargin();

        $this->actingAs($note->user)
            ->post(route('notes.threads.store', $note), passage())
            ->assertRedirect()
            ->assertInertiaFlash('toast.type', 'error');

        expect(NoteThread::count())->toBe(0);
    });

    it('refuses someone else\'s note', function () {
        MarginAgent::fake()->preventStrayPrompts();

        $this->actingAs(User::factory()->create())
            ->post(route('notes.threads.store', noteForMargin()), passage())
            ->assertNotFound();
    });
});

describe('reply', function () {
    it('continues the thread with its history', function () {
        MarginAgent::fake(['Then write for that reader.']);
        $thread = NoteThread::factory()->for(noteForMargin())->create();
        $thread->messages()->createMany([
            ['role' => 'user', 'content' => 'Here is what I just wrote.'],
            ['role' => 'assistant', 'content' => 'Who is the reader?'],
        ]);

        $this->actingAs($thread->note->user)
            ->post(route('notes.threads.reply', $thread), ['body' => 'Me, later, without the book.'])
            ->assertRedirect();

        expect($thread->messages()->pluck('content')->all())->toBe([
            'Here is what I just wrote.', 'Who is the reader?', 'Me, later, without the book.', 'Then write for that reader.',
        ]);
        MarginAgent::assertPrompted(fn (AgentPrompt $prompt): bool => $prompt->prompt === 'Me, later, without the book.'
            && count(iterator_to_array($prompt->agent->messages())) === 2);
    });
});

describe('resolve and nudges', function () {
    it('puts a thread away so it no longer shows on the note', function () {
        $thread = NoteThread::factory()->for(noteForMargin())->create();

        $this->actingAs($thread->note->user)
            ->post(route('notes.threads.resolve', $thread))
            ->assertRedirect();

        $this->get(route('notes.show', $thread->note))
            ->assertInertia(fn (Assert $page) => $page->has('threads', 0)->where('marginReady', true));
    });

    it('turns nudges on for a note', function () {
        $note = noteForMargin();

        $this->actingAs($note->user)
            ->patch(route('notes.nudges', $note), ['enabled' => true])
            ->assertRedirect();

        expect($note->fresh()->nudges_enabled)->toBeTrue();
    });
});

it('shows open threads on the note, hiding the prompt behind a ⌘↵ question', function () {
    $thread = NoteThread::factory()->for(noteForMargin())->create();
    $thread->messages()->createMany([
        ['role' => 'user', 'content' => 'Here is what I just wrote.'],
        ['role' => 'assistant', 'content' => 'Who is the reader?'],
    ]);

    $this->actingAs($thread->note->user)
        ->get(route('notes.show', $thread->note))
        ->assertInertia(fn (Assert $page) => $page
            ->has('threads', 1)
            ->has('threads.0.messages', 1)
            ->where('threads.0.messages.0.content', 'Who is the reader?'));
});
