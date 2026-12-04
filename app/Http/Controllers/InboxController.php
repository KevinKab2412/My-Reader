<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Http\Requests\StoreFleetingNoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fleeting notes: quick captures that wait in the Inbox until they're developed or let go.
 */
class InboxController extends Controller
{
    public function index(Request $request): Response
    {
        $notes = $request->user()->notes()
            ->where('type', NoteType::Fleeting)
            ->with('item')
            ->oldest()
            ->oldest('id')
            ->get();

        return Inertia::render('notes/Inbox', [
            'notes' => NoteResource::collection($notes),
        ]);
    }

    public function store(StoreFleetingNoteRequest $request): RedirectResponse
    {
        $request->user()->notes()->create([
            'type' => NoteType::Fleeting,
            'body' => trim($request->validated('body')),
            'item_id' => $request->validated('item_id'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Kept in your Inbox.']);

        return back();
    }

    /**
     * Develop a fleeting note into a draft note. The capture is kept beside the draft, never
     * copied into it, so the note starts empty and is written in my own words.
     */
    public function develop(Note $note): RedirectResponse
    {
        Gate::authorize('update', $note);

        abort_unless($note->type === NoteType::Fleeting, 404);

        $note->update([
            'type' => NoteType::Note,
            'capture' => $note->body,
            'body' => Note::Template,
            'title' => null,
        ]);

        return to_route('notes.show', $note);
    }

    /**
     * Let a fleeting note go. Only captures can be let go this way; developed notes stay.
     */
    public function destroy(Note $note): RedirectResponse
    {
        Gate::authorize('delete', $note);

        abort_unless($note->type === NoteType::Fleeting, 404);

        $note->delete();

        return back();
    }
}
