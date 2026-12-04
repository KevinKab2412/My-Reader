<script lang="ts">
    import { page, router } from '@inertiajs/svelte';
    import Search from '@lucide/svelte/icons/search';
    import { tick, untrack } from 'svelte';
    import { connect, searchNotes, switcher } from '@/lib/notes-ui.svelte';
    import { show as showItem } from '@/routes/items';
    import { inbox, show as showNote, store } from '@/routes/notes';
    import { show as showProject } from '@/routes/projects';
    import type { NoteSearchResult } from '@/types';

    type Row = NoteSearchResult | { kind: 'create'; title: string };

    let query = $state('');
    let results = $state<NoteSearchResult[]>([]);
    let active = $state(0);
    let field = $state<HTMLInputElement | null>(null);
    let timer: ReturnType<typeof setTimeout> | undefined;

    const onNotePage = $derived(page.component === 'notes/Show');
    const rows = $derived<Row[]>(query.trim() ? [...results, { kind: 'create', title: query.trim() }] : results);

    const labels: Record<Row['kind'], string> = { note: 'Atomic', source: 'Source', fleeting: 'Fleeting', literature: 'Literature', project: 'Project', create: '+' };

    $effect(() => {
        if (switcher.open) {
            untrack(() => {
                query = '';
                void search();
            });
            void tick().then(() => field?.focus());
        }
    });

    async function search() {
        results = await searchNotes({ q: query.trim() });
        active = 0;
    }

    function onInput() {
        clearTimeout(timer);
        timer = setTimeout(search, 150);
    }

    function open(row: Row) {
        switcher.open = false;

        if (row.kind === 'create') {
            router.post(store.url(), { title: row.title });
        } else if (row.kind === 'note') {
            router.visit(showNote.url(row.id));
        } else if (row.kind === 'source') {
            router.visit(showItem.url(row.id));
        } else if (row.kind === 'literature' && row.item_id !== undefined) {
            router.visit(showItem.url(row.item_id, { query: { tab: 'literature', note: row.id } }));
        } else if (row.kind === 'project') {
            router.visit(showProject.url(row.id));
        } else {
            router.visit(inbox.url());
        }
    }

    function linkFromCurrentNote(row: Row) {
        if (onNotePage && row.kind === 'note') {
            switcher.open = false;
            connect.target = row;
            connect.relation = null;
            connect.open = true;
        }
    }

    function onKeydown(event: KeyboardEvent) {
        const row = rows[active];

        if (event.key === 'ArrowDown') {
            event.preventDefault();
            active = Math.min(active + 1, rows.length - 1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            active = Math.max(active - 1, 0);
        } else if (event.key === 'Enter' && row) {
            event.preventDefault();

            if (event.metaKey || event.ctrlKey) {
                linkFromCurrentNote(row);
            } else {
                open(row);
            }
        }
    }
</script>

<svelte:window
    onkeydown={(event) => {
        if (event.key.toLowerCase() === 'k' && !event.shiftKey && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            switcher.open = !switcher.open;
        } else if (event.key === 'Escape' && switcher.open) {
            switcher.open = false;
        }
    }}
/>

{#if switcher.open}
    <div class="fixed inset-0 z-50 flex items-start justify-center px-4 pt-32.5">
        <button type="button" class="fixed inset-0 bg-neutral-950/30" aria-label="Close" onclick={() => (switcher.open = false)}></button>
        <div
            class="relative z-10 flex w-full max-w-150 flex-col rounded-xl border bg-background shadow-[0_24px_64px_rgba(0,0,0,0.18)]"
            role="dialog"
            aria-modal="true"
            aria-label="Find a note"
        >
            <div class="flex items-center gap-2.5 border-b px-4 py-3.5">
                <Search class="size-4 shrink-0 text-muted-foreground" />
                <input
                    bind:this={field}
                    bind:value={query}
                    oninput={onInput}
                    onkeydown={onKeydown}
                    aria-label="Search notes"
                    placeholder="Find a note, source or capture…"
                    class="min-w-0 flex-1 bg-transparent text-base leading-5 outline-none placeholder:text-muted-foreground"
                />
            </div>
            <div class="flex max-h-96 flex-col overflow-y-auto p-1.5">
                {#each rows as row, index (row.kind + ('id' in row ? row.id : 'create'))}
                    {#if row.kind === 'create' && index > 0}
                        <div class="my-0.5 h-px shrink-0 bg-border"></div>
                    {/if}
                    <button
                        type="button"
                        class="flex items-center gap-3 rounded-md p-2.5 text-left {index === active ? 'bg-muted' : ''}"
                        onmouseenter={() => (active = index)}
                        onclick={(event) => (event.metaKey || event.ctrlKey ? linkFromCurrentNote(row) : open(row))}
                    >
                        <span
                            class="w-16 shrink-0 {row.kind === 'create'
                                ? 'text-sm text-muted-foreground'
                                : 'text-[11px] leading-3.5 font-semibold tracking-[0.04em] uppercase'} {row.kind === 'source'
                                ? 'text-yellow-700 dark:text-yellow-500'
                                : row.kind === 'fleeting'
                                  ? 'text-muted-foreground'
                                  : ''}"
                        >
                            {labels[row.kind]}
                        </span>
                        <span
                            class="min-w-0 flex-1 truncate text-sm leading-4.5 {row.kind === 'fleeting' ? 'text-muted-foreground' : ''} {index === active
                                ? 'font-medium'
                                : ''}"
                        >
                            {row.kind === 'create' ? `New Atomic note titled “${row.title}”` : row.title}
                        </span>
                        {#if index === active}
                            <span class="text-xs text-muted-foreground">↵</span>
                        {/if}
                    </button>
                {:else}
                    <p class="px-2.5 py-3 text-sm text-muted-foreground">Type to find a note, or to start a new one.</p>
                {/each}
            </div>
            <div class="flex gap-4.5 border-t px-4 py-2.5 text-xs text-muted-foreground">
                <span>↵ open</span>
                {#if onNotePage}
                    <span>⌘↵ link from current note</span>
                {/if}
                <span>esc close</span>
            </div>
        </div>
    </div>
{/if}
