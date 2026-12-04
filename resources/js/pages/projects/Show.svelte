<script lang="ts">
    import { untrack } from 'svelte';
    import { router, setLayoutProps, useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import ProjectActions from '@/components/projects/ProjectActions.svelte';
    import ProjectMaterials from '@/components/projects/ProjectMaterials.svelte';
    import ProjectSection from '@/components/projects/ProjectSection.svelte';
    import { Button } from '@/components/ui/button';
    import { destroy, index, show, update } from '@/routes/projects';
    import { projectStates, type Project, type ProjectAction, type ProjectMaterial } from '@/types/projects';

    let { project, actions, materials }: { project: Project; actions: ProjectAction[]; materials: ProjectMaterial[] } = $props();

    const outcome = useForm(untrack(() => ({ title: project.title, body: project.outcome ?? '' })));
    const dates = useForm(untrack(() => ({ start_date: project.start_date ?? '', due_date: project.due_date ?? '', project_state: project.state })));
    const remaining = $derived(actions.filter((action) => !action.done).length);
    const dateSummary = $derived([project.start_date, project.due_date].filter(Boolean).join(' · '));

    $effect(() => {
        setLayoutProps({
            breadcrumbs: [{ title: 'Projects', href: index() }, { title: project.title, href: show(project.id) }],
        });
    });
</script>

<AppHead title={project.title} />

<article class="mx-auto flex w-full max-w-176 flex-col gap-5 px-5 py-10 md:px-8">
    <header class="flex flex-wrap items-baseline justify-between gap-x-5 gap-y-2">
        <h1 class="text-3xl font-semibold tracking-tight">{project.title}</h1>
        <span class="text-sm text-muted-foreground">{projectStates[project.state]}</span>
    </header>

    <div class="border-t">
        <ProjectSection title="Outcome" preview={project.outcome ?? undefined}>
            <form class="flex flex-col gap-3" onsubmit={(event) => { event.preventDefault(); outcome.patch(update.url(project.id), { preserveScroll: true, onSuccess: () => outcome.defaults() }); }}>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Title</span>
                    <input class="rounded-md border bg-background px-3 py-2" bind:value={outcome.title} maxlength={200} required />
                </label>
                <InputError message={outcome.errors.title} />
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Outcome</span>
                    <span class="text-muted-foreground">What will be finished or different when this project is done?</span>
                    <textarea class="min-h-24 rounded-md border bg-background px-3 py-2" bind:value={outcome.body} maxlength={20000}></textarea>
                </label>
                <InputError message={outcome.errors.body} />
                <Button type="submit" size="sm" class="self-start" disabled={outcome.processing || !outcome.isDirty}>Save outcome</Button>
            </form>
        </ProjectSection>

        <ProjectSection title="Actions" preview={`${remaining} open`}>
            <ProjectActions projectId={project.id} {actions} />
        </ProjectSection>

        <ProjectSection title="Working material" preview={`${materials.length} linked`}>
            <ProjectMaterials projectId={project.id} {materials} />
        </ProjectSection>

        <ProjectSection title="Details" preview={dateSummary}>
            <form class="flex flex-col gap-3" onsubmit={(event) => { event.preventDefault(); dates.patch(update.url(project.id), { preserveScroll: true, onSuccess: () => dates.defaults() }); }}>
                <div class="grid gap-3 sm:grid-cols-3">
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Start date</span>
                        <input type="date" class="rounded-md border bg-background px-2.5 py-2" bind:value={dates.start_date} />
                        <InputError message={dates.errors.start_date} />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">Due date</span>
                        <input type="date" class="rounded-md border bg-background px-2.5 py-2" bind:value={dates.due_date} />
                        <InputError message={dates.errors.due_date} />
                    </label>
                    <label class="flex flex-col gap-1 text-sm">
                        <span class="font-medium">State</span>
                        <select class="rounded-md border bg-background px-2.5 py-2" bind:value={dates.project_state}>
                            {#each Object.entries(projectStates) as [value, label] (value)}
                                <option {value}>{label}</option>
                            {/each}
                        </select>
                        <InputError message={dates.errors.project_state} />
                    </label>
                </div>

                <div class="flex items-center justify-between gap-3">
                    <Button type="submit" size="sm" disabled={dates.processing || !dates.isDirty}>Save details</Button>
                    <button type="button" class="text-xs text-muted-foreground hover:text-destructive" onclick={() => { if (confirm('Delete this project?')) router.delete(destroy.url(project.id)); }}>
                        Delete project
                    </button>
                </div>
            </form>
        </ProjectSection>
    </div>
</article>
