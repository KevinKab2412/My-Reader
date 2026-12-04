<?php

namespace App\Http\Controllers;

use App\Ai\Agents\MarginAgent;
use App\Enums\NoteType;
use App\Enums\ThreadKind;
use App\Http\Requests\StoreNoteThreadRequest;
use App\Models\Note;
use App\Models\NoteThread;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Throwable;

/**
 * Conversations in a note's margin. The margin's replies are stored here, beside the note, and are
 * never written into the note itself.
 */
class NoteThreadController extends Controller
{
    /**
     * How long an automatic nudge waits after the last one before it may speak again.
     */
    private const int NudgeCooldownMinutes = 3;

    /**
     * Start a thread about a passage: a ⌘↵ question, an Ask, or a nudge that may stay silent.
     */
    public function store(StoreNoteThreadRequest $request, Note $note): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $kind = $request->enum('kind', ThreadKind::class) ?? ThreadKind::Question;
        $automatic = $request->boolean('automatic');

        if ($automatic && ! $this->mayNudge($note)) {
            return back();
        }

        if (! self::isConfigured()) {
            return $this->failed('The margin needs an ANTHROPIC_API_KEY in .env before it can answer.');
        }

        $prompt = match ($kind) {
            ThreadKind::Question => 'Here is what I just wrote. What should I ask myself about it?',
            ThreadKind::Ask => trim((string) $request->validated('question')),
            ThreadKind::Nudge => 'Is anything here worth a question?',
        };

        $agent = new MarginAgent($note, $kind, trim((string) $request->validated('quote')));

        try {
            $reply = trim((string) $agent->prompt($prompt));
        } catch (Throwable $exception) {
            report($exception);

            return $this->failed('The margin couldn\'t answer just now. Try again in a moment.');
        }

        if ($kind === ThreadKind::Nudge && ($reply === '' || str_starts_with($reply, MarginAgent::Silent))) {
            if (! $automatic) {
                Inertia::flash('toast', ['type' => 'info', 'message' => 'Nothing worth asking here yet. Keep writing.']);
            }

            return back();
        }

        $thread = $note->threads()->create([
            'kind' => $kind,
            'quote' => trim((string) $request->validated('quote')),
            'prefix' => (string) $request->validated('prefix'),
            'suffix' => (string) $request->validated('suffix'),
            'position' => $request->integer('position'),
        ]);

        $thread->messages()->createMany([
            ['role' => 'user', 'content' => $prompt],
            ['role' => 'assistant', 'content' => $reply],
        ]);

        return back();
    }

    /**
     * Answer the margin and hear back.
     */
    public function reply(Request $request, NoteThread $thread): RedirectResponse
    {
        Gate::authorize('update', $thread->note);

        $validated = $request->validate([
            'body' => ['required', 'string', 'max:1000'],
        ]);

        if (! self::isConfigured()) {
            return $this->failed('The margin needs an ANTHROPIC_API_KEY in .env before it can answer.');
        }

        $body = trim($validated['body']);

        try {
            $reply = trim((string) MarginAgent::forThread($thread)->prompt($body));
        } catch (Throwable $exception) {
            report($exception);

            return $this->failed('The margin couldn\'t answer just now. Try again in a moment.');
        }

        $thread->messages()->createMany([
            ['role' => 'user', 'content' => $body],
            ['role' => 'assistant', 'content' => $reply],
        ]);

        $thread->touch();

        return back();
    }

    /**
     * Put a thread away once it has done its job, or dismiss a nudge.
     */
    public function resolve(NoteThread $thread): RedirectResponse
    {
        Gate::authorize('update', $thread->note);

        $thread->update(['resolved_at' => now()]);

        return back();
    }

    /**
     * Let the margin nudge me while I write, or keep it quiet until I ask.
     */
    public function nudges(Request $request, Note $note): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Atomic, 404);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $note->update(['nudges_enabled' => $validated['enabled']]);

        return back();
    }

    public static function isConfigured(): bool
    {
        return filled(config('ai.providers.anthropic.key'));
    }

    /**
     * Whether an automatic nudge may speak: nudges are on, none is open, and the last was a while ago.
     */
    private function mayNudge(Note $note): bool
    {
        if (! $note->nudges_enabled) {
            return false;
        }

        $nudges = $note->threads()->where('kind', ThreadKind::Nudge);

        return ! (clone $nudges)->whereNull('resolved_at')->exists()
            && ! (clone $nudges)->where('created_at', '>', now()->subMinutes(self::NudgeCooldownMinutes))->exists();
    }

    private function failed(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }
}
