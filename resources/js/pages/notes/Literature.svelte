<script module lang="ts">
    import { index } from '@/routes/notes/literature';

    export const layout = {
        breadcrumbs: [{ title: 'Literature notes', href: index() }],
    };
</script>

<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import LiteratureCard from '@/components/reader/LiteratureCard.svelte';
    import { show } from '@/routes/items';
    import type { LiteratureNote } from '@/types/literature';

    let { literatureNotes }: { literatureNotes: LiteratureNote[] } = $props();

    const groups = $derived.by(() => {
        const sources = new Map<number | null, { title: string; notes: LiteratureNote[] }>();
        for (const note of literatureNotes) {
            const key = note.item?.id ?? null;
            const group = sources.get(key) ?? { title: note.item?.title ?? 'Sources no longer in Library', notes: [] };
            group.notes.push(note);
            sources.set(key, group);
        }
        return Array.from(sources);
    });
</script>

<AppHead title="Literature notes" />

<main class="mx-auto flex w-full max-w-176 flex-col gap-6 px-4 py-12">
    <h1 class="text-3xl font-semibold tracking-tight">Literature notes</h1>
    {#each groups as [itemId, group] (itemId)}
        <section class="flex flex-col gap-2">
            <h2 class="text-sm font-semibold">{group.title}</h2>
            {#each group.notes as note (note.id)}
                {#if itemId !== null}
                    <Link
                        href={show(itemId, { query: { tab: 'literature', note: note.id } })}
                        class="flex items-center justify-between gap-4 rounded-md border p-3 text-sm hover:bg-muted/50"
                    >
                        <span class="font-medium">{note.title}</span>
                        <span class="shrink-0 text-xs text-muted-foreground">{note.references.length} {note.references.length === 1 ? 'highlight' : 'highlights'}</span>
                    </Link>
                {:else}
                    <LiteratureCard {note} />
                {/if}
            {/each}
        </section>
    {:else}
        <p class="text-sm text-muted-foreground">Create a Literature note from a highlight in an article or transcript.</p>
    {/each}
</main>
