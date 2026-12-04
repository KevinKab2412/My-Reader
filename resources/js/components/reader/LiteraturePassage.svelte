<script lang="ts">
    import { Link, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import { Button } from '@/components/ui/button';
    import { show as sourceUrl } from '@/routes/items';
    import { update } from '@/routes/notes/literature';
    import type { LiteratureReference, PassageFields as Fields } from '@/types/literature';
    import PassageFields from './PassageFields.svelte';

    let {
        noteId,
        reference,
        itemId,
        onJump,
    }: { noteId: number; reference: LiteratureReference; itemId?: number; onJump?: (reference: LiteratureReference) => void } = $props();

    let fields = $state<Fields>(untrack(() => ({ point: reference.point, context: reference.context, response: reference.response })));
    const form = useForm(untrack(() => ({ reference: { id: reference.id, ...fields } })));

    function save(event: SubmitEvent) {
        event.preventDefault();
        form.reference = { id: reference.id, ...fields };
        form.patch(update.url(noteId), { only: ['literatureNotes'], preserveScroll: true });
    }
</script>

<div class="flex flex-col gap-2 rounded-md bg-muted/35 p-3">
    <blockquote class="border-l-2 border-yellow-400 pl-3 font-serif leading-relaxed">{reference.quote}</blockquote>
    <div class="flex flex-wrap gap-3 text-xs">
        {#if itemId && reference.highlight_id !== null}
            {#if onJump}
                <button type="button" onclick={() => onJump?.(reference)} class="font-medium underline underline-offset-2">Jump to passage</button>
            {:else}
                <Link href={sourceUrl(itemId, { query: { highlight: reference.highlight_id } })} class="font-medium underline underline-offset-2">Jump to passage</Link>
            {/if}
        {:else}
            <span class="text-muted-foreground">Saved quote</span>
        {/if}
        {#if itemId}
            <Link href={sourceUrl(itemId)} class="underline underline-offset-2">Open source</Link>
        {:else if reference.source_url}
            <a href={reference.source_url} target="_blank" rel="noopener noreferrer" class="underline underline-offset-2">Open source</a>
        {/if}
    </div>
    <details class="text-sm">
        <summary class="cursor-pointer text-muted-foreground">Passage notes</summary>
        <form onsubmit={save} class="mt-2 flex flex-col gap-2">
            <p class="text-xs text-muted-foreground">Add a precise location or link to the passage. Repeat this subsection for other passages as needed.</p>
            <PassageFields bind:fields />
            {#if form.hasErrors}<p role="alert" class="text-sm text-destructive">{Object.values(form.errors)[0]}</p>{/if}
            <Button type="submit" size="sm" variant="outline" class="self-start" disabled={form.processing}>Save passage notes</Button>
        </form>
    </details>
</div>
