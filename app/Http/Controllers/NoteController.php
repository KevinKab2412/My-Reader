<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Http\Requests\UpdateNoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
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

    public function store(Request $request): RedirectResponse
    {
        $note = $request->user()->notes()->create([
            'type' => NoteType::Note,
            'body' => Note::Template,
        ]);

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
