<script module lang="ts">
    import { index } from '@/routes/projects';

    export const layout = { breadcrumbs: [{ title: 'Projects', href: index() }] };
</script>

<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { show, store } from '@/routes/projects';
    import { projectStates, type Project } from '@/types/projects';

    let { projects }: { projects: Project[] } = $props();

    const form = useForm({ title: '' });
</script>

<AppHead title="Projects" />

<div class="mx-auto flex w-full max-w-176 flex-col gap-6 px-5 py-10 md:px-8">
    <h1 class="text-3xl font-semibold tracking-tight">Projects</h1>

    <form class="flex flex-wrap items-start gap-2" onsubmit={(event) => { event.preventDefault(); form.post(store.url()); }}>
        <div class="min-w-0 flex-1">
            <input
                type="text"
                aria-label="Project title"
                placeholder="Project title"
                class="w-full rounded-md border bg-background px-3 py-2 text-sm"
                bind:value={form.title}
                maxlength={200}
                required
            />
            <InputError message={form.errors.title} />
        </div>
        <Button type="submit" size="sm" disabled={form.processing}>New project</Button>
    </form>

    {#if projects.length}
        <ul class="divide-y border-y">
            {#each projects as project (project.id)}
                <li>
                    <Link href={show.url(project.id)} class="flex items-start justify-between gap-4 py-3.5 hover:text-primary">
                        <span class="min-w-0">
                            <span class="block text-sm font-medium">{project.title}</span>
                            {#if project.outcome}
                                <span class="block truncate text-sm text-muted-foreground">{project.outcome}</span>
                            {/if}
                        </span>
                        <span class="shrink-0 text-xs text-muted-foreground">{projectStates[project.state]}</span>
                    </Link>
                </li>
            {/each}
        </ul>
    {:else}
        <p class="text-sm text-muted-foreground">No projects yet.</p>
    {/if}
</div>
