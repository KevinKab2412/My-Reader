<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProjectActionController extends Controller
{
    public function store(Request $request, Note $project): RedirectResponse
    {
        $this->authorizeProject($project);

        $validated = $request->validate(['body' => ['required', 'string', 'max:5000']]);

        DB::transaction(function () use ($project, $validated): void {
            $lockedProject = Note::query()->lockForUpdate()->findOrFail($project->id);

            ProjectAction::addToChecklist($lockedProject, $validated['body']);
        });

        return back();
    }

    public function update(Request $request, Note $project, ProjectAction $action): RedirectResponse
    {
        $this->authorizeProject($project);
        abort_unless($action->project_id === $project->id, 404);

        $validated = $request->validate([
            'body' => ['sometimes', 'required', 'string', 'max:5000'],
            'done' => ['sometimes', 'required', 'boolean'],
        ]);

        if (array_key_exists('body', $validated)) {
            $action->body = $validated['body'];
        }

        if (array_key_exists('done', $validated)) {
            $action->completed_at = $request->boolean('done') ? ($action->completed_at ?? Carbon::now()) : null;
        }

        $action->save();

        return back();
    }

    public function destroy(Note $project, ProjectAction $action): RedirectResponse
    {
        $this->authorizeProject($project);
        abort_unless($action->project_id === $project->id, 404);

        DB::transaction(function () use ($project, $action): void {
            $lockedProject = Note::query()->lockForUpdate()->findOrFail($project->id);
            $lockedAction = ProjectAction::forProject($lockedProject)->findOrFail($action->id);

            if ($lockedAction->capture_id !== null) {
                $lockedAction->capture()->where('type', NoteType::Fleeting)->update(['reviewed_at' => null]);
            }

            $lockedAction->delete();
        });

        return back();
    }

    public function reorder(Request $request, Note $project): RedirectResponse
    {
        $this->authorizeProject($project);

        $validated = $request->validate([
            'action_ids' => ['present', 'array', 'list'],
            'action_ids.*' => ['required', 'integer', 'distinct'],
        ]);
        $order = array_map(intval(...), $validated['action_ids']);

        DB::transaction(function () use ($project, $order): void {
            $lockedProject = Note::query()->lockForUpdate()->findOrFail($project->id);
            $actions = ProjectAction::forProject($lockedProject)->get()->keyBy('id');

            if (count($order) !== $actions->count() || array_diff($order, $actions->keys()->all()) !== []) {
                throw ValidationException::withMessages(['action_ids' => 'The checklist changed. Try reordering again.']);
            }

            foreach ($order as $position => $id) {
                $actions->get($id)->update(['position' => $position + 1]);
            }
        });

        return back();
    }

    private function authorizeProject(Note $project): void
    {
        Gate::authorize('update', $project);

        abort_unless($project->type === NoteType::Project, 404);
    }
}
