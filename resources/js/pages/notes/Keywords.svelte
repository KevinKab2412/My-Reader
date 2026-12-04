<script module lang="ts">
    import { index } from '@/routes/notes';
    import { index as keywordsIndex } from '@/routes/notes/keywords';

    export const layout = {
        breadcrumbs: [
            { title: 'Notes', href: index() },
            { title: 'Index', href: keywordsIndex() },
        ],
    };
</script>

<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import X from '@lucide/svelte/icons/x';
    import { tick } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { searchNotes } from '@/lib/notes-ui.svelte';
    import { show as showItem } from '@/routes/items';
    import { show } from '@/routes/notes';
    import { destroy, store } from '@/routes/notes/keywords';
    import type { NoteSearchResult } from '@/types';

    type Entry = { id: number; note: { id: number; title: string }; below: number };
    type Keyword = { keyword: string; entries: Entry[] };
    type LooseEnd = { count: number; items: { id: number; title: string }[] };

    let {
        keywords,
        looseEnds,
        errors = {},
    }: {
        keywords: Keyword[];
        looseEnds: { unplaced: LooseEnd; lonely: LooseEnd; sources: LooseEnd };
        errors?: Record<string, string>;
    } = $props();

    const maxPerKeyword = 3;

    const looseEndKinds = [
        { key: 'unplaced', label: 'Drafts not yet placed', empty: 'Every draft has a place.' },
        { key: 'lonely', label: 'Notes with only one neighbour', empty: 'Every filed note has at least two neighbours.' },
        { key: 'sources', label: 'Sources with undeveloped highlights', empty: 'Every highlight has been developed.' },
    ] as const;

    let adding = $state<string | null>(null);
    let keyword = $state('');
    let query = $state('');
    let results = $state<NoteSearchResult[]>([]);
    let active = $state(0);
    let openLooseEnd = $state<(typeof looseEndKinds)[number]['key'] | null>(null);
    let keywordField = $state<HTMLInputElement | null>(null);
    let noteField = $state<HTMLInputElement | null>(null);
    let timer: ReturnType<typeof setTimeout> | undefined;

    /** Opens the form to add a note, under a new keyword or an existing one. */
    async function startAdding(existing: string | null) {
        adding = existing ?? '';
        keyword = existing ?? '';
        query = '';
        results = [];
        await tick();
        (existing ? noteField : keywordField)?.focus();
        void search();
    }

    async function search() {
        results = await searchNotes({ q: query.trim(), only: 'notes' });
        active = 0;
    }

    function onQueryInput() {
        clearTimeout(timer);
        timer = setTimeout(search, 150);
    }

    function add(result: NoteSearchResult) {
        router.post(
            store.url(),
            { keyword, note_id: result.id },
            {
                preserveScroll: true,
                only: ['keywords', 'errors'],
                onSuccess: () => (adding = null),
            },
        );
    }

    function onNoteKeydown(event: KeyboardEvent) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            active = Math.min(active + 1, results.length - 1);
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            active = Math.max(active - 1, 0);
        } else if (event.key === 'Enter' && results[active]) {
            event.preventDefault();
            add(results[active]);
        } else if (event.key === 'Escape') {
            adding = null;
        }
    }

    function remove(entry: Entry) {
        router.delete(destroy.url(entry.id), { preserveScroll: true, only: ['keywords'] });
    }
</script>

<AppHead title="Index" />

