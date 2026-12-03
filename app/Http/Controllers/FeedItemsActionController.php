<?php

namespace App\Http\Controllers;

use App\Enums\FeedItemAction;
use App\Http\Requests\FeedItemsActionRequest;
use App\Models\Feed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;

/**
 * Keeps, archives or deletes a feed's current (unprocessed) items: all of them, or a selection.
 */
class FeedItemsActionController extends Controller
{
    public function __invoke(FeedItemsActionRequest $request, Feed $feed): RedirectResponse
    {
        Gate::authorize('update', $feed);

        $action = $request->enum('action', FeedItemAction::class) ?? FeedItemAction::Archive;
        $destination = $action->destination();

        $items = $feed->unprocessedItems()
            ->when($request->validated('scope') === 'selected',
                fn ($query) => $query->whereKey($request->validated('ids')));

        $count = $destination === null
            ? $items->delete()
            : $items->update(['location' => $destination, 'location_changed_at' => now()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => $action->pastTense().' '.$count.' '.Str::plural('item', $count).'.']);

        return back();
    }
}
