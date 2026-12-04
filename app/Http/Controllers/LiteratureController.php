<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Http\Resources\LiteratureNoteResource;
use App\Models\Highlight;
use App\Models\Note;
use App\Models\NoteReference;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class LiteratureController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('notes/Literature', [
            'literatureNotes' => LiteratureNoteResource::collection($request->user()->notes()
                ->where('type', NoteType::Literature)
                ->with(['item:id,title,url', 'references'])
                ->latest('updated_at')
                ->latest('id')
                ->get()),
        ]);
    }

    public function store(Request $request, Highlight $highlight): RedirectResponse
    {
        $item = $highlight->item;
        abort_if($item === null, 404);
        Gate::authorize('update', $highlight);

        $validated = $request->validate([
            'note_id' => [
                'nullable',
                'integer',
                Rule::exists('notes', 'id')
                    ->where('user_id', $request->user()->id)
                    ->where('type', NoteType::Literature->value)
                    ->where('item_id', $item->id),
            ],
            'title' => ['required_without:note_id', 'nullable', 'string', 'max:200'],
            'body' => ['nullable', 'string', 'max:20000'],
            'point' => ['nullable', 'string', 'max:20000'],
            'context' => ['nullable', 'string', 'max:20000'],
            'response' => ['nullable', 'string', 'max:20000'],
        ]);

        DB::transaction(function () use ($request, $highlight, $item, $validated): void {
            $note = isset($validated['note_id'])
                ? $request->user()->notes()
                    ->where('type', NoteType::Literature)
                    ->where('item_id', $item->id)
                    ->lockForUpdate()
                    ->whereKey($validated['note_id'])
                    ->firstOrFail()
                : $request->user()->notes()->create([
                    'type' => NoteType::Literature,
                    'item_id' => $item->id,
                    ...Arr::only($validated, ['title', 'body']),
                ]);

            $note->references()->firstOrCreate(['highlight_id' => $highlight->id], [
                'item_id' => $item->id,
                'quote' => $highlight->quote,
                'position' => $highlight->position,
                'source_title' => $item->title,
                'source_url' => $item->url,
                ...Arr::only($validated, ['point', 'context', 'response']),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Highlight saved to Literature note.']);

        return back();
    }

    public function update(Request $request, Note $note): RedirectResponse
    {
        $this->authorizeLiterature('update', $note);
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'reference' => ['sometimes', 'required', 'array:id,point,context,response'],
            'reference.id' => ['required_with:reference', 'integer'],
            'reference.point' => ['nullable', 'string', 'max:20000'],
            'reference.context' => ['nullable', 'string', 'max:20000'],
            'reference.response' => ['nullable', 'string', 'max:20000'],
        ]);

        DB::transaction(function () use ($validated, $note): void {
            if (isset($validated['reference'])) {
                $reference = $note->references()->whereKey($validated['reference']['id'])->firstOrFail();
                $reference->update(Arr::only($validated['reference'], ['point', 'context', 'response']));
            }

            $note->update(Arr::only($validated, ['title', 'body']));
        });

        return back();
    }

    public function destroy(Note $note): RedirectResponse
    {
        $this->authorizeLiterature('delete', $note);
        $item = $note->item;
        $note->delete();

        return $item ? to_route('items.show', ['item' => $item, 'tab' => 'literature']) : to_route('notes.literature.index');
    }

    public function destroyReference(Note $note, NoteReference $reference): RedirectResponse
    {
        $this->authorizeLiterature('update', $note);
        abort_unless($reference->note_id === $note->id, 404);

        DB::transaction(function () use ($note, $reference): void {
            $lockedNote = Note::query()->lockForUpdate()->findOrFail($note->id);
            $attached = $lockedNote->references()->findOrFail($reference->id);

            if ($lockedNote->references()->count() <= 1) {
                throw ValidationException::withMessages(['reference' => 'A Literature note needs at least one saved passage.']);
            }

            $attached->delete();
        });

        return back();
    }

    private function authorizeLiterature(string $ability, Note $note): void
    {
        Gate::authorize($ability, $note);
        abort_unless($note->type === NoteType::Literature, 404);
    }
}