{#snippet addForm(existing: string | null)}
    <div class="flex flex-col gap-2 py-3">
        <div class="flex gap-2">
            {#if existing === null}
                <input
                    bind:this={keywordField}
                    bind:value={keyword}
                    onkeydown={(event) => {
                        if (event.key === 'Enter') {
                            event.preventDefault();
                            noteField?.focus();
                        } else if (event.key === 'Escape') {
                            adding = null;
                        }
                    }}
                    maxlength="60"
                    aria-label="Keyword"
                    placeholder="Keyword"
                    class="w-44 shrink-0 rounded-sm border px-2.5 py-1.5 text-sm outline-none focus:border-foreground/40"
                />
            {/if}
            <input
                bind:this={noteField}
                bind:value={query}
                oninput={onQueryInput}
                onkeydown={onNoteKeydown}
                aria-label="Find the note it leads to"
                placeholder="Find the note where this line of thought begins…"
                class="min-w-0 flex-1 rounded-sm border px-2.5 py-1.5 text-sm outline-none focus:border-foreground/40"
            />
            <button type="button" class="px-2 text-xs text-muted-foreground hover:text-foreground" onclick={() => (adding = null)}>Cancel</button>
        </div>
        {#if results.length > 0}
            <div class="flex max-h-56 flex-col overflow-y-auto rounded-md border p-1">
                {#each results as result, index (result.id)}
                    <button
                        type="button"
                        class="rounded-sm px-2.5 py-1.5 text-left text-sm {index === active ? 'bg-muted font-medium' : ''}"
                        onmouseenter={() => (active = index)}
                        onclick={() => add(result)}
                    >
                        {result.title}
                    </button>
                {/each}
            </div>
        {/if}
        {#each Object.values(errors) as message (message)}
            <p class="text-xs text-destructive">{message}</p>
        {/each}
    </div>
{/snippet}

<div class="mx-auto flex w-full max-w-190 flex-col gap-10 px-4 py-12">
    <header class="flex flex-col gap-2.5">
        <h1 class="text-[30px] leading-9 font-semibold tracking-[-0.02em]">Index</h1>
        <p class="max-w-150 text-sm leading-5.5 text-muted-foreground">
            A few ways in, not a catalogue. Each keyword points to one to three notes where a line of thought begins. From there, follow the trail.
        </p>
    </header>

    <div class="flex flex-col border-t">
        {#each keywords as row (row.keyword)}
            <div class="group/row flex gap-6 border-b py-3">
                <span class="w-46 shrink-0 text-[15px] leading-6 font-semibold">{row.keyword}</span>
                <div class="flex min-w-0 flex-1 flex-col">
                    {#each row.entries as entry (entry.id)}
                        <div class="group/entry flex items-center gap-3">
                            <Link href={show.url(entry.note.id)} class="min-w-0 flex-1 truncate text-[15px] leading-6 hover:underline">{entry.note.title}</Link>
                            <span class="shrink-0 text-xs text-muted-foreground">{entry.below} below</span>
                            <button
                                type="button"
                                class="shrink-0 text-muted-foreground opacity-0 group-hover/entry:opacity-100 hover:text-foreground focus:opacity-100"
                                aria-label="Remove {entry.note.title} from {row.keyword}"
                                onclick={() => remove(entry)}
                            >
                                <X class="size-3.5" />
                            </button>
                        </div>
                    {/each}
                    {#if adding === row.keyword}
                        {@render addForm(row.keyword)}
                    {:else if row.entries.length < maxPerKeyword}
                        <button
                            type="button"
                            class="self-start text-xs leading-6 text-muted-foreground opacity-0 group-hover/row:opacity-100 hover:text-foreground focus:opacity-100"
                            onclick={() => startAdding(row.keyword)}
                        >
                            + Add a note
                        </button>
                    {/if}
                </div>
            </div>
        {/each}

        {#if adding === ''}
            {@render addForm(null)}
        {:else}
            <div class="flex items-baseline gap-6 py-3">
                <button type="button" class="w-46 shrink-0 text-left text-sm text-muted-foreground hover:text-foreground" onclick={() => startAdding(null)}>+ Keyword</button>
                <span class="text-[13px] text-muted-foreground">Add a keyword only when you'd search for it later. Three entries per keyword at most.</span>
            </div>
        {/if}
    </div>

    <section class="flex flex-col gap-3">
        <h2 class="text-xs leading-4 font-semibold tracking-[0.06em] text-muted-foreground uppercase">Loose ends</h2>
        <div class="grid grid-cols-3 gap-3">
            {#each looseEndKinds as kind (kind.key)}
                <button
                    type="button"
                    class="flex flex-col gap-1 rounded-lg border p-3.5 text-left hover:bg-muted/40 {openLooseEnd === kind.key ? 'border-foreground/30 bg-muted/40' : ''}"
                    aria-expanded={openLooseEnd === kind.key}
                    onclick={() => (openLooseEnd = openLooseEnd === kind.key ? null : kind.key)}
                >
                    <span class="text-2xl leading-8">{looseEnds[kind.key].count}</span>
                    <span class="text-[13px] leading-4 text-muted-foreground">{kind.label}</span>
                </button>
            {/each}
        </div>
        {#if openLooseEnd}
            {@const list = looseEnds[openLooseEnd]}
            <ul class="flex flex-col">
                {#each list.items as item (item.id)}
                    <li class="border-b">
                        <Link href={openLooseEnd === 'sources' ? showItem.url(item.id) : show.url(item.id)} class="block py-2.5 text-[15px] leading-5 hover:underline">
                            {item.title}
                        </Link>
                    </li>
                {:else}
                    <li class="py-2.5 text-sm text-muted-foreground">{looseEndKinds.find((kind) => kind.key === openLooseEnd)?.empty}</li>
                {/each}
                {#if list.count > list.items.length}
                    <li class="py-2.5 text-xs text-muted-foreground">And {list.count - list.items.length} more.</li>
                {/if}
            </ul>
        {/if}
    </section>
</div>
