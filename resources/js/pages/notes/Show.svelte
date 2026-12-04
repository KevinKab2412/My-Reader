<script lang="ts">
    import { Link, router, setLayoutProps } from '@inertiajs/svelte';
    import X from '@lucide/svelte/icons/x';
    import AppHead from '@/components/AppHead.svelte';
    import AskBar from '@/components/notes/AskBar.svelte';
    import ConnectDialog from '@/components/notes/ConnectDialog.svelte';
    import NoteWriter from '@/components/notes/NoteWriter.svelte';
    import { formatDate } from '@/lib/format';
    import { connect } from '@/lib/notes-ui.svelte';
    import { destroy, file, index, nudges, show, store } from '@/routes/notes';
    import { show as showItem } from '@/routes/items';
    import { destroy as destroyLink, store as storeLink } from '@/routes/notes/links';
    import { destroy as destroyReference } from '@/routes/notes/references';
    import type { Note, NoteBrief, NoteLinkEntry, NoteNeighbourhood, NoteReference, NoteRelation, NoteThread } from '@/types';

    type Need = 'title' | 'idea' | 'place';

    let {
        note,
        missingForFiling,
        neighbourhood,
        references,
        origin = null,
        nearby,
        threads = [],
        marginReady = false,
        errors = {},
    }: {
        note: Note;
        missingForFiling: Need[];
        neighbourhood: NoteNeighbourhood;
        references: NoteReference[];
        origin?: { id: number; title: string | null; item_id: number | null } | null;
        nearby: NoteBrief[];
        threads?: NoteThread[];
        marginReady?: boolean;
        errors?: Record<string, string>;
    } = $props();

    // svelte-ignore state_referenced_locally
    let title = $state(note.title ?? '');
    // svelte-ignore state_referenced_locally
    let openNoteId = note.id;
    let saving = $state(false);
    let writer = $state<NoteWriter | null>(null);

    $effect.pre(() => {
        if (note.id !== openNoteId) {
            openNoteId = note.id;
            title = note.title ?? '';
        }
    });

    const filed = $derived(note.filed_at !== null);

    function toggleNudges() {
        router.patch(nudges.url(note.id), { enabled: !note.nudges_enabled }, { async: true, preserveScroll: true, preserveState: true, only: ['note'] });
    }
    const heading = $derived(title.trim() || 'New Atomic note');
    const isAlone = $derived(
        !neighbourhood.up &&
            !neighbourhood.prev &&
            !neighbourhood.next &&
            neighbourhood.down.length === 0 &&
            neighbourhood.same.length === 0 &&
            neighbourhood.connections.length === 0 &&
            neighbourhood.linkedFrom.length === 0,
    );

    $effect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Atomic', href: index() },
                { title: filed ? heading : `${heading} · draft`, href: '#' },
            ],
        });
    });

    const needsText = $derived.by(() => {
        const words: Record<Need, string> = { title: 'a title', idea: 'an idea', place: 'a place' };
        const parts = missingForFiling.map((need) => words[need]);
        const list = parts.length > 1 ? `${parts.slice(0, -1).join(', ')} and ${parts.at(-1)}` : parts[0];

        return `Needs ${list}. The draft is kept until then.`;
    });

    const relationColours: Partial<Record<NoteRelation, string>> = {
        supports: 'text-green-800 dark:text-green-400',
        challenges: 'text-orange-800 dark:text-orange-400',
        qualifies: 'text-yellow-800 dark:text-yellow-400',
        extends: 'text-blue-800 dark:text-blue-400',
        parallels: 'text-violet-800 dark:text-violet-400',
    };

    function openConnect(relation: NoteRelation | null = null, target: NoteBrief | null = null) {
        connect.target = target ? { kind: 'note', id: target.id, title: target.title, snippet: null } : null;
        connect.relation = relation;
        connect.open = true;
    }

    function place(target: NoteBrief, relation: 'up' | 'next') {
        router.post(
            storeLink.url(note.id),
            { to_note_id: target.id, relation },
            { preserveScroll: true, only: ['neighbourhood', 'missingForFiling', 'nearby', 'errors'] },
        );
    }

    function unlink(entry: NoteLinkEntry) {
        router.delete(destroyLink.url(entry.link_id), { preserveScroll: true, only: ['neighbourhood', 'missingForFiling'] });
    }

    function removeReference(reference: NoteReference) {
        router.delete(destroyReference.url({ note: note.id, reference: reference.id }), {
            preserveScroll: true,
            only: ['references', 'errors'],
        });
    }

    function continueLine() {
        writer?.save();
        router.post(store.url(), { after: note.id });
    }

    function fileNote() {
        writer?.save();
        router.post(file.url(note.id), {}, { preserveScroll: true, only: ['note', 'missingForFiling', 'errors'] });
    }

    function deleteNote() {
        if (confirm('Delete this note? This cannot be undone.')) {
            writer?.discard();
            router.delete(destroy.url(note.id));
        }
    }
