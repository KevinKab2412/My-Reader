<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Http\Requests\StoreFleetingNoteRequest;
use App\Http\Resources\NoteResource;
use App\Models\Note;
use App\Models\ProjectAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fleeting notes: quick captures that wait in the Inbox until they're developed or let go.
 */
class InboxController extends Controller
{
    public function index(Request $request): Response
    {
        [$notes, $later] = $request->user()->notes()
            ->where('type', NoteType::Fleeting)
            ->whereNull('reviewed_at')
            ->with('item')
            ->oldest()
            ->oldest('id')
            ->get()
            ->partition(fn (Note $note): bool => $note->later_at === null);

        return Inertia::render('notes/Inbox', [
            'notes' => NoteResource::collection($notes->values()),
            'later' => NoteResource::collection($later->values()),
            'projects' => fn () => $request->user()->notes()
                ->where('type', NoteType::Project)
                ->orderBy('title')
                ->get(['id', 'title']),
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

        DB::transaction(function () use ($note): void {
            $capture = $this->lockCapture($note);
            $capture->update([
                'type' => NoteType::Atomic,
                'capture' => $capture->body,
                'body' => Note::Template,
                'title' => null,
                'later_at' => null,
            ]);
        });

        return to_route('notes.show', $note);
    }

    /**
     * Let a fleeting note go. Only captures can be let go this way; developed notes stay.
     */
    public function destroy(Note $note): RedirectResponse
    {
        Gate::authorize('delete', $note);

        DB::transaction(fn () => $this->lockCapture($note)->delete());

        return back();
    }

    public function later(Note $note): RedirectResponse
    {
        Gate::authorize('update', $note);

        DB::transaction(function () use ($note): void {
            $capture = $this->lockCapture($note);
            $capture->update(['later_at' => $capture->later_at ?? now()]);
        });

        return back();
    }

    public function restore(Note $note): RedirectResponse
    {
        Gate::authorize('update', $note);

        DB::transaction(fn () => $this->lockCapture($note)->update(['later_at' => null]));

        return back();
    }

    public function task(Request $request, Note $note): RedirectResponse
    {
        Gate::authorize('update', $note);
        abort_unless($note->type === NoteType::Fleeting, 404);

        $validated = $request->validate([
            'project_id' => ['required', 'integer', Rule::exists('notes', 'id')
                ->where('user_id', $note->user_id)->where('type', NoteType::Project->value)],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        DB::transaction(function () use ($note, $validated): void {
            $project = Note::query()
                ->whereKey($validated['project_id'])
                ->where('user_id', $note->user_id)
                ->where('type', NoteType::Project)
                ->lockForUpdate()
                ->firstOrFail();
            $capture = Note::query()->where('type', NoteType::Fleeting)->lockForUpdate()->findOrFail($note->id);

            if ($capture->reviewed_at !== null) {
                if (ProjectAction::forProject($project)->where('capture_id', $capture->id)->exists()) {
                    return;
                }

                throw ValidationException::withMessages(['project_id' => 'This capture already belongs to a Project action.']);
            }

            ProjectAction::addToChecklist($project, $validated['body'], $capture);
            $capture->update(['reviewed_at' => now()]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Added to your Project actions.']);

        return back();
    }

    private function lockCapture(Note $note): Note
    {
        return Note::query()
            ->where('type', NoteType::Fleeting)
            ->whereNull('reviewed_at')
            ->lockForUpdate()
            ->findOrFail($note->id);
    }
}
