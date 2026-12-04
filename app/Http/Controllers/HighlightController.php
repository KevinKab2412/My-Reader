<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreHighlightRequest;
use App\Http\Requests\UpdateHighlightRequest;
use App\Models\Highlight;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

class HighlightController extends Controller
{
    public function store(StoreHighlightRequest $request, Item $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $highlight = $item->highlights()->create([
            'quote' => $request->validated('quote'),
            'prefix' => $request->validated('prefix') ?? '',
            'suffix' => $request->validated('suffix') ?? '',
            'position' => $request->validated('position'),
            'note' => $request->validated('note'),
        ]);

        Inertia::flash('highlightId', $highlight->id);

        return back();
    }

    public function update(UpdateHighlightRequest $request, Highlight $highlight): RedirectResponse
    {
        Gate::authorize('update', $highlight);

        $highlight->update(['note' => $request->validated('note')]);

        return back();
    }

    public function destroy(Highlight $highlight): RedirectResponse
    {
        Gate::authorize('delete', $highlight);

        $highlight->delete();

        return back();
    }
}
