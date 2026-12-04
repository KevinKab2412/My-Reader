export type NoteType = 'fleeting' | 'literature' | 'atomic' | 'project';

export type Note = {
    id: number;
    type: NoteType;
    title: string | null;
    body: string | null;
    capture: string | null;
    idea: string;
    item?: { id: number; title: string } | null;
    filed_at: string | null;
    nudges_enabled?: boolean;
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
    kind: 'note' | 'source' | 'fleeting' | 'literature' | 'project';
    item_id?: number;
    id: number;
    title: string;
    snippet: string | null;
};

export type NoteReference = {
    id: number;
    quote: string;
    highlight_id: number | null;
    source_url: string | null;
    source_title: string | null;
    item: { id: number; title: string; site: string | null } | null;
};

export type ThreadKind = 'question' | 'ask' | 'nudge';

/** Where a margin thread sits: the passage it is about, with a little text either side. */
export type MarginAnchor = {
    quote: string;
    prefix: string;
    suffix: string;
    position: number;
};

export type NoteThreadMessage = {
    id: number;
    role: 'user' | 'assistant';
    content: string;
};

export type NoteThread = MarginAnchor & {
    id: number;
    kind: ThreadKind;
    messages: NoteThreadMessage[];
};
