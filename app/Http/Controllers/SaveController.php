<?php

namespace App\Http\Controllers;

use App\Http\Resources\ItemSummaryResource;
use App\Models\Item;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The small window the "Save to My Reader" bookmarklet opens.
 */
class SaveController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('Save', [
            'url' => $request->string('url')->limit(2048, '')->toString(),
            'title' => $request->string('title')->limit(1000, '')->toString(),
            'saved' => null,
            'autoSave' => $request->user()->hasBookmarkletToken($request->query('token')),
        ]);
    }

    public function show(Item $item): Response
    {
        Gate::authorize('view', $item);

        return Inertia::render('Save', [
            'url' => $item->url,
            'title' => $item->title,
            'saved' => ItemSummaryResource::make($item),
            'autoSave' => false,
        ]);
    }
}
