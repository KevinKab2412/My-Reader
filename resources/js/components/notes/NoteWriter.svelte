<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import type { Editor } from '@tiptap/core';
    import { onDestroy, onMount } from 'svelte';
    import { createNoteEditor, focusFirstParagraph } from '@/lib/note-editor';
    import { update } from '@/routes/notes';
    import type { Note } from '@/types';

    let {
        note,
        title = $bindable(),
        saving = $bindable(false),
        onConnect,
    }: {
        note: Note;
        title: string;
        saving?: boolean;
        onConnect: () => void;
    } = $props();

    // The editor owns the text once the note opens; later prop updates only refresh what's around it.
    // svelte-ignore state_referenced_locally
    let body = note.body ?? '';
    let showCapture = $state(true);
    let dirty = false;
    let timer: ReturnType<typeof setTimeout> | undefined;
    let element = $state<HTMLDivElement | null>(null);
    let titleField = $state<HTMLTextAreaElement | null>(null);
    let editor: Editor | null = null;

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
