<script lang="ts">
    import { Link, router, useForm } from '@inertiajs/svelte';
    import { untrack } from 'svelte';
    import { Button } from '@/components/ui/button';
    import { formatDate } from '@/lib/format';
    import { show as atomicUrl } from '@/routes/notes';
    import { destroy, develop, update } from '@/routes/notes/literature';
    import { destroy as destroyReference } from '@/routes/notes/literature/references';
    import type { LiteratureNote, LiteratureReference } from '@/types/literature';
    import PassagePrompts from './PassagePrompts.svelte';
    import LiteraturePassage from './LiteraturePassage.svelte';

    let {
        note,
        itemId,
        selected = false,
        onJump,
    }: { note: LiteratureNote; itemId?: number; selected?: boolean; onJump?: (reference: LiteratureReference) => void } = $props();

    const form = useForm(untrack(() => ({ title: note.title, body: note.body ?? '' })));
    let error = $state('');
    let removing = $state(false);

    function save(event: SubmitEvent) {
        event.preventDefault();
        form.patch(update.url(note.id), {
            only: ['literatureNotes'],
            preserveScroll: true,
            onSuccess: () => form.defaults(),
        });
    }

    function deleteNote() {
        if (window.confirm('Delete this Literature note? Its highlights stay with the source.')) {
            router.delete(destroy.url(note.id), { preserveScroll: true });
        }
    }

    function detach(reference: LiteratureReference) {
        router.delete(destroyReference.url({ note: note.id, reference: reference.id }), {
            only: ['literatureNotes'],
            preserveScroll: true,
            onStart: () => { removing = true; error = ''; },
            onFinish: () => (removing = false),
            onError: (errors) => (error = Object.values(errors)[0] ?? 'Could not detach this highlight.'),
        });
    }
</script>

<article id={'literature-' + note.id} class="flex scroll-mt-6 flex-col gap-3 rounded-lg border bg-background p-4 shadow-xs">
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="flex flex-col gap-1">
            <h2 class="text-lg font-semibold">{note.title}</h2>
            {#if note.created_at}<time datetime={note.created_at} class="text-xs text-muted-foreground">{formatDate(note.created_at)}</time>{/if}
        </div>
        <Button size="sm" variant="outline" onclick={() => router.post(develop.url(note.id))}>Develop Atomic note</Button>
    </div>

    {#if note.body}<p class="line-clamp-2 font-serif leading-relaxed whitespace-pre-wrap">{note.body}</p>{/if}

    <details class="group rounded-md border p-3" open={selected}>
        <summary class="cursor-pointer text-sm font-medium">{note.references.length} {note.references.length === 1 ? 'highlight' : 'highlights'}</summary>
        <div class="mt-3 flex flex-col gap-3">
            {#each note.references as reference (reference.id)}
                <LiteraturePassage noteId={note.id} {reference} {itemId} {onJump} />
                {#if note.references.length > 1}
                    <button type="button" disabled={removing} class="self-start text-xs text-muted-foreground hover:text-destructive" onclick={() => detach(reference)}>Detach highlight</button>
                {/if}
            {/each}
            {#if error}<p role="alert" class="text-sm text-destructive">{error}</p>{/if}
        </div>
    </details>

    <details class="rounded-md border p-3 text-sm">
        <summary class="cursor-pointer font-medium">Understanding</summary>
        <form onsubmit={save} class="mt-3 flex flex-col gap-3">
            <label class="flex flex-col gap-1">
                <span class="font-medium">Title</span>
                <input bind:value={form.title} maxlength="200" required class="rounded-md border bg-background p-2" />
            </label>
            <label class="flex flex-col gap-1">
                <span class="font-medium">Understanding</span>
                <textarea bind:value={form.body} maxlength="20000" rows="3" class="rounded-md border bg-background p-2 font-serif"></textarea>
            </label>
            <PassagePrompts teacher />
            {#if form.hasErrors}<p role="alert" class="text-sm text-destructive">{Object.values(form.errors)[0]}</p>{/if}
            <div class="flex items-center justify-between gap-2">
                <Button type="submit" size="sm" disabled={form.processing || !form.isDirty}>Save Literature note</Button>
                <Button variant="ghost" size="sm" onclick={deleteNote}>Delete note</Button>
            </div>
        </form>
    </details>

    <details class="rounded-md border p-3 text-sm">
        <summary class="cursor-pointer font-medium">Developed ideas{note.developed_notes?.length ? ' · ' + note.developed_notes.length : ''}</summary>
        <div class="mt-2 flex flex-col gap-2">
            <p class="text-xs text-muted-foreground">Optional: link to atomic notes that use this source. Keeping a source note does not oblige you to create an atomic note.</p>
            {#each note.developed_notes ?? [] as developed (developed.id)}
                <Link href={atomicUrl(developed.id)} class="self-start underline underline-offset-2">{developed.title}</Link>
            {/each}
        </div>
    </details>

</article>
