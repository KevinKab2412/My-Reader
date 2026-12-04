<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import Search from '@lucide/svelte/icons/search';
    import { tick, untrack } from 'svelte';
    import { connect, searchNotes } from '@/lib/notes-ui.svelte';
    import { store } from '@/routes/notes/links';
    import type { Note, NoteNeighbourhood, NoteRelation, NoteSearchResult } from '@/types';

    let { note, neighbourhood }: { note: Note; neighbourhood: NoteNeighbourhood } = $props();

    const connections: NoteRelation[] = ['supports', 'challenges', 'qualifies', 'extends', 'parallels'];
    const places: { value: NoteRelation; label: string }[] = [
        { value: 'up', label: 'goes under (up)' },
        { value: 'next', label: 'comes after (next)' },
    ];

    let query = $state('');
    let results = $state<NoteSearchResult[]>([]);
    let active = $state(0);
    let target = $state<NoteSearchResult | null>(null);
    let relation = $state<NoteRelation | null>(null);
    let reason = $state('');
    let errors = $state<Record<string, string>>({});
    let processing = $state(false);
    let searchField = $state<HTMLInputElement | null>(null);
    let reasonField = $state<HTMLTextAreaElement | null>(null);
    let timer: ReturnType<typeof setTimeout> | undefined;

    const needsReason = $derived(relation !== null && connections.includes(relation));
    const canConnect = $derived(target !== null && relation !== null && (!needsReason || reason.trim() !== ''));

    /** What already joins this note to each other note, shown beside search results. */
    const existing = $derived.by(() => {
        const map = new Map<number, string>();
        const add = (id: number | undefined, label: string) => id && map.set(id, label);

        add(neighbourhood.up?.note.id, 'already above this note');
        add(neighbourhood.prev?.note.id, 'already prev in sequence');
        add(neighbourhood.next?.note.id, 'already next in sequence');
        neighbourhood.down.forEach((entry) => add(entry.note.id, 'already under this note'));
        neighbourhood.same.forEach((entry) => add(entry.note.id, 'already at the same level'));
        neighbourhood.connections.forEach((entry) => add(entry.note.id, `already ${entry.relation}`));

        return map;
    });

    $effect(() => {
        if (connect.open) {
            untrack(() => {
                query = '';
                reason = '';
                relation = connect.relation;
                errors = {};
                target = connect.target;
                void search();
            });
            void tick().then(() => (connect.target ? reasonField : searchField)?.focus());
        }
    });

    async function search() {
        results = await searchNotes({ q: query, only: 'notes', except: String(note.id) });
        active = 0;
    }

    function onQueryInput() {
        target = null;
        clearTimeout(timer);
        timer = setTimeout(search, 150);
    }

    function choose(result: NoteSearchResult) {
        target = result;
        void tick().then(() => reasonField?.focus());
    }

    function onSearchKeydown(event: KeyboardEvent) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            active = Math.min(active + 1, results.length - 1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            active = Math.max(active - 1, 0);
        } else if (event.key === 'Enter' && results[active]) {
            event.preventDefault();
            choose(results[active]);
        }
    }

    function close() {
        connect.open = false;
        connect.target = null;
        connect.relation = null;
    }

    function submit() {
        if (!canConnect || processing || !target) {
            return;
        }

        router.post(
            store.url(note.id),
            { to_note_id: target.id, relation, reason: needsReason ? reason : null },
            {
                preserveScroll: true,
                only: ['neighbourhood', 'missingForFiling', 'errors'],
                onStart: () => (processing = true),
                onFinish: () => (processing = false),
                onSuccess: close,
                onError: (failed) => (errors = failed),
            },
        );
    }

    function onReasonKeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            submit();
        }
    }
</script>

<svelte:window onkeydown={(event) => connect.open && event.key === 'Escape' && close()} />

