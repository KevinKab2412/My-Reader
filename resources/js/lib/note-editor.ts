import { Editor, Extension } from '@tiptap/core';
import { Markdown } from '@tiptap/markdown';
import { Plugin } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';
import StarterKit from '@tiptap/starter-kit';
import { Margin } from '@/lib/margin';
import type { MarginCard } from '@/lib/margin';

const writingSpace = 'noteWritingSpace';

/** What each section asks for while it is still empty. */
const prompts: Record<string, string> = {
    idea: "What is the one idea, in your words? Write it for someone who hasn't read the source.",
    reasoning: 'Why do you believe it? What would change your mind?',
};

/**
 * Shows each empty section's prompt in the paragraph beneath its heading.
 */
const SectionPrompts = Extension.create({
    name: 'sectionPrompts',

    addProseMirrorPlugins() {
        return [
            new Plugin({
                props: {
                    decorations: (state) => {
                        const decorations: Decoration[] = [];
                        let section: string | null = null;

                        state.doc.forEach((node, offset) => {
                            if (node.type.name === 'heading') {
                                section = node.textContent.trim().toLowerCase();

                                return;
                            }

                            const prompt = section
                                ? prompts[section]
                                : undefined;

                            if (
                                prompt &&
                                node.type.name === 'paragraph' &&
                                node.content.size === 0
                            ) {
                                decorations.push(
                                    Decoration.node(
                                        offset,
                                        offset + node.nodeSize,
                                        {
                                            class: 'is-empty',
                                            'data-placeholder': prompt,
                                        },
                                    ),
                                );
                            }

                            section = null;
                        });

                        return DecorationSet.create(state.doc, decorations);
                    },
                },
            }),
        ];
    },
});

/**
 * Gives every section heading a paragraph to write in, so an empty section can be clicked into
 * and shows its prompt.
 */
function ensureWritingSpace(editor: Editor): void {
    const { doc, schema } = editor.state;
    const tr = editor.state.tr;
    const gaps: number[] = [];

    doc.forEach((node, offset, index) => {
        const next = index + 1 < doc.childCount ? doc.child(index + 1) : null;

        if (
            node.type.name === 'heading' &&
            (next === null || next.type.name === 'heading')
        ) {
            gaps.push(offset + node.nodeSize);
        }
    });

    for (const pos of gaps.reverse()) {
        tr.insert(pos, schema.nodes.paragraph.create());
    }

    if (tr.docChanged) {
        tr.setMeta('addToHistory', false);
        tr.setMeta(writingSpace, true);
        editor.view.dispatch(tr);
    }
}

export function createNoteEditor(options: {
    element: HTMLElement;
    markdown: string;
    onChange: (markdown: string) => void;
    /** Typing [[ asks to connect this note to another. */
    onConnect?: () => void;
    /** Margin threads beneath passages, and ⌘↵ to start one. */
    margin?: {
        onQuestion: () => void;
        render: (card: MarginCard, element: HTMLElement) => () => void;
    };
}): Editor {
    const editor = new Editor({
        element: options.element,
        extensions: [
            StarterKit.configure({
                heading: { levels: [2, 3] },
                link: false,
                codeBlock: false,
                horizontalRule: false,
            }),
            Markdown,
            SectionPrompts,
            ...(options.margin ? [Margin.configure(options.margin)] : []),
        ],
        content: options.markdown,
        contentType: 'markdown',
        editorProps: {
            attributes: {
                class: 'note-prose outline-none',
                'aria-label': 'Note',
            },
            handleTextInput: (view, from, to, text) => {
                if (
                    text !== '[' ||
                    !options.onConnect ||
                    view.state.doc.textBetween(Math.max(0, from - 1), from) !==
                        '['
                ) {
                    return false;
                }

                view.dispatch(view.state.tr.delete(from - 1, to));
                options.onConnect();

                return true;
            },
        },
        onCreate: ({ editor: current }) => ensureWritingSpace(current),
        onUpdate: ({ editor: current, transaction }) => {
            if (!transaction.getMeta(writingSpace)) {
                options.onChange(markdownOf(current));
            }
        },
    });

    return editor;
}

/** Puts the cursor at the end of the first paragraph, which is where the idea is written. */
export function focusFirstParagraph(editor: Editor): void {
    let target: number | null = null;

    editor.state.doc.forEach((node, offset) => {
        if (target === null && node.type.name === 'paragraph') {
            target = offset + node.nodeSize - 1;
        }
    });

    editor.commands.focus(target ?? 'start');
}

export function markdownOf(editor: Editor): string {
    return editor
        .getMarkdown()
        .replace(/(&nbsp;| )/g, '')
        .replace(/\n{3,}/g, '\n\n')
        .trim();
}
