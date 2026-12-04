<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import { onMount, untrack } from 'svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { task } from '@/routes/notes/fleeting';
    import { index as projectsIndex } from '@/routes/projects';
    import type { Note } from '@/types';

    let { note, projects, onClose }: { note: Note; projects: { id: number; title: string }[]; onClose: () => void } = $props();

    let dialog: HTMLDialogElement;
    const form = useForm(untrack(() => ({ project_id: undefined as number | undefined, body: note.body ?? '' })));

    onMount(() => dialog.showModal());
</script>

<dialog
    bind:this={dialog}
    onclose={onClose}
    aria-labelledby="capture-task-title"
    class="fixed inset-0 m-auto w-[calc(100%-2rem)] max-w-md rounded-lg border bg-background p-5 text-foreground shadow-xl backdrop:bg-black/50"
>
    <h2 id="capture-task-title" class="text-base font-semibold">Turn into a task</h2>
    {#if projects.length}
        <form class="flex flex-col gap-3 pt-3" onsubmit={(event) => { event.preventDefault(); form.post(task.url(note.id), { preserveScroll: true, onSuccess: onClose }); }}>
            <label class="flex flex-col gap-1 text-sm">
                <span>Project</span>
                <select class="w-full rounded-md border bg-background px-2.5 py-2" bind:value={form.project_id} required>
                    <option value={undefined} disabled>Choose a project</option>
                    {#each projects as project (project.id)}
                        <option value={project.id}>{project.title}</option>
                    {/each}
                </select>
            </label>
            <InputError message={form.errors.project_id} />

            <label class="flex flex-col gap-1 text-sm">
                <span>Action</span>
                <textarea class="min-h-20 rounded-md border bg-background px-2.5 py-2" bind:value={form.body} maxlength={5000} required></textarea>
            </label>
            <InputError message={form.errors.body} />

            <div class="flex justify-end gap-2">
                <Button type="button" size="sm" variant="outline" onclick={() => dialog.close()}>Cancel</Button>
                <Button type="submit" size="sm" disabled={form.processing || !form.project_id || !form.body.trim()}>Add action</Button>
            </div>
        </form>
    {:else}
        <p class="py-3 text-sm text-muted-foreground">Create a project to turn this capture into an action.</p>
        <div class="flex justify-end gap-2">
            <Button type="button" size="sm" variant="outline" onclick={() => dialog.close()}>Close</Button>
            <Link href={projectsIndex.url()} class="rounded-md bg-primary px-3 py-2 text-sm text-primary-foreground">Go to Projects</Link>
        </div>
    {/if}
</dialog>
