<?php

namespace App\Http\Controllers;

use App\Enums\NoteType;
use App\Models\Note;
use App\Models\ProjectAction;
use App\Models\ProjectMaterial;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('projects/Index', [
            'projects' => $request->user()->notes()
                ->where('type', NoteType::Project)
                ->latest('updated_at')
                ->latest('id')
                ->get()
                ->map(self::details(...)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate(['title' => ['required', 'string', 'max:200']]);

        $project = DB::transaction(function () use ($request, $validated): Note {
            $project = $request->user()->notes()->create([
                'type' => NoteType::Project,
                'title' => $validated['title'],
                'project_state' => 'planning',
            ]);

            ProjectAction::addToChecklist($project, 'Define the next concrete action');

            return $project;
        });

        return to_route('projects.show', $project);
    }

    public function show(Note $project): Response
    {
        Gate::authorize('view', $project);
        abort_unless($project->type === NoteType::Project, 404);

        return Inertia::render('projects/Show', [
            'project' => self::details($project),
            'actions' => ProjectAction::forProject($project)
                ->with('capture.item')
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->map(self::action(...)),
            'materials' => ProjectMaterial::forProject($project)
                ->with(['note.item', 'item'])
                ->oldest('id')
                ->get()
                ->map(self::material(...)),
        ]);
    }

    public function update(Request $request, Note $project): RedirectResponse
    {
        Gate::authorize('update', $project);
        abort_unless($project->type === NoteType::Project, 404);

        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:200'],
            'body' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'due_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'project_state' => ['sometimes', 'required', Rule::in(['planning', 'active', 'done'])],
        ]);

        $project->update($validated);

        return back();
    }

    public function destroy(Note $project): RedirectResponse
    {
        Gate::authorize('delete', $project);
        abort_unless($project->type === NoteType::Project, 404);

        DB::transaction(function () use ($project): void {
            $lockedProject = Note::query()->lockForUpdate()->findOrFail($project->id);

            Note::query()->whereIn('id', ProjectAction::forProject($lockedProject)->select('capture_id'))
                ->where('type', NoteType::Fleeting)
                ->update(['reviewed_at' => null]);

            $lockedProject->delete();
        });

        return to_route('projects.index');
    }

    /** @return array<string, mixed> */
    private static function details(Note $project): array
    {
        return [
            'id' => $project->id,
            'title' => $project->title,
            'outcome' => $project->body,
            'start_date' => $project->start_date?->toDateString(),
            'due_date' => $project->due_date?->toDateString(),
            'state' => $project->project_state ?? 'planning',
        ];
    }

    /** @return array<string, mixed> */
    private static function action(ProjectAction $action): array
    {
        $capture = $action->capture;
        $source = $capture?->item;

        return [
            'id' => $action->id,
            'body' => $action->body,
            'done' => $action->completed_at !== null,
            'capture' => $capture ? [
                'body' => $capture->body,
                'source' => $source ? [
                    'title' => $source->title ?? $source->url,
                    'href' => route('items.show', $source),
                ] : null,
            ] : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function material(ProjectMaterial $material): array
    {
        $note = $material->note;
        $item = $material->item;
        $href = match ($note?->type) {
            NoteType::Atomic => route('notes.show', $note),
            NoteType::Literature => $note->item ? route('items.show', ['item' => $note->item, 'tab' => 'literature', 'note' => $note->id]) : null,
            NoteType::Project => route('projects.show', $note),
            default => $item ? route('items.show', $item) : null,
        };

        return [
            'id' => $material->id,
            'type' => $note?->type->value ?? 'source',
            'title' => $note->title ?? $item->title ?? $item->url ?? 'Untitled draft',
            'href' => $href,
        ];
    }
}
