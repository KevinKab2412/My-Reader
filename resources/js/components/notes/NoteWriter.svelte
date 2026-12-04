<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import type { Editor } from '@tiptap/core';
    import { mount, onDestroy, onMount, unmount } from 'svelte';
    import { toast } from 'svelte-sonner';
    import MarginThread from '@/components/notes/MarginThread.svelte';
    import { passageAt, showMarginCards } from '@/lib/margin';
    import type { MarginCard } from '@/lib/margin';
    import { createNoteEditor, focusFirstParagraph } from '@/lib/note-editor';
    import { update } from '@/routes/notes';
    import { show as showItem } from '@/routes/items';
    import { reply, resolve, store as storeThread } from '@/routes/notes/threads';
    import type { Note, NoteThread, ThreadKind } from '@/types';

    let {
        note,
        title = $bindable(),
        saving = $bindable(false),
        threads = [],
        marginReady = false,
        onConnect,
    }: {
        note: Note;
        title: string;
        saving?: boolean;
        threads?: NoteThread[];
        marginReady?: boolean;
        onConnect: () => void;
    } = $props();

    /** How long a pause in writing lasts before an opted-in nudge may look at the paragraph. */
    const nudgePause = 15000;

    // The editor owns the text once the note opens; later prop updates only refresh what's around it.
    // svelte-ignore state_referenced_locally
    let body = note.body ?? '';
    let dirty = false;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let element = $state<HTMLDivElement | null>(null);
    let titleField = $state<HTMLTextAreaElement | null>(null);
    let editor: Editor | null = null;
    let pending = $state<MarginCard[]>([]);
    let pendingCount = 0;
    let nudgeTimer: ReturnType<typeof setTimeout> | undefined;
    let editorReady = $state(false);

    const cards = $derived<MarginCard[]>([
        ...threads.map((thread) => ({ key: `thread-${thread.id}-${thread.messages.length}`, anchor: thread, thread })),
        ...pending,
    ]);

    $effect(() => {
        if (editorReady && editor) {
            showMarginCards(editor, cards);
        }
    });

    /**
     * Asks the margin about the selection or the paragraph being written. An empty Ask asks for
     * one nudge, which may come back silent.
     */
    export function ask(question = '', kind: ThreadKind = question ? 'ask' : 'nudge', automatic = false) {
        if (!marginReady) {
            if (!automatic) {
                toast.info('The margin is off. Add ANTHROPIC_API_KEY to .env to turn it on.');
            }

            return;
        }

        const passage = editor ? passageAt(editor.state) : null;

        if (!passage) {
            if (!automatic) {
                toast.info('Put the cursor in a paragraph you have written, or select a passage, first.');
            }

            return;
        }

        if (automatic && threads.some((thread) => thread.kind === 'nudge')) {
            return;
        }

        save();

        const card: MarginCard = { key: `pending-${++pendingCount}`, anchor: passage, pending: kind };

        if (!automatic) {
            pending = [...pending, card];
        }

        router.post(
            storeThread.url(note.id),
            { ...passage, kind, question: question || null, automatic },
            {
                async: true,
                preserveScroll: true,
                preserveState: true,
                only: ['threads'],
                onFinish: () => (pending = pending.filter((candidate) => candidate !== card)),
            },
        );
    }

    function replyTo(threadId: number, body: string): Promise<boolean> {
        const before = threads.find((thread) => thread.id === threadId)?.messages.length ?? 0;

        return new Promise((done) => {
            let succeeded = false;

            router.post(
                reply.url(threadId),
                { body },
                {
                    async: true,
                    preserveScroll: true,
                    preserveState: true,
                    only: ['threads'],
                    // A margin that couldn't answer still redirects back, so keep the draft unless the thread grew.
                    onSuccess: (page) => {
                        const after = (page.props.threads as NoteThread[]).find((thread) => thread.id === threadId)?.messages.length ?? 0;
                        succeeded = after > before;
                    },
                    onFinish: () => done(succeeded),
                },
            );
        });
    }

    function resolveThread(threadId: number) {
        router.post(resolve.url(threadId), {}, { async: true, preserveScroll: true, preserveState: true, only: ['threads'] });
        editor?.commands.focus();
    }

    function renderCard(card: MarginCard, target: HTMLElement): () => void {
        const component = mount(MarginThread, {
            target,
            props: {
                card,
                onReply: replyTo,
                onResolve: resolveThread,
                onKeepWriting: () => editor?.commands.focus(),
            },
        });

        return () => void unmount(component);
    }

    /** Sends any unsaved changes now. */
    export function save() {
        clearTimeout(timer);

        if (!dirty) {
            return;
        }

        dirty = false;
        saving = true;
        router.patch(
            update.url(note.id),
            { title, body },
            {
                async: true,
                preserveScroll: true,
                preserveState: true,
                only: ['note', 'missingForFiling', 'nearby'],
                onFinish: () => (saving = false),
            },
        );
    }

    /** Drops unsaved changes, for a note that is about to be deleted. */
    export function discard() {
        clearTimeout(timer);
        dirty = false;
    }

    function changed() {
        dirty = true;
        clearTimeout(timer);
        timer = setTimeout(save, 800);

        clearTimeout(nudgeTimer);

        if (note.nudges_enabled) {
            nudgeTimer = setTimeout(() => ask('', 'nudge', true), nudgePause);
        }
    }

    function fitTitle() {
        if (titleField) {
            titleField.style.height = 'auto';
            titleField.style.height = `${titleField.scrollHeight}px`;
        }
    }

    function onTitleKeydown(event: KeyboardEvent) {
        if (event.key === 'Enter') {
            event.preventDefault();

            if (editor) {
                focusFirstParagraph(editor);
            }
        }
    }

    onMount(() => {
        fitTitle();

        if (element) {
            editor = createNoteEditor({
                element,
                markdown: body,
                onChange: (markdown) => {
                    body = markdown;
                    changed();
                },
                onConnect,
                margin: {
                    onQuestion: () => ask('', 'question'),
                    render: renderCard,
                },
            });
            editorReady = true;
        }

        if (!title) {
            titleField?.focus();
        }
    });

    onDestroy(() => {
        clearTimeout(nudgeTimer);
        save();
        editor?.destroy();
    });
