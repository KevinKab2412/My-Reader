<?php

namespace App\Http\Controllers;

use App\Actions\ClipUrl;
use App\Actions\SubscribeToFeed;
use App\Enums\FetchStatus;
use App\Enums\ItemLocation;
use App\Http\Requests\ClipUrlRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Http\Resources\HighlightResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\LiteratureNoteResource;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Services\YouTube\YouTube;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ItemController extends Controller
{
    /**
     * Save a link to the library. A YouTube channel link subscribes to the channel's feed instead.
     */
    public function store(ClipUrlRequest $request, ClipUrl $clipUrl, SubscribeToFeed $subscribe): RedirectResponse
    {
        if (YouTube::isChannelUrl($request->validated('url'))) {
            return $subscribe->handle($request->user(), $request->validated('url'));
        }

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
            'highlights' => fn () => HighlightResource::collection($item->highlights()->with('developedInto')->get()),
            'literatureNotes' => fn () => LiteratureNoteResource::collection($item->literatureNotes()
                ->with(['references', 'developedNotes:id,origin_note_id,title'])
                ->latest('updated_at')
                ->latest('id')
                ->get()),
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

        if ($request->has('source_overview')) {
            DB::transaction(function () use ($item, $request): void {
                $locked = Item::query()->lockForUpdate()->findOrFail($item->id);
                $locked->update(['source_overview' => array_replace($locked->source_overview ?? [], $request->validated('source_overview'))]);
            });
        }

        return back();
    }

    /**
     * Delete an item. Deleting one that is already deleted (from a stale page or a repeated click) is harmless.
     */
    public function destroy(Request $request, Item $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        if (! $item->trashed()) {
            $item->delete();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deleted.']);

        return $request->boolean('leave') ? to_route('library') : back();
    }
}
