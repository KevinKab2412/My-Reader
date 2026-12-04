<script module lang="ts">
    import { inbox } from '@/routes/notes';

    export const layout = {
        breadcrumbs: [
            { title: 'Notes', href: inbox() },
            { title: 'Inbox', href: inbox() },
        ],
    };
</script>

<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import SourceChip from '@/components/notes/SourceChip.svelte';
    import { captureAge } from '@/lib/format';
    import { destroy, develop, store } from '@/routes/notes/fleeting';
    import type { Note } from '@/types';

    let { notes }: { notes: Note[] } = $props();

    let body = $state('');
    let processing = $state(false);
    let error = $state<string | null>(null);

    const now = new Date();

    function keep() {
        if (!body.trim() || processing) {
            return;
        }

        router.post(
            store.url(),
            { body },
            {
                preserveScroll: true,
                onStart: () => (processing = true),
                onFinish: () => (processing = false),
                onSuccess: () => {
                    body = '';
                    error = null;
                },
                onError: (errors) => (error = errors.body ?? 'Could not keep this.'),
            },
        );
    }

    function developNote(note: Note) {
        router.post(develop.url(note.id));
    }

    function letGo(note: Note) {
        router.delete(destroy.url(note.id), { preserveScroll: true });
    }

    function onkeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            keep();
        }
    }
</script>

<AppHead title="Inbox" />

<div class="mx-auto flex w-full max-w-176 flex-col gap-8 px-4 py-12">
    <header class="flex flex-col gap-2">
        <h1 class="text-[30px] leading-9 font-semibold tracking-[-0.02em]">
            Inbox <span class="text-muted-foreground">{notes.length}</span>
        </h1>
        <p class="max-w-140 text-sm leading-5.5 text-muted-foreground">
            Fleeting thoughts wait here. Develop each into a note in your own words within a day or two, or let it go.
        </p>
    </header>

    <div class="flex flex-col gap-2.5 rounded-lg border px-4 py-3.5">
        <textarea
            bind:value={body}
            {onkeydown}
            rows="2"
            aria-label="Capture a thought"
            placeholder="What just occurred to you?"
            class="w-full resize-none bg-transparent font-serif text-[17px] leading-7 outline-none placeholder:text-neutral-400"
        ></textarea>
        {#if error}
            <p class="text-sm text-destructive">{error}</p>
        {/if}
        <div class="flex items-center justify-between gap-3 text-xs text-muted-foreground">
            <span>No formatting, no links, no tags. Just the thought.</span>
            <span class="shrink-0">⌘↵ to keep</span>
        </div>
    </div>

    {#if notes.length === 0}
        <div class="flex flex-col items-center gap-2 py-16 text-center">
            <p class="font-serif text-xl">Nothing waiting.</p>
            <p class="text-sm text-muted-foreground">Capture a thought with ⌘⇧K from anywhere.</p>
        </div>
    {:else}
        <ul class="flex flex-col">
            {#each notes as note (note.id)}
                {@const age = captureAge(note.created_at, now)}
                <li class="flex gap-4 border-b py-5">
                    <div class="flex w-19 shrink-0 flex-col pt-1 text-[13px] leading-4">
                        {#if age.overdue}
                            <span class="font-medium text-amber-700">{age.label}</span>
                            <span class="text-amber-700/80">{age.detail}</span>
                        {:else}
                            <span class="font-medium text-neutral-700 dark:text-neutral-300">{age.label}</span>
                            {#if age.detail}
                                <span class="text-muted-foreground">{age.detail}</span>
                            {/if}
                        {/if}
                    </div>
                    <div class="flex min-w-0 flex-1 flex-col gap-2.5">
                        <p class="font-serif text-[17px] leading-7 whitespace-pre-line">{note.body}</p>
                        {#if note.item}
                            <div><SourceChip title={note.item.title} class="bg-muted" /></div>
                        {/if}
                    </div>
                    <div class="flex w-49 shrink-0 items-start justify-end gap-2">
                        <button
                            type="button"
                            class="h-8 rounded-md bg-primary px-3 text-[13px] font-medium text-primary-foreground hover:bg-primary/90"
                            onclick={() => developNote(note)}
                        >
                            Develop →
                        </button>
                        <button
                            type="button"
                            class="h-8 rounded-md border px-3 text-[13px] font-medium hover:bg-muted"
                            onclick={() => letGo(note)}
                        >
                            Let go
                        </button>
                    </div>
                </li>
            {/each}
        </ul>
    {/if}
</div>
