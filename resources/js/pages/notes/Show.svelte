<script lang="ts">
    import { router, setLayoutProps } from '@inertiajs/svelte';
    import type { Editor } from '@tiptap/core';
    import { onDestroy, onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { formatDate } from '@/lib/format';
    import { createNoteEditor, focusFirstParagraph } from '@/lib/note-editor';
    import { destroy, file, index, update } from '@/routes/notes';
    import type { Note } from '@/types';

    type Need = 'title' | 'idea' | 'place';

    let {
        note,
        missingForFiling,
        errors = {},
    }: {
        note: Note;
        missingForFiling: Need[];
        errors?: Record<string, string>;
    } = $props();

    // The editor owns the text once the page opens; later prop updates only refresh filing state.
    // svelte-ignore state_referenced_locally
    let title = $state(note.title ?? '');
    // svelte-ignore state_referenced_locally
    let body = $state(note.body ?? '');
    let showCapture = $state(true);
    let saving = $state(false);
    let dirty = false;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let element = $state<HTMLDivElement | null>(null);
    let titleField = $state<HTMLTextAreaElement | null>(null);
    let editor: Editor | null = null;

    const filed = $derived(note.filed_at !== null);
    const heading = $derived(title.trim() || 'New note');

    $effect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Notes', href: index() },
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

    function save() {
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
                only: ['note', 'missingForFiling'],
                onFinish: () => (saving = false),
            },
        );
    }

    function changed() {
        dirty = true;
        clearTimeout(timer);
        timer = setTimeout(save, 800);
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

    function fileNote() {
        save();
        router.post(file.url(note.id), {}, { preserveScroll: true, only: ['note', 'missingForFiling', 'errors'] });
    }

    function deleteNote() {
        if (confirm('Delete this note? This cannot be undone.')) {
            clearTimeout(timer);
            dirty = false;
            router.delete(destroy.url(note.id));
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
            });
        }

        if (!title) {
            titleField?.focus();
        }
    });

    onDestroy(() => {
        save();
        editor?.destroy();
    });
</script>

<svelte:window onbeforeunload={() => save()} />

<AppHead title={heading} />

<div class="flex min-h-[calc(100svh-4rem)] w-full">
    <div class="flex min-w-0 flex-1 justify-center px-6 pt-9 pb-24">
        <div class="flex w-full max-w-160 flex-col gap-5.5">
            {#if note.capture && showCapture}
                <div class="flex flex-col gap-2 rounded-md border border-yellow-200 bg-yellow-50 px-3.5 py-3 dark:border-yellow-900 dark:bg-yellow-950/40">
                    <div class="flex items-center justify-between">
                        <span class="text-[11px] leading-3.5 font-semibold tracking-[0.06em] text-yellow-800 uppercase dark:text-yellow-300">Developing from a capture</span>
                        <button type="button" class="text-xs text-yellow-700 hover:underline dark:text-yellow-400" onclick={() => (showCapture = false)}>Hide</button>
                    </div>
                    <p class="font-serif text-[15px] leading-5.75 whitespace-pre-line text-yellow-950 dark:text-yellow-100">{note.capture}</p>
                    <p class="text-xs text-yellow-700 dark:text-yellow-400">
                        {note.item ? `${note.item.title}. ` : ''}The capture stays up here and is never copied into your note.
                    </p>
                </div>
            {/if}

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

            <div bind:this={element}></div>
        </div>
    </div>

    <aside class="flex w-80 shrink-0 flex-col gap-6 border-l px-4.5 py-6.5">
        {#if filed}
            <div class="flex flex-col gap-1">
                <h2 class="text-[15px] leading-4.5 font-semibold">In your slip-box</h2>
                <p class="text-[13px] leading-4.75 text-muted-foreground">Filed {formatDate(note.filed_at)}.</p>
            </div>
        {:else}
            <div class="flex flex-col gap-1">
                <h2 class="text-[15px] leading-4.5 font-semibold">Place this note</h2>
                <p class="text-[13px] leading-4.75 text-muted-foreground">
                    Where would you want to come across it again? A note joins your slip-box once it sits next to another note.
                </p>
                {#if !missingForFiling.includes('place')}
                    <p class="mt-2 text-[13px] leading-4.75 text-muted-foreground">This is your first note, so it doesn't need a place yet.</p>
                {/if}
            </div>
        {/if}

        <div class="flex-1"></div>

        <div class="flex flex-col gap-2">
            {#if !filed}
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
