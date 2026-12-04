export type ItemKind = 'article' | 'video';
export type ItemLocation = 'library' | 'archive';
export type FetchStatus = 'pending' | 'ready' | 'failed';

export type ItemSummary = {
    id: number;
    url: string;
    kind: ItemKind;
    location: ItemLocation;
    fetch_status: FetchStatus;
    fetch_error: string | null;
    title: string;
    excerpt: string | null;
    author: string | null;
    source: string | null;
    thumbnail_url: string | null;
    published_at: string | null;
    saved_at: string | null;
    word_count: number | null;
    feed_id: number | null;
};

export type TranscriptLine = {
    start: number | null;
    text: string;
};

/** A paragraph's text is its lines joined by single spaces. Older transcripts have no lines. */
export type TranscriptParagraph = TranscriptLine & {
    lines?: TranscriptLine[];
};

export type Item = ItemSummary & {
    content_html: string | null;
    has_full_content: boolean;
    video_id: string | null;
    transcript: TranscriptParagraph[] | null;
    transcript_status: 'available' | 'unavailable' | 'pasted' | null;
    note: string | null;
    feed?: { id: number; title: string } | null;
};

export type Highlight = {
    id: number;
    quote: string;
    prefix: string;
    suffix: string;
    position: number;
    note: string | null;
    developed_into?: { id: number; title: string } | null;
    created_at: string | null;
};

export type Feed = {
    id: number;
    title: string;
    url: string;
    site_url: string | null;
    is_youtube: boolean;
    last_fetched_at: string | null;
    last_error: string | null;
    library_count?: number;
};

export type SimplePaginated<T> = {
    data: T[];
    links: {
        first: string | null;
        last: string | null;
        prev: string | null;
        next: string | null;
    };
    meta: {
        current_page: number;
        per_page: number;
        from: number | null;
        to: number | null;
    };
};
