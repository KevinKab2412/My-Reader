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
