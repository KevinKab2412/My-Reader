<?php

namespace App\Http\Controllers;

use App\Actions\LinkNotes;
use App\Enums\NoteRelation;
use App\Enums\NoteType;
use App\Enums\ThreadKind;
use App\Http\Requests\UpdateNoteRequest;
use App\Http\Resources\NoteNeighbourhoodResource;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use App\Models\NoteReference;
use App\Models\NoteThread;
use App\Models\NoteThreadMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Notes in the slip-box: each states one idea in my own words, starts as a draft, and is filed
 * once it has a title, an idea and a place.
 */
class NoteController extends Controller
{
    public function index(Request $request): Response
    {
        $notes = $request->user()->notes()
            ->where('type', NoteType::Note)
            ->orderByRaw('filed_at is not null')
            ->latest('updated_at')
            ->latest('id')
            ->get();

        return Inertia::render('notes/Index', [
            'notes' => NoteResource::collection($notes),
        ]);
    }

    /**
     * Start a draft, optionally titled, or continuing the line of thought after another note.
     */
    public function store(Request $request, LinkNotes $linkNotes): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'after' => ['nullable', 'integer', Rule::exists('notes', 'id')->where('user_id', $request->user()->id)->where('type', NoteType::Note->value)],
        ]);

        $note = $request->user()->notes()->create([
            'type' => NoteType::Note,
            'title' => filled($validated['title'] ?? null) ? trim($validated['title']) : null,
            'body' => Note::Template,
        ]);

        if (isset($validated['after'])) {
            $linkNotes->handle($note, $request->user()->notes()->findOrFail($request->integer('after')), NoteRelation::Next, null);
        }

        return to_route('notes.show', $note);
    }

    public function show(Note $note): Response
    {
        Gate::authorize('view', $note);

        abort_unless($note->type === NoteType::Note, 404);

        $note->load('item');

        return Inertia::render('notes/Show', [
            'note' => new NoteResource($note),
            'missingForFiling' => $note->missingForFiling(),
            'neighbourhood' => new NoteNeighbourhoodResource($note),
            'references' => $note->references()->with('item')->get()->map(fn (NoteReference $reference): array => [
                'id' => $reference->id,
                'quote' => $reference->quote,
                'item' => $reference->item ? ['id' => $reference->item->id, 'title' => $reference->item->title ?? $reference->item->url, 'site' => parse_url($reference->item->url, PHP_URL_HOST)] : null,
            ]),
            'threads' => fn () => $note->threads()->whereNull('resolved_at')->with('messages')->oldest('id')->get()->map(fn (NoteThread $thread): array => [
                'id' => $thread->id,
                'kind' => $thread->kind,
                'quote' => $thread->quote,
                'prefix' => $thread->prefix ?? '',
                'suffix' => $thread->suffix ?? '',
                'position' => $thread->position,
                'messages' => $thread->messages
                    ->reject(fn (NoteThreadMessage $message, int $index): bool => $index === 0 && $thread->kind !== ThreadKind::Ask)
                    ->map(fn (NoteThreadMessage $message): array => ['id' => $message->id, 'role' => $message->role, 'content' => $message->content])
                    ->values(),
            ]),
            'marginReady' => NoteThreadController::isConfigured(),
            'nearby' => fn () => $note->filed_at === null && $note->missingForFiling() !== [] ? $note->nearby()->map(NoteNeighbourhoodResource::brief(...)) : [],
        ]);
    }

    public function update(UpdateNoteRequest $request, Note $note): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Note, 404);

        $note->update([
            ...$request->validated(),
            ...($request->has('title') ? ['title' => trim((string) $request->validated('title')) ?: null] : []),
        ]);

        return back();
    }

    /**
     * File a note in the slip-box once it has everything it needs.
     */
    public function file(Note $note): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Note, 404);

        $missing = $note->missingForFiling();

        if ($missing !== []) {
            $needs = [];

            foreach ($missing as $need) {
                $needs[] = match ($need) {
                    'title' => 'a title',
                    'idea' => 'an idea',
                    'place' => 'a place next to another note',
                };
            }

            throw ValidationException::withMessages([
                'note' => 'This note still needs '.Arr::join($needs, ', ', ' and ').'.',
            ]);
        }

        $note->update(['filed_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Filed in your slip-box.']);

        return back();
    }

    public function destroy(Note $note): RedirectResponse
    {
        Gate::authorize('delete', $note);

        abort_unless($note->type === NoteType::Note, 404);

        $note->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Note deleted.']);

        return to_route('notes.index');
    }
}
