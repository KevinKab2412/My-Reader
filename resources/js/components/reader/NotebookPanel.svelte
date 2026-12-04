<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import { untrack } from 'svelte';
    import { Button } from '@/components/ui/button';
    import { isMostlyQuoted } from '@/lib/overlap';
    import { destroy as destroyHighlight, update as updateHighlight } from '@/routes/highlights';
    import { update as updateItem } from '@/routes/items';
    import { show as showNote } from '@/routes/notes';
    import type { Highlight } from '@/types';
    import type { LiteratureItem, LiteratureNote, SourceOverview } from '@/types/literature';

    let {
        item,
        highlights,
        notes: literatureNotes,
        located,
        activeId = $bindable<number | null>(null),
        onReveal,
        onNote,
        onOpenLiterature,
    }: {
        item: LiteratureItem;
        highlights: Highlight[];
        notes: LiteratureNote[];
        located: Set<number> | null;
        activeId?: number | null;
        onReveal: (highlight: Highlight) => void;
        onNote: (highlight: Highlight) => void;
        onOpenLiterature: (noteId: number) => void;
    } = $props();

    const sections: { key: keyof SourceOverview; title: string; help: string }[] = [
        {
            key: 'capture',
            title: 'Capture',
            help: 'While reading, listening, or attending a lecture: record useful ideas, examples, and page locations or timestamps. Rough notes are enough.',
        },
        {
            key: 'questions',
            title: 'Questions',
            help: 'What is unclear, assumed, missing, or worth checking?',
        },
        {
            key: 'follow_up',
            title: 'Follow-up',
            help: 'Optional: record practical next actions.',
        },
    ];

    let documentNote = $state(untrack(() => item.note ?? ''));
    let overview = $state<SourceOverview>(untrack(() => ({ ...item.source_overview })));
    let notes = $state<Record<number, string>>({});

    const attachedNotes = $derived.by(() => {
        const attached = new Map<number, LiteratureNote[]>();
        for (const note of literatureNotes) {
            for (const { highlight_id } of note.references) {
                if (highlight_id === null) continue;
                const existing = attached.get(highlight_id) ?? [];
                existing.push(note);
                attached.set(highlight_id, existing);
            }
        }
        return attached;
    });

    $effect(() => {
        const current = untrack(() => notes);
        notes = Object.fromEntries(
            highlights.map((highlight) => [highlight.id, current[highlight.id] ?? highlight.note ?? '']),
        );
    });

    const preserve = { preserveScroll: true, preserveState: true } as const;

    function saveDocumentNote() {
        if (documentNote === (item.note ?? '')) return;
        router.patch(updateItem.url(item.id), { note: documentNote || null }, { ...preserve, only: ['item'], async: true });
    }

    function saveOverview(key: keyof SourceOverview) {
        const value = overview[key] || null;
        if (value === (item.source_overview?.[key] ?? null)) return;
        router.patch(updateItem.url(item.id), { source_overview: { [key]: value } }, { ...preserve, only: ['item'], async: true });
    }

    function saveNote(highlight: Highlight) {
        const note = notes[highlight.id] ?? '';
        if (note === (highlight.note ?? '')) return;
        router.patch(updateHighlight.url(highlight.id), { note: note || null }, { ...preserve, only: ['highlights'], async: true });
    }

    function remove(highlight: Highlight) {
        router.delete(destroyHighlight.url(highlight.id), { ...preserve, only: ['highlights', 'literatureNotes'] });
    }
</script>

