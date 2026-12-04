<?php

use App\Enums\NoteType;
use App\Models\Item;
use App\Models\Note;
use App\Models\ProjectAction;
use App\Models\ProjectMaterial;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('opens a new project with a planning state and the first checklist action', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('projects.store'), ['title' => 'Revise the onboarding lesson']);

    $project = $user->notes()->where('type', NoteType::Project)->sole();

    $this->patch(route('projects.update', $project), [
        'body' => 'Add a short recall question.',
        'start_date' => '2026-12-07',
        'due_date' => '2026-12-21',
    ])->assertRedirect();

    $this->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->component('projects/Show')
            ->where('project.title', 'Revise the onboarding lesson')
            ->where('project.outcome', 'Add a short recall question.')
            ->where('project.state', 'planning')
            ->where('project.start_date', '2026-12-07')
            ->where('project.due_date', '2026-12-21')
            ->has('actions', 1)
            ->where('actions.0.body', 'Define the next concrete action')
            ->where('actions.0.done', false));

    $this->actingAs(User::factory()->create())->get(route('projects.show', $project))->assertNotFound();
});

it('reorders checklist actions and keeps a completed action checked', function () {
    $project = Note::factory()->create(['type' => NoteType::Project]);

    $this->actingAs($project->user)
        ->post(route('projects.actions.store', $project), ['body' => 'Draft a recall question'])
        ->assertRedirect();
    $this->post(route('projects.actions.store', $project), ['body' => 'Try it with a new hire'])
        ->assertRedirect();

    [$draft, $test] = ProjectAction::forProject($project)->orderBy('position')->get()->all();

    $this->patch(route('projects.actions.update', [$project, $draft]), ['done' => true])->assertRedirect();
    $this->patch(route('projects.actions.reorder', $project), ['action_ids' => [$test->id, $draft->id]])->assertRedirect();

    $this->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->where('actions.0.id', $test->id)
            ->where('actions.1.id', $draft->id)
            ->where('actions.1.done', true));

    $anotherProject = Note::factory()->for($project->user)->create(['type' => NoteType::Project]);
    $this->patch(route('projects.actions.update', [$anotherProject, $draft]), ['done' => false])->assertNotFound();
    $this->patch(route('projects.actions.reorder', $project), ['action_ids' => [$test->id]])
        ->assertSessionHasErrors('action_ids');
});

it('links existing sources and drafts without duplicating or taking ownership of them', function () {
    $project = Note::factory()->create(['type' => NoteType::Project]);
    $draft = Note::factory()->for($project->user)->create(['title' => 'Retrieve before explaining']);
    $source = Item::factory()->for($project->user)->create(['title' => 'The recall lecture']);
    $otherDraft = Note::factory()->create();

    $this->actingAs($project->user)
        ->post(route('projects.materials.store', $project), ['note_id' => $draft->id])->assertRedirect();
    $this->post(route('projects.materials.store', $project), ['note_id' => $draft->id])->assertRedirect();
    $this->post(route('projects.materials.store', $project), ['item_id' => $source->id])->assertRedirect();
    $this->post(route('projects.materials.store', $project), ['note_id' => $otherDraft->id])->assertSessionHasErrors('note_id');

    $this->get(route('projects.show', $project))
        ->assertInertia(fn (Assert $page) => $page
            ->has('materials', 2)
            ->where('materials.0.title', 'Retrieve before explaining')
            ->where('materials.0.href', route('notes.show', $draft))
            ->where('materials.1.href', route('items.show', $source)));

    $link = ProjectMaterial::forProject($project)->where('note_id', $draft->id)->sole();
    $this->delete(route('projects.materials.destroy', [$project, $link]))->assertRedirect();

    $this->assertModelExists($draft);
    $this->assertModelMissing($link);
});
