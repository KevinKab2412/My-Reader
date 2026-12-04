<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import { tick, untrack } from 'svelte';
    import { isMostlyQuoted } from '@/lib/overlap';
    import { destroy as destroyHighlight, develop as developHighlight, update as updateHighlight } from '@/routes/highlights';
    import { show as showNote } from '@/routes/notes';
    import { update as updateItem } from '@/routes/items';
    import type { Highlight, Item } from '@/types';

    let {
        item,
        highlights,
        located,
        activeId = $bindable<number | null>(null),
        onReveal,
    }: {
        item: Item;
        highlights: Highlight[];
        located: Set<number>;
        activeId?: number | null;
        onReveal: (highlight: Highlight) => void;
    } = $props();

    let documentNote = $state(untrack(() => item.note ?? ''));
    let notes = $state<Record<number, string>>({});
    let cards = $state<Record<number, HTMLElement>>({});

    $effect(() => {
        const current = untrack(() => notes);

        notes = Object.fromEntries(
            highlights.map((highlight) => [highlight.id, current[highlight.id] ?? highlight.note ?? '']),
        );
    });

    $effect(() => {
        const id = activeId;

        if (id !== null) {
            void tick().then(() => {
                cards[id]?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
                cards[id]?.querySelector('textarea')?.focus({ preventScroll: true });
            });
        }
    });

    function saveDocumentNote() {
        if (documentNote === (item.note ?? '')) {
            return;
        }

        router.patch(updateItem.url(item.id), { note: documentNote || null }, { preserveScroll: true, preserveState: true, only: ['item'] });
    }

    function saveNote(highlight: Highlight) {
        const note = notes[highlight.id] ?? '';

        if (note === (highlight.note ?? '')) {
            return;
        }

        router.patch(updateHighlight.url(highlight.id), { note: note || null }, { preserveScroll: true, preserveState: true, only: ['highlights'] });
    }

    function develop(highlight: Highlight) {
        saveNote(highlight);
        router.post(developHighlight.url(highlight.id));
    }

    function remove(highlight: Highlight) {
        router.delete(destroyHighlight.url(highlight.id), { preserveScroll: true, preserveState: true, only: ['highlights'] });
    }
</script>

<div class="flex flex-col gap-4 text-sm">
    <label class="flex flex-col gap-1.5">
        <span class="text-xs font-medium tracking-wide text-muted-foreground uppercase">The main claim, in my words</span>
        <textarea
            class="min-h-20 rounded-md border bg-background p-2 font-serif text-[15px] leading-5.75"
            placeholder={item.kind === 'video' ? 'What is this video saying, put the way you would explain it?' : 'What is this article saying, put the way you would explain it?'}
            bind:value={documentNote}
            onblur={saveDocumentNote}
        ></textarea>
    </label>

    <div class="flex flex-col gap-2">
        <p class="text-xs font-medium tracking-wide text-muted-foreground uppercase">
            Highlights ({highlights.length})
        </p>

        {#each highlights as highlight (highlight.id)}
            <article
                bind:this={cards[highlight.id]}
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
                {#if !located.has(highlight.id)}
                    <p class="mt-1 text-xs text-muted-foreground">This passage is no longer in the text.</p>
                {/if}
                <label class="mt-2 flex flex-col gap-1">
                    <span class="text-xs font-medium">In my words</span>
                    <textarea
                        class="w-full rounded-md border bg-background p-2 font-serif text-[15px] leading-5.75"
                        rows="2"
                        placeholder="Say it the way you'd explain it to a friend…"
                        bind:value={notes[highlight.id]}
                        onfocus={() => (activeId = highlight.id)}
                        onblur={() => saveNote(highlight)}
                    ></textarea>
                </label>
                {#if isMostlyQuoted(notes[highlight.id] ?? '', highlight.quote)}
                    <p class="mt-1.5 text-xs text-amber-700 dark:text-amber-500">Mostly the author's wording. Try saying it the way you'd explain it.</p>
                {/if}
                {#if highlight.developed_into}
                    <div class="mt-2 flex flex-col gap-0.5 text-xs">
                        <span class="text-muted-foreground">Developed into</span>
                        <Link href={showNote.url(highlight.developed_into.id)} class="font-medium underline underline-offset-2">{highlight.developed_into.title}</Link>
                    </div>
                {/if}
                <div class="mt-2 flex items-center justify-between gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded p-1 text-xs text-muted-foreground hover:text-destructive"
                        onclick={() => remove(highlight)}
                    >
                        <Trash2 class="size-3.5" /> Remove
                    </button>
                    {#if !highlight.developed_into}
                        <button
                            type="button"
                            class="h-7.5 rounded-md bg-primary px-2.5 text-[13px] font-medium text-primary-foreground hover:bg-primary/90"
                            onclick={() => develop(highlight)}
                        >
                            Develop into a note →
                        </button>
                    {/if}
                </div>
            </article>
        {:else}
            <p class="text-muted-foreground">
                Select text in the {item.kind === 'video' ? 'transcript' : 'article'} and choose Highlight.
            </p>
        {/each}
    </div>
</div>
