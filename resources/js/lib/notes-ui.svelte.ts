import { search } from '@/routes/notes';
import type { NoteRelation, NoteSearchResult } from '@/types';

/** The ⌘K switcher. */
export const switcher = $state({ open: false });

/** The Connect dialog on a note's page, optionally opened with a note or a relation already chosen. */
export const connect = $state<{
    open: boolean;
    target: NoteSearchResult | null;
    relation: NoteRelation | null;
}>({ open: false, target: null, relation: null });

export async function searchNotes(
    params: Record<string, string>,
): Promise<NoteSearchResult[]> {
    const response = await fetch(search.url({ query: params }), {
        headers: {
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
        },
        credentials: 'same-origin',
    });

    if (!response.ok) {
        return [];
    }

    const { results } = (await response.json()) as {
        results: NoteSearchResult[];
    };

    return results;
}