</script>

<AppHead title={heading} />

{#snippet noteLink(entry: NoteLinkEntry, removable: boolean)}
    <span class="group flex items-start gap-1">
        <Link href={show.url(entry.note.id)} class="text-sm leading-4.5 hover:underline">{entry.note.title}</Link>
        {#if removable}
            <button
                type="button"
                class="mt-0.5 shrink-0 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-foreground focus:opacity-100"
                aria-label="Remove link to {entry.note.title}"
                onclick={() => unlink(entry)}
            >
                <X class="size-3.5" />
            </button>
        {/if}
    </span>
{/snippet}

{#snippet railLabel(text: string)}
    <h2 class="text-[11px] leading-3.5 font-semibold tracking-[0.06em] text-muted-foreground uppercase">{text}</h2>
{/snippet}

<div class="flex min-h-[calc(100svh-4rem)] w-full flex-col lg:flex-row">
    <div class="flex min-w-0 flex-1 justify-center px-6 pt-9 pb-24">
        <div class="flex w-full max-w-160 flex-col gap-5.5">
            {#if neighbourhood.trail.length > 0}
                <nav class="flex flex-wrap items-center gap-1.5 text-[13px] leading-4 text-muted-foreground" aria-label="Trail">
                    <span>↑</span>
                    {#each neighbourhood.trail as ancestor (ancestor.id)}
                        <Link href={show.url(ancestor.id)} class="hover:text-foreground">{ancestor.title}</Link>
                        <span>›</span>
                    {/each}
                    <span class="text-foreground">this note</span>
                </nav>
            {/if}

            {#key note.id}
                <NoteWriter bind:this={writer} {note} {threads} {marginReady} bind:title bind:saving onConnect={() => openConnect()} />
            {/key}

            <details class="rounded-lg border px-4 py-3">
                <summary class="cursor-pointer text-sm font-medium">Connections ({neighbourhood.connections.length})</summary>
                <div class="mt-3 flex flex-col gap-2.5">
                    <p class="text-xs text-muted-foreground">
                        Link to relevant notes and say HOW they relate: supports, challenges, qualifies, extends, or parallels. Optional compass:
                        foundations / consequences / parallels / contrasts.
                    </p>
                    <p class="text-xs text-muted-foreground">
                        In the up property, optionally add one closest related note as a list item: "[[Related note title]]". Other connections belong
                        here. No need to invent a parent for your first note.
                    </p>
                    <button type="button" class="self-start text-sm hover:underline" onclick={() => openConnect()}>+ Connect</button>
                {#each neighbourhood.connections as entry (entry.link_id)}
                    <div class="group flex items-start gap-3">
                        <span class="w-21 shrink-0 py-0.5 text-xs leading-4 font-medium {relationColours[entry.relation]}">{entry.relation}</span>
                        <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <Link
                                href={show.url(entry.note.id)}
                                class="text-[15px] leading-4.5 font-medium underline decoration-neutral-300 underline-offset-[3px] dark:decoration-neutral-600"
                            >
                                {entry.note.title}
                            </Link>
                            <p class="font-serif text-[15px] leading-5.75 text-neutral-600 dark:text-neutral-400">{entry.reason}</p>
                        </div>
                        <button
                            type="button"
                            class="mt-0.5 text-muted-foreground opacity-0 group-hover:opacity-100 hover:text-foreground focus:opacity-100"
                            aria-label="Remove connection to {entry.note.title}"
                            onclick={() => unlink(entry)}
                        >
                            <X class="size-3.5" />
                        </button>
                    </div>
                {:else}
                    <p class="text-[13px] text-muted-foreground">No connections yet. Say how this idea meets another, and why.</p>
                {/each}
                </div>
            </details>

            <details class="rounded-lg border px-4 py-3">
                <summary class="cursor-pointer text-sm font-medium">References ({references.length})</summary>
                <div class="mt-3 flex flex-col gap-3">
                    <p class="text-xs text-muted-foreground">
                        Link directly to the source passage: [[Source note title#Exact heading]] or a URL plus page/timestamp. For Readwise, use the
                        existing Location heading. Several sources are welcome but not required.
                    </p>
                    {#if origin}
                        <p class="text-sm">
                            Developed from
                            {#if origin.item_id}
                                <Link href={showItem.url(origin.item_id, { query: { tab: 'literature', note: origin.id } })} class="underline">
                                    {origin.title ?? 'Literature note'}
                                </Link>
                            {:else}
                                {origin.title ?? 'Literature note'}
                            {/if}
                        </p>
                    {/if}
                    {#each references as reference (reference.id)}
                        <div class="flex flex-col gap-1 border-l-2 border-yellow-400 pl-3">
                            <p class="font-serif text-[15px] leading-5.75 whitespace-pre-wrap">{reference.quote}</p>
                            <div class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-muted-foreground">
                                {#if reference.item}
                                    <span>{reference.item.title}</span>
                                    {#if reference.highlight_id !== null}
                                        <Link href={showItem.url(reference.item.id, { query: { highlight: reference.highlight_id } })} class="hover:underline">
                                            Jump to passage
                                        </Link>
                                    {/if}
                                    <Link href={showItem.url(reference.item.id)} class="hover:underline">Open source</Link>
                                {:else if reference.source_url}
                                    <span>{reference.source_title ?? 'Saved source'}</span>
                                    <a href={reference.source_url} target="_blank" rel="noopener noreferrer" class="hover:underline">Open source</a>
                                {/if}
                                {#if !filed}
                                    <button type="button" class="hover:text-destructive" onclick={() => removeReference(reference)}>Remove reference</button>
                                {/if}
                            </div>
                        </div>
                    {/each}
                </div>
            </details>

            <AskBar ready={marginReady} nudges={note.nudges_enabled ?? false} onAsk={(question) => writer?.ask(question)} onToggleNudges={toggleNudges} />
        </div>
    </div>

    <aside class="flex w-full shrink-0 flex-col gap-5.5 border-t px-4.5 py-5 lg:w-75 lg:border-t-0 lg:border-l">
        <details class="rounded-lg border px-3 py-2.5">
            <summary class="cursor-pointer text-sm font-medium">Placement</summary>
            <div class="mt-3 flex flex-col gap-5">
        {#if missingForFiling.includes('place') && !filed}
            <div class="flex flex-col gap-1">
                <h2 class="text-[15px] leading-4.5 font-semibold">Place this note</h2>
                <p class="text-[13px] leading-4.75 text-muted-foreground">
                    Where would you want to come across it again? A note joins your slip-box once it sits next to another note.
                </p>
            </div>
            <div class="flex flex-col gap-2">
                <button type="button" class="flex h-8.5 items-center rounded-sm border px-2.5 text-left text-[13px] text-muted-foreground hover:bg-muted" onclick={() => openConnect('next')}>
                    <span class="font-medium text-foreground">Comes after</span>&nbsp;a note it continues…
                </button>
                <button type="button" class="flex h-8.5 items-center rounded-sm border px-2.5 text-left text-[13px] text-muted-foreground hover:bg-muted" onclick={() => openConnect('up')}>
                    <span class="font-medium text-foreground">Goes under</span>&nbsp;a broader note…
                </button>
            </div>
            {#if nearby.length > 0}
                <div class="flex flex-col gap-2">
                    {@render railLabel('Notes that share words with this one')}
                    {#each nearby as candidate (candidate.id)}
                        <div class="flex flex-col gap-1.5 rounded-md border px-2.75 py-2.5">
                            <Link href={show.url(candidate.id)} class="text-sm leading-4.5 font-medium hover:underline">{candidate.title}</Link>
                            <div class="flex gap-3 text-xs text-muted-foreground">
                                <button type="button" class="hover:text-foreground" onclick={() => place(candidate, 'next')}>After</button>
                                <button type="button" class="hover:text-foreground" onclick={() => place(candidate, 'up')}>Under</button>
                                <button type="button" class="hover:text-foreground" onclick={() => openConnect(null, candidate)}>Connect…</button>
                            </div>
                        </div>
                    {/each}
                </div>
            {/if}
        {:else}
        <div class="flex flex-col gap-1.5">
                {@render railLabel('Up')}
                {#if neighbourhood.up}
                    {@render noteLink(neighbourhood.up, true)}
                {:else}
                    <button type="button" class="text-left text-sm leading-4.5 text-muted-foreground hover:text-foreground" onclick={() => openConnect('up')}>
                        Put it under a broader note…
                    </button>
                {/if}
            </div>

            <div class="flex flex-col gap-1.5">
                {@render railLabel('Sequence')}
                <div class="flex gap-2">
                    <span class="w-9 shrink-0 pt-px text-xs leading-4 text-muted-foreground">prev</span>
                    {#if neighbourhood.prev}
                        {@render noteLink(neighbourhood.prev, true)}
                    {:else}
                        <span class="text-sm leading-4.5 text-muted-foreground">—</span>
                    {/if}
                </div>
                <div class="flex gap-2">
                    <span class="w-9 shrink-0 pt-px text-xs leading-4 text-muted-foreground">next</span>
                    {#if neighbourhood.next}
                        {@render noteLink(neighbourhood.next, false)}
                    {:else}
                        <button type="button" class="text-left text-sm leading-4.5 text-muted-foreground hover:text-foreground" onclick={continueLine}>
                            Continue this line of thought…
                        </button>
                    {/if}
                </div>
            </div>

        {/if}

        {#if neighbourhood.down.length > 0}
            <div class="flex flex-col gap-1.5">
                {@render railLabel(`Down · ${neighbourhood.down.length}`)}
                {#each neighbourhood.down as entry (entry.link_id)}
                    {@render noteLink(entry, false)}
                {/each}
            </div>
        {/if}

        {#if neighbourhood.same.length > 0}
            <div class="flex flex-col gap-1.5">
                {@render railLabel(`Same level · ${neighbourhood.same.length}`)}
                {#each neighbourhood.same as entry (entry.link_id)}
                    {@render noteLink(entry, false)}
                {/each}
            </div>
        {/if}

        {#if neighbourhood.linkedFrom.length > 0}
            <div class="h-px shrink-0 bg-border"></div>
            <div class="flex flex-col gap-2.5">
                {@render railLabel(`Linked from · ${neighbourhood.linkedFrom.length}`)}
                {#each neighbourhood.linkedFrom as entry (entry.link_id)}
                    <div class="flex flex-col gap-0.5">
                        <Link href={show.url(entry.note.id)} class="text-sm leading-4.5 hover:underline">{entry.note.title}</Link>
                        <p class="text-xs leading-4.25 text-muted-foreground">
                            <span class={relationColours[entry.relation]}>{entry.relation}</span> · “{entry.reason}”
                        </p>
                    </div>
                {/each}
            </div>
        {/if}

            </div>
        </details>

        <div class="flex-1"></div>

        <div class="flex flex-col gap-2">
            {#if filed}
                <p class="text-[13px] leading-4.75 text-muted-foreground">In your slip-box since {formatDate(note.filed_at)}.</p>
            {:else}
                {#if isAlone && !missingForFiling.includes('place')}
                    <p class="text-[13px] leading-4.75 text-muted-foreground">This is your first note, so it doesn't need a place yet.</p>
                {/if}
                <button
                    type="button"
                    class="flex h-8.5 items-center justify-center rounded-sm bg-primary text-[13px] font-medium text-primary-foreground disabled:bg-neutral-300 disabled:text-background dark:disabled:bg-neutral-700"
                    disabled={missingForFiling.length > 0}
                    onclick={fileNote}
                >
                    File in slip-box
                </button>
                {#if missingForFiling.length > 0}
                    <p class="text-center text-xs leading-4.25 text-muted-foreground">{needsText}</p>
                {/if}
                {#if errors.note}
                    <p class="text-center text-xs text-destructive">{errors.note}</p>
                {/if}
            {/if}
            <div class="flex items-center justify-between pt-2 text-xs text-muted-foreground">
                <span>{saving ? 'Saving…' : 'Saved'}</span>
                <button type="button" class="hover:text-destructive" onclick={deleteNote}>Delete note</button>
            </div>
        </div>
    </aside>
</div>

<ConnectDialog {note} {neighbourhood} />
