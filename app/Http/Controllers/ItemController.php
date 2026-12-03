<?php

namespace App\Http\Controllers;

use App\Actions\ClipUrl;
use App\Enums\FetchStatus;
use App\Enums\ItemLocation;
use App\Http\Requests\ClipUrlRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Http\Resources\HighlightResource;
use App\Http\Resources\ItemResource;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    public function store(ClipUrlRequest $request, ClipUrl $clipUrl): RedirectResponse
    {
        $item = $clipUrl->handle($request->user(), $request->validated('url'), $request->validated('title'));

        if ($request->boolean('from_bookmarklet')) {
            return to_route('save.done', $item);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Saved to your library.']);

        return back();
    }

    public function show(Item $item): Response
    {
        Gate::authorize('view', $item);

        if ($item->needsFetch()) {
            $item->update(['fetch_status' => FetchStatus::Pending]);
            FetchItemContent::dispatch($item);
        }

        $item->load('feed');

        return Inertia::render('items/Show', [
            'item' => ItemResource::make($item),
            'highlights' => HighlightResource::collection($item->highlights),
        ]);
    }

    public function update(UpdateItemRequest $request, Item $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        if ($request->has('location')) {
            $item->moveTo($request->enum('location', ItemLocation::class));
        }

        if ($request->has('note')) {
            $item->update(['note' => $request->validated('note')]);
        }

        return back();
    }

    public function destroy(Request $request, Item $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        $item->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deleted.']);

        return $request->boolean('leave') ? to_route('library') : back();
    }
}
