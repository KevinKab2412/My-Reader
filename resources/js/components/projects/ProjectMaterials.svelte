<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import X from '@lucide/svelte/icons/x';
    import { tick } from 'svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { searchNotes } from '@/lib/notes-ui.svelte';
    import { destroy, store } from '@/routes/projects/materials';
    import type { NoteSearchResult } from '@/types';
    import type { ProjectMaterial } from '@/types/projects';

    let { projectId, materials }: { projectId: number; materials: ProjectMaterial[] } = $props();

    const labels = { atomic: 'Atomic', literature: 'Literature', project: 'Project', source: 'Source', note: 'Atomic', fleeting: 'Fleeting' };

    let adding = $state(false);
    let query = $state('');
    let results = $state<NoteSearchResult[]>([]);
    let field = $state<HTMLInputElement | null>(null);
    let processing = $state(false);
    let searching = $state(false);
    let error = $state<string | null>(null);
    let activeSearch = 0;

    async function search() {
        const current = ++activeSearch;
        searching = true;

        try {
            const found = await searchNotes({ q: query.trim(), only: 'material', except: String(projectId) });
            if (current === activeSearch) results = found;
        } catch {
            if (current === activeSearch) {
                results = [];
                error = 'Could not search your notes and sources.';
            }
        } finally {
            if (current === activeSearch) searching = false;
        }
    }

    async function open() {
        adding = true;
        query = '';
        results = [];
        error = null;
        await tick();
        field?.focus();
        void search();
    }

    function close() {
        activeSearch++;
        searching = false;
        adding = false;
    }

    function add(result: NoteSearchResult) {
        if (processing) return;

        processing = true;
        error = null;
        router.post(store.url(projectId), result.kind === 'source' ? { item_id: result.id } : { note_id: result.id }, {
            only: ['materials', 'errors'],
            preserveScroll: true,
            onSuccess: close,
            onError: (errors) => (error = Object.values(errors)[0] ?? 'Could not link the working material.'),
            onFinish: () => (processing = false),
        });
    }

    function remove(material: ProjectMaterial) {
        if (processing) return;

        processing = true;
        error = null;
        router.delete(destroy.url({ project: projectId, material: material.id }), {
            only: ['materials', 'errors'],
            preserveScroll: true,
            onError: (errors) => (error = Object.values(errors)[0] ?? 'Could not remove the link.'),
            onFinish: () => (processing = false),
        });
    }
</script>

<div class="flex flex-col gap-2">
    <p class="text-sm text-muted-foreground">Link to relevant atomic notes, source notes, drafts, or other project material.</p>

    {#if materials.length}
        <ul class="divide-y">
            {#each materials as material (material.id)}
                <li class="flex items-center justify-between gap-2 py-2">
                    <span class="min-w-0 text-sm">
                        {#if material.href}
                            <Link href={material.href} class="hover:underline">{material.title}</Link>
                        {:else}
                            <span class="text-muted-foreground">{material.title}</span>
                        {/if}
                        <span class="ml-1 text-xs text-muted-foreground">{labels[material.type]}</span>
                    </span>
                    <button type="button" class="rounded p-1 text-muted-foreground hover:text-destructive" aria-label={`Unlink ${material.title}`} disabled={processing} onclick={() => remove(material)}><X class="size-4" /></button>
                </li>
            {/each}
        </ul>
    {/if}

    {#if adding}
        <div class="flex flex-col gap-2 rounded-md border p-2.5">
            <div class="flex items-center gap-2">
                <input
                    bind:this={field}
                    bind:value={query}
                    oninput={() => { error = null; void search(); }}
                    onkeydown={(event) => { if (event.key === 'Escape') close(); }}
                    aria-label="Search working material"
                    placeholder="Find a source or note…"
                    class="min-w-0 flex-1 rounded-md border bg-background px-3 py-2 text-sm"
                />
                <button type="button" class="text-xs text-muted-foreground hover:text-foreground" onclick={close}>Cancel</button>
            </div>
            {#each results as result (`${result.kind}:${result.id}`)}
                <button class="flex items-center justify-between gap-2 rounded px-2 py-1.5 text-left text-sm hover:bg-muted" type="button" disabled={processing} onclick={() => add(result)}>
                    <span>{result.title}</span>
                    <span class="text-xs text-muted-foreground">{labels[result.kind]}</span>
                </button>
            {:else}
                <p class="px-2 py-1 text-sm text-muted-foreground">{searching ? 'Searching…' : 'No sources or notes found.'}</p>
            {/each}
        </div>
    {:else}
        <Button type="button" size="sm" variant="outline" class="self-start" onclick={open}>Add working material</Button>
    {/if}
    <InputError message={error ?? undefined} />
</div>
