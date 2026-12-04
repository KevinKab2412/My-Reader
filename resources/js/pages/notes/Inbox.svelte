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
    import { Link, router } from '@inertiajs/svelte';
    import ChevronRight from '@lucide/svelte/icons/chevron-right';
    import AppHead from '@/components/AppHead.svelte';
    import CaptureTaskDialog from '@/components/notes/CaptureTaskDialog.svelte';
    import SourceChip from '@/components/notes/SourceChip.svelte';
    import { captureAge } from '@/lib/format';
    import { show as showSource } from '@/routes/items';
    import { destroy, develop, later as park, restore, store } from '@/routes/notes/fleeting';
    import type { Note } from '@/types';

    let { notes, later, projects }: { notes: Note[]; later: Note[]; projects: { id: number; title: string }[] } = $props();

    let body = $state('');
    let processing = $state(false);
    let error = $state<string | null>(null);
    let taskCapture = $state<Note | null>(null);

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

    function onkeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            keep();
        }
    }
</script>

<AppHead title="Inbox" />

<div class="mx-auto flex w-full max-w-176 flex-col gap-6 px-5 py-10 md:px-8">
    <header class="flex items-baseline gap-2">
        <h1 class="text-3xl font-semibold tracking-tight">Inbox</h1>
        <span class="text-lg text-muted-foreground">{notes.length}</span>
    </header>

    <div class="flex flex-col gap-2.5 rounded-lg border px-4 py-3.5">
        <textarea
            bind:value={body}
            {onkeydown}
            rows="2"
            aria-label="Capture a thought"
            placeholder="What just occurred to you?"
            class="w-full resize-none bg-transparent font-serif text-[17px] leading-7 outline-none placeholder:text-muted-foreground"
        ></textarea>
        {#if error}
            <p class="text-sm text-destructive">{error}</p>
        {/if}
        <div class="flex items-center justify-between gap-3 text-xs text-muted-foreground">
            <span>Capture quickly. No need to explain, connect, or polish yet.</span>
            <button type="button" class="shrink-0 hover:text-foreground disabled:opacity-50" disabled={!body.trim() || processing} onclick={keep}>⌘↵ to keep</button>
        </div>
    </div>

    <details class="text-sm text-muted-foreground">
        <summary class="cursor-pointer">Next step</summary>
        <p class="pt-1">On review: discard, turn into a task, develop an atomic note, or revisit later. Not every capture needs an atomic note.</p>
    </details>

    {#if notes.length}
        <ul class="divide-y border-y">
            {#each notes as note (note.id)}
                {@const age = captureAge(note.created_at, now)}
                <li class="flex flex-col gap-2 py-3.5">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 class="text-xs font-medium text-muted-foreground">Original capture</h2>
                        <span class="text-xs {age.overdue ? 'text-amber-700 dark:text-amber-400' : 'text-muted-foreground'}">{age.label} {age.detail ?? ''}</span>
                    </div>
                    <p class="font-serif text-[17px] leading-7 whitespace-pre-wrap">{note.body}</p>
                    <details class="text-xs text-muted-foreground">
                        <summary class="cursor-pointer">Context / source</summary>
                        <p class="py-1">Optional: What prompted this? Add a source link if there is one.</p>
                        {#if note.item}
                            <Link href={showSource.url(note.item.id)} class="inline-flex">
                                <SourceChip title={note.item.title} class="bg-muted" />
                            </Link>
                        {/if}
                    </details>
                    <div class="flex flex-wrap items-center gap-2 pt-1 text-xs">
                        <button type="button" class="rounded bg-primary px-2.5 py-1.5 font-medium text-primary-foreground" onclick={() => router.post(develop.url(note.id))}>
                            Develop Atomic note
                        </button>
                        <button type="button" class="rounded border px-2.5 py-1.5 hover:bg-muted" onclick={() => (taskCapture = note)}>Turn into a task</button>
                        <button type="button" class="rounded px-2.5 py-1.5 text-muted-foreground hover:bg-muted hover:text-foreground" onclick={() => router.patch(park.url(note.id), {}, { preserveScroll: true })}>Revisit later</button>
                        <button type="button" class="rounded px-2.5 py-1.5 text-muted-foreground hover:text-destructive" onclick={() => router.delete(destroy.url(note.id), { preserveScroll: true })}>Let go</button>
                    </div>
                </li>
            {/each}
        </ul>
    {:else}
        <p class="py-7 text-center text-sm text-muted-foreground">Nothing waiting.</p>
    {/if}

    <details class="group/later border-y">
        <summary class="flex cursor-pointer list-none items-center gap-2 py-3 text-sm font-medium [&::-webkit-details-marker]:hidden">
            <ChevronRight class="size-4 text-muted-foreground group-open/later:rotate-90" />
            Later <span class="text-xs text-muted-foreground">{later.length}</span>
        </summary>
        {#if later.length}
            <ul class="divide-y border-t">
                {#each later as note (note.id)}
                    <li class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1 py-2.5">
                        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                            <p class="font-serif text-sm whitespace-pre-wrap">{note.body}</p>
                            {#if note.item}
                                <Link href={showSource.url(note.item.id)} class="self-start">
                                    <SourceChip title={note.item.title} class="bg-muted" />
                                </Link>
                            {/if}
                        </div>
                        <button type="button" class="text-xs text-muted-foreground hover:text-foreground hover:underline" onclick={() => router.patch(restore.url(note.id), {}, { preserveScroll: true })}>Return to Inbox</button>
                    </li>
                {/each}
            </ul>
        {:else}
            <p class="pb-3 pl-6 text-sm text-muted-foreground">Nothing set aside.</p>
        {/if}
    </details>
</div>

{#if taskCapture}
    {#key taskCapture.id}
        <CaptureTaskDialog note={taskCapture} {projects} onClose={() => (taskCapture = null)} />
    {/key}
{/if}