</script>

<svelte:window onbeforeunload={() => save()} />

<textarea
    bind:this={titleField}
    bind:value={title}
    oninput={() => {
        fitTitle();
        changed();
    }}
    onkeydown={onTitleKeydown}
    rows="1"
    aria-label="Title"
    placeholder="State the idea as a claim"
    class="w-full resize-none overflow-hidden bg-transparent text-[32px] leading-10 font-semibold tracking-[-0.02em] outline-none placeholder:text-neutral-300 dark:placeholder:text-neutral-600"
></textarea>

<details open>
    <summary class="mb-2 cursor-pointer text-sm text-muted-foreground">Idea and reasoning</summary>
    <div bind:this={element}></div>
</details>

{#if note.capture}
    <details class="rounded-lg border px-4 py-3">
        <summary class="cursor-pointer text-sm font-medium">Original capture</summary>
        <p class="mt-3 font-serif whitespace-pre-wrap">{note.capture}</p>
        {#if note.item}
            <Link href={showItem.url(note.item.id)} class="text-xs text-muted-foreground hover:underline">{note.item.title}</Link>
        {/if}
    </details>
{/if}

<details class="rounded-lg border px-4 py-3">
    <summary class="cursor-pointer text-sm font-medium">Atomic note · synthesis questions</summary>
    <div class="mt-3 flex flex-col gap-3 text-xs text-muted-foreground">
        <p>Use a title that states the idea, question, or distinction, not just the topic. These prompts are optional; remove unused sections.</p>
        <div>
            <h3 class="font-semibold text-foreground">Develop your idea</h3>
            <ul class="list-inside list-disc">
                <li>What one idea is worth keeping independently of the source?</li>
                <li>Why does it matter to my thinking?</li>
                <li>Does it support, challenge, qualify, or extend an existing note?</li>
                <li>What can I conclude, and what remains uncertain?</li>
            </ul>
        </div>
        <div>
            <h3 class="font-semibold text-foreground">Write and connect</h3>
            <ul class="list-inside list-disc">
                <li>Does the title state the idea?</li>
                <li>Would this note make sense without the highlight visible?</li>
                <li>Have I linked to the exact source highlight?</li>
                <li>Which related notes should I link, and why?</li>
                <li>What question would lead me back to this note later?</li>
            </ul>
        </div>
        <p>
            <strong class="text-foreground">Idea</strong>
            Explain one idea in your own words. Would it make sense a year from now without reopening the source? A faithful explanation can be enough;
            an original discovery is not required.
        </p>
        <p>
            <strong class="text-foreground">Reasoning / example</strong>
            Why does the idea hold, or what example makes it clear? Note important conditions, uncertainty, or objections. Distinguish source-supported
            claims from your own inferences.
        </p>
    </div>
</details>