<div class="flex flex-col gap-4 text-sm">
    <details class="rounded-md border p-3">
        <summary class="cursor-pointer font-medium">Source overview</summary>
        <div class="mt-3 flex flex-col gap-3">
            <label class="flex flex-col gap-1.5">
                <span class="font-medium">The main claim, in my words</span>
                <span class="text-xs text-muted-foreground">Afterwards: What was the main claim? What reasons or evidence supported it? Use your own words and keep the author's or speaker's claims separate from your reactions.</span>
                <textarea
                    class="min-h-20 rounded-md border bg-background p-2 font-serif text-[15px] leading-5.75"
                    bind:value={documentNote}
                    onblur={saveDocumentNote}
                    maxlength="20000"
                ></textarea>
            </label>

            {#each sections as { key, title, help } (key)}
                <details class="rounded-md border p-2">
                    <summary class="cursor-pointer font-medium">{title}</summary>
                    <label class="mt-2 flex flex-col gap-1">
                        <span class="text-xs text-muted-foreground">{help}</span>
                        <textarea
                            aria-label={title}
                            value={overview[key] ?? ''}
                            oninput={(event) => (overview[key] = event.currentTarget.value)}
                            onblur={() => saveOverview(key)}
                            maxlength="20000"
                            rows="2"
                            class="rounded-md border bg-background p-2 font-serif"
                        ></textarea>
                    </label>
                </details>
            {/each}
        </div>
    </details>

    <div class="flex flex-col gap-2">
        <p class="text-xs font-medium tracking-wide text-muted-foreground uppercase">Highlights ({highlights.length})</p>

        {#each highlights as highlight (highlight.id)}
            <article
                id={'reader-passage-card-' + highlight.id}
                class="group rounded-md border p-3 transition-colors {activeId === highlight.id ? 'border-yellow-400 bg-yellow-50 dark:bg-yellow-950/30' : ''}"
                data-testid="notebook-highlight"
            >
                <button
                    type="button"
                    class="w-full border-l-2 border-yellow-400 pl-2 text-left font-serif leading-relaxed"
                    onclick={() => {
                        activeId = highlight.id;
                        onReveal(highlight);
                    }}
                >
                    {highlight.quote}
                </button>

                {#if located && !located.has(highlight.id)}
                    <p class="mt-1 text-xs text-muted-foreground">This passage is no longer in the text.</p>
                {/if}

                <details class="mt-2">
                    <summary class="cursor-pointer text-xs font-medium">In my words</summary>
                    <textarea
                        aria-label="In my words"
                        class="mt-1 w-full rounded-md border bg-background p-2 font-serif text-[15px] leading-5.75"
                        rows="2"
                        maxlength="20000"
                        placeholder="Say it the way you'd explain it to a friend…"
                        bind:value={notes[highlight.id]}
                        onfocus={() => (activeId = highlight.id)}
                        onblur={() => saveNote(highlight)}
                    ></textarea>
                    {#if isMostlyQuoted(notes[highlight.id] ?? '', highlight.quote)}
                        <p class="mt-1 text-xs text-amber-700 dark:text-amber-500">Mostly the author's wording. Try saying it the way you'd explain it.</p>
                    {/if}
                </details>

                {#if highlight.developed_into || attachedNotes.has(highlight.id)}
                    <details class="mt-2">
                        <summary class="cursor-pointer text-xs font-medium">Linked notes</summary>
                        <div class="mt-1 flex flex-col items-start gap-1 text-xs">
                            {#each attachedNotes.get(highlight.id) ?? [] as note (note.id)}
                                <button type="button" class="text-left underline underline-offset-2" onclick={() => onOpenLiterature(note.id)}>{note.title}</button>
                            {/each}
                            {#if highlight.developed_into}
                                <Link href={showNote(highlight.developed_into.id)} class="underline underline-offset-2">{highlight.developed_into.title} · Atomic</Link>
                            {/if}
                        </div>
                    </details>
                {/if}

                <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded p-1 text-xs text-muted-foreground hover:text-destructive"
                        onclick={() => remove(highlight)}
                    >
                        <Trash2 class="size-3.5" /> Remove
                    </button>
                    <Button size="sm" variant="outline" onclick={() => onNote(highlight)}>Add Literature note</Button>
                </div>
            </article>
        {:else}
            <p class="text-muted-foreground">Select text in the {item.kind === 'video' ? 'transcript' : 'article'} and choose Highlight.</p>
        {/each}
    </div>
</div>
