<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Models\Highlight;
use App\Models\Note;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Develops a highlight into a draft note. The highlight is kept as the note's reference and
 * pinned above it while I write, so the note itself starts empty and in my own words.
 */
class DevelopHighlightController extends Controller
{
    public function __invoke(Request $request, Highlight $highlight): RedirectResponse
    {
        Gate::authorize('update', $highlight);

        $note = DB::transaction(function () use ($request, $highlight): Note {
            $note = $request->user()->notes()->create([
                'type' => NoteType::Note,
                'body' => Note::Template,
                'item_id' => $highlight->item_id,
            ]);

            $note->references()->create([
                'highlight_id' => $highlight->id,
                'item_id' => $highlight->item_id,
                'quote' => $highlight->quote,
            ]);

            return $note;
        });

        return to_route('notes.show', $note);
    }
}
