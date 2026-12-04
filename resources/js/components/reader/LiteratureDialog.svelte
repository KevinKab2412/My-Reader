<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import { onMount } from 'svelte';
    import { Button } from '@/components/ui/button';
    import { formatTimestamp } from '@/lib/format';
    import { store } from '@/routes/highlights/literature';
    import type { Highlight } from '@/types';
    import type { LiteratureNote, PassageFields as Fields } from '@/types/literature';
    import PassageFields from './PassageFields.svelte';
    import PassagePrompts from './PassagePrompts.svelte';

    let {
        highlight,
        notes,
        timestamp,
        onClose,
    }: { highlight: Highlight; notes: LiteratureNote[]; timestamp: number | null; onClose: () => void } = $props();

    let dialog: HTMLDialogElement;
    let mode = $state<'new' | 'existing'>('new');
    let selected = $state('');
    let title = $state('');
    let body = $state('');
    let fields = $state<Fields>({ point: null, context: null, response: null });
    let saving = $state(false);
    let error = $state('');

    const available = $derived(notes.filter((note) => !note.references.some((reference) => reference.highlight_id === highlight.id)));

    onMount(() => {
        dialog.showModal();
        return () => dialog.close();
    });

    function save(event: SubmitEvent) {
        event.preventDefault();
        if (saving) return;

        const note = mode === 'new' ? { title: title.trim(), body } : { note_id: Number(selected) };
        router.post(store.url(highlight.id), {
            ...note,
            ...fields,
        }, {
            preserveScroll: true,
            only: ['literatureNotes'],
            onStart: () => { saving = true; error = ''; },
            onFinish: () => (saving = false),
            onSuccess: onClose,
            onError: (errors) => (error = Object.values(errors)[0] ?? 'Could not save this Literature note.'),
        });
    }
</script>

<dialog
    bind:this={dialog}
    aria-labelledby="literature-dialog-title"
    onclose={onClose}
    class="m-auto w-[min(36rem,calc(100%-2rem))] overflow-hidden rounded-lg border bg-popover p-0 text-popover-foreground shadow-xl backdrop:bg-black/45"
>
    <form onsubmit={save} class="flex max-h-[85dvh] flex-col">
        <div class="flex shrink-0 items-start justify-between gap-3 px-5 pt-5 pb-3 sm:px-6">
            <h2 id="literature-dialog-title" class="text-lg font-semibold">Highlight + note</h2>
            <Button variant="ghost" size="sm" onclick={onClose}>Close</Button>
        </div>

        <div class="flex min-h-0 flex-col gap-4 overflow-y-auto px-5 pb-4 sm:px-6">
            <div class="flex flex-col gap-1 rounded-md bg-muted/50 p-3">
                <p class="text-xs font-medium text-muted-foreground">Page / location / timestamp{timestamp === null ? '' : ' · ' + formatTimestamp(timestamp)}</p>
                <blockquote class="max-h-28 overflow-y-auto border-l-2 border-yellow-400 pl-3 font-serif leading-relaxed">{highlight.quote}</blockquote>
            </div>

            <div class="flex flex-wrap gap-2" aria-label="Literature note action">
                <Button variant={mode === 'new' ? 'default' : 'outline'} size="sm" aria-pressed={mode === 'new'} onclick={() => { mode = 'new'; error = ''; }}>New Literature note</Button>
                <Button variant={mode === 'existing' ? 'default' : 'outline'} size="sm" aria-pressed={mode === 'existing'} disabled={!available.length} onclick={() => { mode = 'existing'; error = ''; }}>Add to Literature note</Button>
            </div>

            {#if mode === 'new'}
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Title</span>
                    <input bind:value={title} maxlength="200" required class="rounded-md border bg-background p-2" />
                </label>
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Understanding</span>
                    <textarea bind:value={body} maxlength="20000" rows="3" class="rounded-md border bg-background p-2 font-serif"></textarea>
                </label>
            {:else}
                <label class="flex flex-col gap-1 text-sm">
                    <span class="font-medium">Literature note</span>
                    <select bind:value={selected} required class="rounded-md border bg-background p-2">
                        <option value="" disabled>Choose a note from this source</option>
                        {#each available as note (note.id)}<option value={String(note.id)}>{note.title}</option>{/each}
                    </select>
                </label>
            {/if}

            <details class="rounded-md border p-3 text-sm">
                <summary class="cursor-pointer font-medium">Passage notes</summary>
                <div class="mt-3"><PassageFields bind:fields /></div>
            </details>
            <PassagePrompts />
        </div>

        <div class="flex shrink-0 flex-col gap-2 border-t px-5 py-3 sm:px-6">
            {#if error}<p role="alert" class="text-sm text-destructive">{error}</p>{/if}
            <div class="flex justify-end gap-2">
                <Button variant="outline" onclick={onClose}>Cancel</Button>
                <Button type="submit" disabled={saving}>{mode === 'new' ? 'Create note' : 'Attach highlight'}</Button>
            </div>
        </div>
    </form>
</dialog>