{#if connect.open}
    <div class="fixed inset-0 z-50 flex items-start justify-center px-4 pt-[18vh]">
        <button type="button" class="fixed inset-0 bg-neutral-950/20" aria-label="Close" onclick={close}></button>
        <div
            class="relative z-10 flex w-full max-w-135 flex-col rounded-xl border bg-background shadow-[0_24px_64px_rgba(0,0,0,0.16)]"
            role="dialog"
            aria-modal="true"
            aria-label="Connect this note"
        >
            <div class="flex items-center gap-2.5 border-b px-3.5 py-3">
                <Search class="size-4 shrink-0 text-muted-foreground" />
                <input
                    bind:this={searchField}
                    bind:value={query}
                    oninput={onQueryInput}
                    onkeydown={onSearchKeydown}
                    aria-label="Find a note"
                    placeholder={target ? target.title : 'Find a note…'}
                    class="min-w-0 flex-1 bg-transparent text-[15px] leading-4.5 outline-none placeholder:text-muted-foreground"
                />
                <span class="text-xs text-muted-foreground">Connect to…</span>
            </div>

            {#if !target}
                <div class="flex max-h-72 flex-col overflow-y-auto p-1.5">
                    {#each results as result, index (result.id)}
                        <button
                            type="button"
                            class="flex flex-col gap-0.5 rounded-md px-2.5 py-2 text-left {index === active ? 'bg-muted' : ''}"
                            onmouseenter={() => (active = index)}
                            onclick={() => choose(result)}
                        >
                            <span class="text-sm leading-4.5 {index === active ? 'font-medium' : ''}">{result.title}</span>
                            {#if existing.has(result.id)}
                                <span class="text-xs text-muted-foreground">{existing.get(result.id)}</span>
                            {:else if result.snippet}
                                <span class="truncate font-serif text-[13px] leading-4.75 text-neutral-600 dark:text-neutral-400">{result.snippet}</span>
                            {/if}
                        </button>
                    {:else}
                        <p class="px-2.5 py-3 text-sm text-muted-foreground">{query ? 'No notes match.' : 'No other notes yet.'}</p>
                    {/each}
                </div>
            {:else}
                <div class="flex flex-col gap-2.5 border-t p-3.5">
                    <p class="text-xs leading-4 font-medium">This note ___ “{target.title}”</p>
                    <div class="flex flex-wrap items-center gap-1.5">
                        {#each connections as option (option)}
                            <button
                                type="button"
                                class="rounded-full border px-2.5 py-1 text-[13px] leading-4 {relation === option
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'hover:bg-muted'}"
                                onclick={() => {
                                    relation = option;
                                    void tick().then(() => reasonField?.focus());
                                }}
                            >
                                {option}
                            </button>
                        {/each}
                        <span class="h-7 w-px shrink-0 bg-border"></span>
                        {#each places as option (option.value)}
                            <button
                                type="button"
                                class="rounded-full border border-dashed px-2.5 py-1 text-[13px] leading-4 {relation === option.value
                                    ? 'border-primary bg-primary text-primary-foreground'
                                    : 'border-neutral-300 text-muted-foreground hover:bg-muted dark:border-neutral-700'}"
                                onclick={() => (relation = option.value)}
                            >
                                {option.label}
                            </button>
                        {/each}
                    </div>
                    {#if needsReason}
                        <label class="flex flex-col gap-1">
                            <span class="text-xs leading-4 font-medium">Why? <span class="font-normal text-muted-foreground">One sentence, in your words. Required.</span></span>
                            <textarea
                                bind:this={reasonField}
                                bind:value={reason}
                                onkeydown={onReasonKeydown}
                                rows="2"
                                maxlength="280"
                                class="resize-none rounded-sm border px-2.5 py-2 font-serif text-[15px] leading-5.75 outline-none focus:border-primary"
                            ></textarea>
                        </label>
                    {/if}
                    {#each Object.values(errors) as message (message)}
                        <p class="text-xs text-destructive">{message}</p>
                    {/each}
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-xs text-muted-foreground">
                            {needsReason ? 'Shows on both notes, with your reason.' : 'Places this note in a line of thought.'}
                        </span>
                        <button
                            type="button"
                            class="flex h-7.5 items-center rounded-sm bg-primary px-3 text-[13px] font-medium text-primary-foreground disabled:opacity-50"
                            disabled={!canConnect || processing}
                            onclick={submit}
                        >
                            Connect
                        </button>
                    </div>
                </div>
            {/if}
        </div>
    </div>
{/if}
