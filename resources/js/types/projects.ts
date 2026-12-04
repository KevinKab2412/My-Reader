export type Project = {
    id: number;
    title: string;
    outcome: string | null;
    start_date: string | null;
    due_date: string | null;
    state: 'planning' | 'active' | 'done';
};

export type ProjectAction = {
    id: number;
    body: string;
    done: boolean;
    capture: {
        body: string;
        source: { title: string; href: string } | null;
    } | null;
};

export type ProjectMaterial = {
    id: number;
    type: 'atomic' | 'literature' | 'project' | 'source';
    title: string;
    href: string | null;
};

export const projectStates: Record<Project['state'], string> = {
    planning: 'Planning',
    active: 'Active',
    done: 'Done',
};
