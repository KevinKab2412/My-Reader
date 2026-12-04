export type NoteType = 'fleeting' | 'note';

export type Note = {
    id: number;
    type: NoteType;
    title: string | null;
    body: string | null;
    capture: string | null;
    idea: string;
    item?: { id: number; title: string } | null;
    filed_at: string | null;
    created_at: string;
    updated_at: string;
};

export type NoteBrief = { id: number; title: string };

export type NoteRelation =
    | 'up'
    | 'next'
    | 'same'
    | 'supports'
    | 'challenges'
    | 'qualifies'
    | 'extends'
    | 'parallels';

export type NoteLinkEntry = {
    link_id: number;
    relation: NoteRelation;
    reason: string | null;
    note: NoteBrief;
};

export type NoteNeighbourhood = {
    trail: NoteBrief[];
    up: NoteLinkEntry | null;
    prev: NoteLinkEntry | null;
    next: NoteLinkEntry | null;
    down: NoteLinkEntry[];
    same: NoteLinkEntry[];
    connections: NoteLinkEntry[];
    linkedFrom: NoteLinkEntry[];
};

export type NoteSearchResult = {
    kind: 'note' | 'source' | 'fleeting';
    id: number;
    title: string;
    snippet: string | null;
};

export type NoteReference = {
    id: number;
    quote: string;
    item: { id: number; title: string; site: string | null } | null;
};
