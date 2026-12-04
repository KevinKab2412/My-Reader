<?php

namespace App\Http\Controllers;

use App\Enums\FetchStatus;
use App\Enums\ItemKind;
use App\Enums\TranscriptStatus;
use App\Http\Requests\UpdateTranscriptRequest;
use App\Jobs\FetchItemContent;
use App\Models\Item;
use App\Services\YouTube\YouTubeClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ItemTranscriptController extends Controller
{
    /**
     * Try fetching a video's transcript again, for videos saved while it could not be found.
     */
    public function fetch(Item $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        if ($item->kind !== ItemKind::Video) {
            throw ValidationException::withMessages(['transcript' => 'Only videos have transcripts.']);
        }

        if ($item->transcript_status === TranscriptStatus::Unavailable) {
            $item->update(['transcript_status' => null, 'fetch_status' => FetchStatus::Pending]);
            FetchItemContent::dispatch($item);
        }

        return back();
    }

    public function update(UpdateTranscriptRequest $request, Item $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        if ($item->kind !== ItemKind::Video) {
            throw ValidationException::withMessages(['transcript' => 'Only videos have transcripts.']);
        }

        $item->update([
            'transcript' => YouTubeClient::paragraphsFromText($request->validated('transcript')),
            'transcript_status' => TranscriptStatus::Pasted,
        ]);

        return back();
    }
}
