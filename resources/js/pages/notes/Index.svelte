<script module lang="ts">
    import { index } from '@/routes/notes';

    export const layout = {
        breadcrumbs: [{ title: 'Atomic', href: index() }],
    };
</script>

<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { formatDate } from '@/lib/format';
    import { show, store } from '@/routes/notes';
    import type { Note } from '@/types';

    let { notes }: { notes: Note[] } = $props();

    const drafts = $derived(notes.filter((note) => note.filed_at === null).length);
</script>

<AppHead title="Atomic notes" />

<div class="mx-auto flex w-full max-w-176 flex-col gap-8 px-4 py-12">
    <header class="flex items-end justify-between gap-6">
        <div class="flex flex-col gap-2">
            <h1 class="text-[30px] leading-9 font-semibold tracking-[-0.02em]">
                Atomic notes <span class="text-muted-foreground">{notes.length}</span>
            </h1>
            <p class="max-w-140 text-sm leading-5.5 text-muted-foreground">
                One idea each, in your own words.{drafts > 0 ? ` ${drafts} ${drafts === 1 ? 'draft is' : 'drafts are'} waiting for a place.` : ''}
            </p>
        </div>
        <button
            type="button"
            class="h-8 shrink-0 rounded-md bg-primary px-3 text-[13px] font-medium text-primary-foreground hover:bg-primary/90"
            onclick={() => router.post(store.url())}
        >
            New Atomic note
        </button>
    </header>

    {#if notes.length === 0}
        <div class="flex flex-col items-center gap-2 py-16 text-center">
            <p class="font-serif text-xl">No Atomic notes yet.</p>
            <p class="text-sm text-muted-foreground">Develop a Literature note or a Fleeting capture, or start a new Atomic note.</p>
        </div>
    {:else}
        <ul class="flex flex-col">
            {#each notes as note (note.id)}
                <li class="border-b">
                    <Link href={show.url(note.id)} class="flex items-start gap-4 py-4 hover:bg-muted/40">
                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <span class="text-[15px] leading-5 font-medium {note.title ? '' : 'text-muted-foreground'}">
                                {note.title || 'Untitled draft'}
                            </span>
                            {#if note.idea}
                                <span class="truncate font-serif text-[15px] leading-5.75 text-muted-foreground">{note.idea}</span>
                            {/if}
                        </div>
                        <span class="shrink-0 pt-0.5 text-xs text-muted-foreground">
                            {#if note.filed_at}
                                {formatDate(note.filed_at)}
                            {:else}
                                <span class="rounded-full border px-2 py-0.5">Draft</span>
                            {/if}
                        </span>
                    </Link>
                </li>
            {/each}
        </ul>
    {/if}
</div>
