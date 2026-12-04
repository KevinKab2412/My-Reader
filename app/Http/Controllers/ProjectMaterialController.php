<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectMaterial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class ProjectMaterialController extends Controller
{
    public function store(Request $request, Note $project): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($project->type === NoteType::Project, 404);

        $validated = $request->validate([
            'note_id' => ['required_without:item_id', 'prohibits:item_id', 'nullable', 'integer', Rule::notIn([$project->id]),
                Rule::exists('notes', 'id')->where('user_id', $project->user_id)->whereIn('type', [
                    NoteType::Atomic->value, NoteType::Literature->value, NoteType::Project->value,
                ]),
            ],
            'item_id' => ['required_without:note_id', 'nullable', 'integer', Rule::exists('items', 'id')->where('user_id', $project->user_id)->withoutTrashed()],
        ]);

        ProjectMaterial::query()->firstOrCreate([
            'project_id' => $project->id,
            'note_id' => $validated['note_id'] ?? null,
            'item_id' => $validated['item_id'] ?? null,
        ]);

        return back();
    }

    public function destroy(Note $project, ProjectMaterial $material): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($project->type === NoteType::Project && $material->project_id === $project->id, 404);

        $material->delete();

        return back();
    }
}
