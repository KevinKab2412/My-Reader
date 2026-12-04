import { Extension } from '@tiptap/core';
import type { Editor } from '@tiptap/core';
import type { Node as ProseMirrorNode } from '@tiptap/pm/model';
import { Plugin, PluginKey } from '@tiptap/pm/state';
import type { EditorState } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';
import type { MarginAnchor, NoteThread, ThreadKind } from '@/types';

/** Text kept either side of a passage, so it can be found again after the note changes. */
const context = 40;

/** A card in the margin: an open thread, or one the margin is still thinking about. */
export type MarginCard =
    | { key: string; anchor: MarginAnchor; thread: NoteThread }
    | { key: string; anchor: MarginAnchor; pending: ThreadKind };

type MarginOptions = {
    /** ⌘↵ asks the margin about what was just written. */
    onQuestion: () => void;
    /** Builds a card's element; returns a function that tears it down. */
    render: (card: MarginCard, element: HTMLElement) => () => void;
};

const marginKey = new PluginKey<MarginCard[]>('margin');

/**
 * The note's text as one string, with each character's position in the document, so a quoted
 * passage can be found again.
 */
function textIndex(doc: ProseMirrorNode): {
    text: string;
    positions: number[];
} {
    let text = '';
    const positions: number[] = [];

    doc.descendants((node, pos) => {
        if (!node.isTextblock) {
            return true;
        }

        if (text !== '') {
            text += '\n';
            positions.push(pos);
        }

        node.forEach((child, offset) => {
            if (child.isText && child.text) {
                for (let index = 0; index < child.text.length; index++) {
                    text += child.text[index];
                    positions.push(pos + 1 + offset + index);
                }
            }
        });

        return false;
    });

    return { text, positions };
}

/** Finds where an anchored passage sits now: the best match on its context, then its old position. */
function locate(
    doc: ProseMirrorNode,
    anchor: MarginAnchor,
): { from: number; to: number } | null {
    const { text, positions } = textIndex(doc);
    const quote = anchor.quote.trim();

    if (!quote) {
        return null;
    }

    let best: { index: number; score: number } | null = null;

    for (
        let index = text.indexOf(quote);
        index !== -1;
        index = text.indexOf(quote, index + 1)
    ) {
        const before = text.slice(Math.max(0, index - context), index);
        const after = text.slice(
            index + quote.length,
            index + quote.length + context,
        );
        const score =
            (anchor.prefix && before.endsWith(anchor.prefix) ? 2 : 0) +
            (anchor.suffix && after.startsWith(anchor.suffix) ? 2 : 0) -
            Math.abs(index - anchor.position) / Math.max(text.length, 1);

        if (!best || score > best.score) {
            best = { index, score };
        }
    }

    if (!best) {
        return null;
    }

    return {
        from: positions[best.index],
        to: positions[best.index + quote.length - 1] + 1,
    };
}

/**
 * The passage to ask about: the selection, or else the paragraph the cursor is in.
 */
export function passageAt(state: EditorState): MarginAnchor | null {
    const { from, to, empty, $from } = state.selection;
    const start = empty ? $from.start() : from;
    const end = empty ? $from.end() : to;
    const quote = state.doc.textBetween(start, end, '\n').trim();

    if (!quote || !$from.parent.isTextblock) {
        return null;
    }

    const { text, positions } = textIndex(state.doc);
    const index = Math.max(
        0,
        positions.findIndex((pos) => pos >= start),
    );
    const at = text.indexOf(quote, Math.max(0, index - 1));
    const position = at === -1 ? index : at;

    return {
        quote,
        prefix: text.slice(Math.max(0, position - context), position),
        suffix: text.slice(
            position + quote.length,
            position + quote.length + context,
        ),
        position,
    };
}

function decorate(
    doc: ProseMirrorNode,
    cards: MarginCard[],
    render: MarginOptions['render'],
): DecorationSet {
    const decorations: Decoration[] = [];

    for (const card of cards) {
        const range = locate(doc, card.anchor);

        if (!range) {
            continue;
        }

        const $to = doc.resolve(range.to);
        const after = $to.after($to.depth);

        decorations.push(
            Decoration.inline(range.from, range.to, {
                class: 'margin-anchor',
            }),
            Decoration.widget(
                after,
                () => {
                    const element = document.createElement('div');
                    element.contentEditable = 'false';
                    element.className = 'margin-card';
                    const teardown = render(card, element);
                    (
                        element as HTMLElement & { teardown?: () => void }
                    ).teardown = teardown;

                    return element;
                },
                {
                    key: card.key,
                    side: 1,
                    ignoreSelection: true,
                    stopEvent: () => true,
                    destroy: (node) =>
                        (
                            node as HTMLElement & { teardown?: () => void }
                        ).teardown?.(),
                },
            ),
        );
    }

    return DecorationSet.create(doc, decorations);
}

/**
 * Shows margin threads beneath the passages they are about. The cards are decorations, so
 * nothing the margin says ever becomes part of the note's text.
 */
export const Margin = Extension.create<MarginOptions>({
    name: 'margin',

    // Above StarterKit's hard break, which also listens for ⌘↵.
    priority: 1000,

    addOptions() {
        return { onQuestion: () => {}, render: () => () => {} };
    },

    addKeyboardShortcuts() {
        return {
            'Mod-Enter': () => {
                this.options.onQuestion();

                return true;
            },
        };
    },

    addProseMirrorPlugins() {
        const render = this.options.render;

        return [
            new Plugin<MarginCard[]>({
                key: marginKey,
                state: {
                    init: () => [],
                    apply: (tr, cards) => tr.getMeta(marginKey) ?? cards,
                },
                props: {
                    decorations: (state) =>
                        decorate(
                            state.doc,
                            marginKey.getState(state) ?? [],
                            render,
                        ),
                },
            }),
        ];
    },
});

/** Replaces the cards shown in the margin. */
export function showMarginCards(editor: Editor, cards: MarginCard[]): void {
    editor.view.dispatch(
        editor.state.tr
            .setMeta(marginKey, cards)
            .setMeta('addToHistory', false),
    );
}
