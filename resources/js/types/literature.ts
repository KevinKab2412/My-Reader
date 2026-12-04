import type { Item } from './reader';

export type SourceOverview = Partial<
    Record<'capture' | 'questions' | 'follow_up', string | null>
>;

export type LiteratureItem = Item & { source_overview: SourceOverview | null };

export type PassageFields = {
    point: string | null;
    context: string | null;
    response: string | null;
};

export type LiteratureReference = PassageFields & {
    id: number;
    highlight_id: number | null;
    quote: string;
    position: number | null;
    source_title: string | null;
    source_url: string | null;
};

export type LiteratureNote = {
    id: number;
    title: string;
    body: string | null;
    created_at: string | null;
    item?: { id: number; title: string } | null;
    references: LiteratureReference[];
    developed_notes?: { id: number; title: string }[];
};
