export type NoteType = 'fleeting' | 'note';

export type Note = {
    id: number;
    type: NoteType;
    title: string | null;
    body: string | null;
    capture: string | null;
    item?: { id: number; title: string } | null;
    filed_at: string | null;
    created_at: string;
};
