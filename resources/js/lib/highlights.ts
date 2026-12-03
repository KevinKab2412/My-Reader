/**
 * Highlight anchoring.
 *
 * A highlight is stored as the quoted text plus a little of the text before (prefix) and after
 * (suffix) it, measured against the item's saved content. To show it again we search the rendered
 * content's text for the quote and use the prefix and suffix to pick the right occurrence, then
 * paint it with the CSS Custom Highlight API so the article's DOM is never modified.
 */

/** Characters of surrounding text stored on each side of a quote. */
export const CONTEXT_LENGTH = 32;

/** Elements marked with this attribute (timestamps, buttons) are left out of the anchored text. */
export const SKIP_ATTRIBUTE = 'data-anchor-skip';

type TextEntry = { node: Text; start: number };

export type TextIndex = {
    text: string;
    entries: TextEntry[];
};

export type Anchor = {
    quote: string;
    prefix: string;
    suffix: string;
    position: number;
};

export type Span = { start: number; end: number };

export function buildIndex(root: HTMLElement): TextIndex {
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
        acceptNode: (node) =>
            node.parentElement?.closest(`[${SKIP_ATTRIBUTE}]`)
                ? NodeFilter.FILTER_REJECT
                : NodeFilter.FILTER_ACCEPT,
    });

    const entries: TextEntry[] = [];
    let text = '';

    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        entries.push({ node: node as Text, start: text.length });
        text += (node as Text).data;
    }

    return { text, entries };
}

/**
 * Convert a DOM boundary point (as found on a Range) to an offset in the index text.
 */
export function offsetOf(index: TextIndex, node: Node, offset: number): number {
    const entry = index.entries.find((candidate) => candidate.node === node);

    if (entry) {
        return entry.start + offset;
    }

    const boundary = document.createRange();
    boundary.setStart(node, offset);

    for (const candidate of index.entries) {
        if (boundary.comparePoint(candidate.node, 0) >= 0) {
            return candidate.start;
        }
    }

    return index.text.length;
}

export function rangeFor(index: TextIndex, span: Span): Range | null {
    const start = locatePoint(index, span.start, false);
    const end = locatePoint(index, span.end, true);

    if (!start || !end) {
        return null;
    }

    const range = document.createRange();
    range.setStart(start.node, start.offset);
    range.setEnd(end.node, end.offset);

    return range;
}

function locatePoint(
    index: TextIndex,
    offset: number,
    isEnd: boolean,
): { node: Text; offset: number } | null {
    for (const entry of index.entries) {
        const length = entry.node.data.length;
        const fits = isEnd
            ? offset > entry.start && offset <= entry.start + length
            : offset >= entry.start && offset < entry.start + length;

        if (fits) {
            return { node: entry.node, offset: offset - entry.start };
        }
    }

    return null;
}

/**
 * Describe the current selection as an anchor, or null when it is empty or outside the root.
 */
export function anchorFromRange(
    root: HTMLElement,
    index: TextIndex,
    range: Range,
): Anchor | null {
    if (range.collapsed || !root.contains(range.commonAncestorContainer)) {
        return null;
    }

    let start = offsetOf(index, range.startContainer, range.startOffset);
    let end = offsetOf(index, range.endContainer, range.endOffset);

    while (start < end && /\s/.test(index.text[start])) {
        start++;
    }

    while (end > start && /\s/.test(index.text[end - 1])) {
        end--;
    }

    if (end <= start) {
        return null;
    }

    return {
        quote: index.text.slice(start, end),
        prefix: index.text.slice(Math.max(0, start - CONTEXT_LENGTH), start),
        suffix: index.text.slice(end, end + CONTEXT_LENGTH),
        position: start,
    };
}

/**
 * Find where an anchor sits in the text: every occurrence of the quote is scored by how much of
 * the stored prefix and suffix surrounds it, with the stored position breaking ties.
 */
export function locate(index: TextIndex, anchor: Anchor): Span | null {
    const { text } = index;
    let best: { start: number; score: number } | null = null;

    for (
        let at = text.indexOf(anchor.quote);
        at !== -1;
        at = text.indexOf(anchor.quote, at + 1)
    ) {
        const before = text.slice(Math.max(0, at - anchor.prefix.length), at);
        const after = text.slice(
            at + anchor.quote.length,
            at + anchor.quote.length + anchor.suffix.length,
        );
        const score =
            sharedSuffixLength(before, anchor.prefix) +
            sharedPrefixLength(after, anchor.suffix) -
            Math.abs(at - anchor.position) / 1_000_000;

        if (!best || score > best.score) {
            best = { start: at, score };
        }
    }

    return best
        ? { start: best.start, end: best.start + anchor.quote.length }
        : null;
}

function sharedPrefixLength(a: string, b: string): number {
    let length = 0;

    while (length < a.length && length < b.length && a[length] === b[length]) {
        length++;
    }

    return length;
}

function sharedSuffixLength(a: string, b: string): number {
    let length = 0;

    while (
        length < a.length &&
        length < b.length &&
        a[a.length - 1 - length] === b[b.length - 1 - length]
    ) {
        length++;
    }

    return length;
}

/**
 * Paint ranges under a named highlight, or clear it when the API is unavailable or there is nothing to paint.
 */
export function paint(name: string, ranges: Range[]): void {
    if (typeof CSS === 'undefined' || !('highlights' in CSS)) {
        return;
    }

    if (ranges.length === 0) {
        CSS.highlights.delete(name);

        return;
    }

    CSS.highlights.set(name, new Highlight(...ranges));
}

/**
 * The text offset under a viewport point, used to tell which highlight was clicked.
 */
export function offsetAtPoint(
    index: TextIndex,
    x: number,
    y: number,
): number | null {
    const doc = document as Document & {
        caretPositionFromPoint?: (
            x: number,
            y: number,
        ) => { offsetNode: Node; offset: number } | null;
        caretRangeFromPoint?: (x: number, y: number) => Range | null;
    };

    const position = doc.caretPositionFromPoint?.(x, y);

    if (position) {
        return offsetOf(index, position.offsetNode, position.offset);
    }

    const range = doc.caretRangeFromPoint?.(x, y);

    return range
        ? offsetOf(index, range.startContainer, range.startOffset)
        : null;
}
