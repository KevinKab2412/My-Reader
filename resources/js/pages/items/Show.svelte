<script lang="ts">
    import { toast } from 'svelte-sonner';
    import { Form, page, router, setLayoutProps, usePoll } from '@inertiajs/svelte';
    import ExternalLink from '@lucide/svelte/icons/external-link';
    import Highlighter from '@lucide/svelte/icons/highlighter';
    import LoaderCircle from '@lucide/svelte/icons/loader-circle';
    import MessageSquarePlus from '@lucide/svelte/icons/message-square-plus';
    import ScrollText from '@lucide/svelte/icons/scroll-text';
    import { onDestroy, tick } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import InfoPanel from '@/components/reader/InfoPanel.svelte';
    import LiteratureCard from '@/components/reader/LiteratureCard.svelte';
    import LiteratureDialog from '@/components/reader/LiteratureDialog.svelte';
    import NotebookPanel from '@/components/reader/NotebookPanel.svelte';
    import { Button } from '@/components/ui/button';
    import { Skeleton } from '@/components/ui/skeleton';
    import { formatDate, formatTimestamp, readingTime } from '@/lib/format';
    import { trackPlayer, type TrackedPlayer } from '@/lib/youtube-player';
    import {
        anchorFromRange,
        buildIndex,
        locate,
        offsetAtPoint,
        paint,
        rangeFor,
        type Anchor,
        type Span,
        type TextIndex,
    } from '@/lib/highlights';
    import { library } from '@/routes';
    import { store as storeHighlight } from '@/routes/highlights';
    import { fetch as fetchTranscript, update as updateTranscript } from '@/routes/items/transcript';
    import type { Highlight } from '@/types';
    import type { LiteratureItem, LiteratureNote, LiteratureReference } from '@/types/literature';

    let {
        item,
        highlights,
        literatureNotes,
    }: { item: LiteratureItem; highlights: Highlight[]; literatureNotes: LiteratureNote[] } = $props();

    $effect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Library', href: library() },
                { title: item.title, href: '#' },
            ],
        });
    });

    const poll = usePoll(2000, { only: ['item'] }, { autoStart: false });

    $effect(() => {
        if (item.fetch_status === 'pending') {
            poll.start();
        } else {
            poll.stop();
        }
    });

    type ReaderTab = 'read' | 'literature';
    type PassageJump = { id: number; quote?: string; sourceUrl?: string };

    let tab = $state<ReaderTab>('read');
    let selectedLiterature = $state<number | null>(null);
    let openHighlight = $state<number | null>(null);
    let savingHighlight = $state(false);
    let pendingJump = $state<PassageJump | null>(null);
    let unavailablePassage = $state<PassageJump | null>(null);
    let readScroll = 0;
    let indexedRoot = $state<HTMLElement | null>(null);
    const modalHighlight = $derived(highlights.find((highlight) => highlight.id === openHighlight));

    $effect(() => {
        const query = new URL(page.url, 'http://localhost').searchParams;
        const highlight = Number(query.get('highlight'));
        const note = Number(query.get('note'));

        const requestedTab = query.get('tab') === 'literature' && !highlight ? 'literature' : 'read';
        tab = requestedTab;
        selectedLiterature = note || null;
        if (highlight) {
            pendingJump = { id: highlight };
        }

        if (requestedTab === 'literature' && note) {
            scrollToLiterature(note);
        }
    });
    let contentRoot = $state<HTMLElement | null>(null);
    let player = $state<HTMLIFrameElement | null>(null);
    let index = $state.raw<TextIndex | null>(null);
    let spans = $state<Map<number, Span>>(new Map());
    let activeId = $state<number | null>(null);
    let pending = $state<{ anchor: Anchor; top: number; left: number } | null>(null);
    let showTranscriptForm = $state(false);
    let tracked: TrackedPlayer | null = null;
    let currentTime = $state<number | null>(null);
    let playing = $state(false);
    let followVideo = $state(true);

    const hasTranscript = $derived((item.transcript?.length ?? 0) > 0);

    /* Every timed piece of the transcript in order: caption lines, or whole paragraphs when a transcript has no line timings. */
    const cues = $derived(
        (item.transcript ?? []).flatMap((paragraph, p) =>
            (paragraph.lines ?? [paragraph]).flatMap((line, l) => (line.start === null ? [] : [{ key: `${p}-${l}`, start: line.start }])),
        ),
    );

    /** The cue the video is on: the last one that has started. */
    const activeCue = $derived.by(() => {
        if (currentTime === null) {
            return null;
        }

        let active: string | null = null;

        for (const cue of cues) {
            if (cue.start > currentTime + 0.1) {
                break;
            }

            active = cue.key;
        }

        return active;
    });

    /** The paragraph holding the active cue. */
    const activeParagraph = $derived(activeCue === null ? null : Number(activeCue.split('-')[0]));

    $effect(() => {
        if (!player) {
            return;
        }

        tracked = trackPlayer(
            player,
            (seconds) => (currentTime = seconds),
            (isPlaying) => (playing = isPlaying),
        );

        return () => {
            tracked?.destroy();
            tracked = null;
        };
    });

    /* Keep the line being spoken in view while the video plays, like a teleprompter: centred in the
       space below the player when the player is pinned to the top of the window. */
    $effect(() => {
        const key = activeCue;

        if (!key || !playing || !followVideo || !contentRoot) {
            return;
        }

        const line = contentRoot.querySelector(`[data-cue="${key}"]`);

        if (!line) {
            return;
        }

        const covered = Math.max(0, player?.getBoundingClientRect().bottom ?? 0);
        const rect = line.getBoundingClientRect();
        const target = covered + (window.innerHeight - covered) / 2 - rect.height / 2;

        window.scrollBy({ top: rect.top - target, behavior: 'smooth' });
    });

    const meta = $derived(
        [item.author, item.source, formatDate(item.published_at), item.kind === 'article' ? readingTime(item.word_count) : null]
            .filter(Boolean)
            .join(' · '),
    );

    /* Re-anchor every highlight whenever the content or the highlights change. */
    $effect(() => {
        const root = contentRoot;
        const current = highlights;
        void item.content_html;
        void item.transcript;

        let cancelled = false;
        void tick().then(() => {
            if (cancelled) return;

            indexedRoot = root;
            if (!root) {
                index = null;
                spans = new Map();
                paint('reader-highlight', []);

                return;
            }

            index = buildIndex(root);
            const next = new Map<number, Span>();

            for (const highlight of current) {
                const span = locate(index, highlight);

                if (span) {
                    next.set(highlight.id, span);
                }
            }

            spans = next;
        });

        return () => { cancelled = true; };
    });

    $effect(() => {
        const jump = pendingJump;
        const hasReadableText = item.kind === 'video' ? hasTranscript : Boolean(item.content_html);
        if (!jump || tab !== 'read' || item.fetch_status === 'pending' || indexedRoot !== contentRoot || (hasReadableText && !contentRoot)) {
            return;
        }

        activeId = jump.id;
        if (spans.has(jump.id)) {
            reveal(jump.id);
        } else {
            unavailablePassage = {
                id: jump.id,
                quote: jump.quote ?? highlights.find((highlight) => highlight.id === jump.id)?.quote,
                sourceUrl: jump.sourceUrl ?? item.url,
            };
            void tick().then(() => document.getElementById('saved-passage')?.scrollIntoView({ block: 'center' }));
        }
        pendingJump = null;
    });

    $effect(() => {
        const ranges: Range[] = [];
        let active: Range[] = [];

        if (index) {
            for (const [id, span] of spans) {
                const range = rangeFor(index, span);

                if (range) {
                    (id === activeId ? active : ranges).push(range);
                }
            }
        }

        paint('reader-highlight', ranges);
        paint('reader-highlight-active', active);
    });

    onDestroy(() => {
        paint('reader-highlight', []);
        paint('reader-highlight-active', []);
    });

    function onSelectionEnd() {
        // Wait a tick so the browser has finished updating the selection.
        setTimeout(() => {
            const selection = window.getSelection();

            if (!contentRoot || !index || !selection || selection.rangeCount === 0 || selection.isCollapsed) {
                pending = null;

                return;
            }

            const range = selection.getRangeAt(0);
            const anchor = anchorFromRange(contentRoot, index, range);

            if (!anchor) {
                pending = null;

                return;
            }

            const rect = range.getBoundingClientRect();
            pending = { anchor, top: rect.top - 44, left: rect.left + rect.width / 2 };
        });
    }

    function onContentClick(event: MouseEvent) {
        const selection = window.getSelection();

        if (!index || (selection && !selection.isCollapsed)) {
            return;
        }

        const offset = offsetAtPoint(index, event.clientX, event.clientY);

        if (offset === null) {
            return;
        }

        for (const [id, span] of spans) {
            if (offset >= span.start && offset < span.end) {
                activeId = id;
                document.getElementById('reader-passage-card-' + id)?.scrollIntoView({ block: 'nearest' });

                return;
            }
        }

        const start = (event.target as Element | null)?.closest<HTMLElement>('[data-start]')?.dataset.start;

        if (start !== undefined) {
            tracked?.seek(Number(start));
        }
    }

    function createHighlight(withNote: boolean) {
        if (!pending || savingHighlight) {
            return;
        }

        const { anchor } = pending;
        pending = null;
        window.getSelection()?.removeAllRanges();

        router.post(storeHighlight.url(item.id), anchor, {
            preserveScroll: true,
            preserveState: true,
            only: ['highlights'],
            onStart: () => (savingHighlight = true),
            onFinish: () => (savingHighlight = false),
            onSuccess: (response) => {
                const highlightId = response.flash.highlightId;
                if (withNote && typeof highlightId === 'number') {
                    activeId = highlightId;
                    openHighlight = highlightId;
                }
            },
            onError: (errors) => toast.error(Object.values(errors)[0] ?? 'Could not save this highlight.'),
        });
    }

    function passageElement(id: number) {
        const span = spans.get(id);
        const range = span && index ? rangeFor(index, span) : null;
        return range?.startContainer.parentElement;
    }

    function passageTimestamp(id: number): number | null {
        const start = passageElement(id)?.closest<HTMLElement>('[data-start]')?.dataset.start;
        return start === undefined ? null : Number(start);
    }

    function reveal(id: number) {
        const timestamp = passageTimestamp(id);
        if (timestamp !== null) tracked?.seek(timestamp);
        passageElement(id)?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }

    function switchTab(next: ReaderTab, restoreReadScroll = true) {
        if (next === tab) return;
        if (tab === 'read') readScroll = window.scrollY;

        tab = next;
        pending = null;
        if (next === 'read' && restoreReadScroll) {
            void tick().then(() => window.scrollTo({ top: readScroll }));
        } else if (next === 'literature') {
            void tick().then(() => window.scrollTo({ top: 0 }));
        }
    }

    function scrollToLiterature(noteId: number) {
        void tick().then(() => document.getElementById('literature-' + noteId)?.scrollIntoView({ block: 'start' }));
    }

    function openLiterature(noteId: number) {
        selectedLiterature = noteId;
        switchTab('literature');
        scrollToLiterature(noteId);
    }

    function jumpToPassage(reference: LiteratureReference) {
        if (reference.highlight_id === null) return;

        unavailablePassage = null;
        switchTab('read', false);
        pendingJump = { id: reference.highlight_id, quote: reference.quote, sourceUrl: reference.source_url ?? undefined };
    }

    function seek(seconds: number) {
        tracked?.seek(seconds);
        player?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
</script>

<svelte:window onscroll={() => (pending = null)} />

<AppHead title={item.title} />

<div class="flex flex-wrap items-center gap-1 border-b px-4 md:px-8" aria-label="Source view">
    <button
        type="button"
        class="border-b-2 px-3 py-2.5 text-sm {tab === 'read' ? 'border-primary font-medium' : 'border-transparent text-muted-foreground'}"
        aria-pressed={tab === 'read'}
        onclick={() => switchTab('read')}
    >Read</button>
    <button
        type="button"
        class="border-b-2 px-3 py-2.5 text-sm {tab === 'literature' ? 'border-primary font-medium' : 'border-transparent text-muted-foreground'}"
        aria-pressed={tab === 'literature'}
        onclick={() => switchTab('literature')}
    >Literature notes <span class="ml-1 text-xs text-muted-foreground">{literatureNotes.length}</span></button>
</div>

{#if tab === 'literature'}
    <main class="mx-auto flex w-full max-w-176 flex-col gap-3 px-4 py-6 md:px-8">
        <h1 class="text-xl font-semibold">{item.title}</h1>
        {#each literatureNotes as note (note.id)}
            <LiteratureCard {note} itemId={item.id} selected={selectedLiterature === note.id} onJump={jumpToPassage} />
        {:else}
            <p class="text-sm text-muted-foreground">Choose Highlight + note while reading to start a Literature note from a passage.</p>
        {/each}
    </main>
{:else}
<div class="flex min-h-0 flex-1 flex-col lg:flex-row">
    <main class="min-w-0 flex-1 px-4 py-6 md:px-8">
        <div class="mx-auto flex max-w-[44rem] flex-col gap-6">
            <header class="flex flex-col gap-2">
                <h1 class="text-2xl leading-tight font-semibold md:text-3xl">{item.title}</h1>
                <p class="flex flex-wrap items-center gap-x-2 text-sm text-muted-foreground">
                    <span>{meta}</span>
                    <a href={item.url} target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 hover:text-foreground">
                        Original <ExternalLink class="size-3" />
                    </a>
                </p>
            </header>

            {#if unavailablePassage}
                <section id="saved-passage" class="flex scroll-mt-4 flex-col gap-2 rounded-md border p-4">
                    <p class="text-sm font-medium">This passage is no longer in the text.</p>
                    {#if unavailablePassage.quote}
                        <blockquote class="border-l-2 border-yellow-400 pl-3 font-serif">{unavailablePassage.quote}</blockquote>
                    {/if}
                    {#if unavailablePassage.sourceUrl}
                        <a href={unavailablePassage.sourceUrl} target="_blank" rel="noopener noreferrer" class="self-start text-sm underline">Open source</a>
                    {/if}
                    <Button variant="ghost" size="sm" class="self-start" onclick={() => (unavailablePassage = null)}>Dismiss</Button>
                </section>
            {/if}

            {#if item.kind === 'video' && item.video_id}
                <div class="z-10 aspect-video w-full overflow-hidden rounded-lg bg-black md:sticky md:top-0">
                    <iframe
                        bind:this={player}
                        class="size-full"
                        src={`https://www.youtube-nocookie.com/embed/${item.video_id}?enablejsapi=1&rel=0`}
                        title={item.title}
                        allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                        allowfullscreen
                    ></iframe>
                </div>

                <section class="flex flex-col gap-3">
                    <div class="flex items-center justify-between gap-2">
                        <h2 class="text-lg font-semibold">Transcript</h2>
                        {#if item.fetch_status === 'pending'}
                            <span class="flex items-center gap-1 text-sm text-muted-foreground"><LoaderCircle class="size-4 animate-spin" /> Looking for captions…</span>
                        {:else}
                            <div class="flex items-center gap-1">
                                {#if cues.length > 0}
                                    <Button variant="ghost" size="sm" aria-pressed={followVideo} onclick={() => (followVideo = !followVideo)}>
                                        <ScrollText class="size-4" /> {followVideo ? 'Following video' : 'Follow video'}
                                    </Button>
                                {/if}
                                <Button variant="ghost" size="sm" onclick={() => (showTranscriptForm = !showTranscriptForm)}>
                                    {hasTranscript ? 'Replace transcript' : 'Paste transcript'}
                                </Button>
                            </div>
                        {/if}
                    </div>

                    {#if showTranscriptForm}
                        <Form
                            {...updateTranscript.form(item.id)}
                            options={{ preserveScroll: true }}
                            onSuccess={() => (showTranscriptForm = false)}
                            class="flex flex-col gap-2"
                        >
                            {#snippet children({ errors, processing })}
                                <textarea
                                    name="transcript"
                                    rows="8"
                                    class="rounded-md border bg-background p-2 text-sm"
                                    placeholder="On YouTube, open ••• → Show transcript, select it all, copy, and paste it here. Timestamps like 1:23 are kept."
                                    required
                                ></textarea>
                                <InputError message={errors.transcript} />
                                <Button type="submit" size="sm" class="self-end" disabled={processing}>Save transcript</Button>
                            {/snippet}
                        </Form>
                    {/if}

                    {#if hasTranscript}
                        <!-- svelte-ignore a11y_click_events_have_key_events, a11y_no_static_element_interactions -->
                        <div
                            bind:this={contentRoot}
                            class="reader-content flex flex-col"
                            onmouseup={onSelectionEnd}
                            onkeyup={onSelectionEnd}
                            onclick={onContentClick}
                            data-testid="reader-content"
                        >
                            {#each item.transcript ?? [] as paragraph, i (i)}
                                <p
                                    class={[
                                        'my-2! -ml-4 border-l-[3px] pl-[13px] transition-[opacity,border-color] duration-300',
                                        activeParagraph === i ? 'border-sky-500' : 'border-transparent',
                                        playing && activeParagraph !== null && activeParagraph !== i && 'opacity-45',
                                    ]}
                                >
                                    {#if paragraph.start !== null}
                                        <button
                                            type="button"
                                            data-anchor-skip
                                            class="mr-2 rounded bg-muted px-1.5 py-0.5 font-sans text-xs text-muted-foreground tabular-nums hover:text-foreground"
                                            onclick={() => seek(paragraph.start ?? 0)}
                                        >{formatTimestamp(paragraph.start)}</button>
                                    {/if}{#each paragraph.lines ?? [paragraph] as line, l (l)}{#if l > 0}{' '}{/if}<span
                                            data-cue={line.start === null ? undefined : `${i}-${l}`}
                                            data-start={line.start ?? undefined}
                                            class={[
                                                'rounded-sm box-decoration-clone transition-colors duration-200',
                                                line.start !== null && 'cursor-pointer hover:bg-sky-500/10',
                                                activeCue === `${i}-${l}` &&
                                                    'bg-sky-500/30 text-foreground shadow-[0_0_0_3px] shadow-sky-500/30 hover:bg-sky-500/30',
                                            ]}>{line.text}</span>{/each}
                                </p>
                            {/each}
                        </div>
                    {:else if item.fetch_status !== 'pending'}
                        <div class="flex flex-col items-start gap-3 rounded-md border border-dashed p-4 text-sm text-muted-foreground">
                            <p>
                                No transcript could be fetched for this video. You can still watch it and take notes in the Source overview,
                                or paste the transcript to read and highlight it here.
                            </p>
                            <Button
                                size="sm"
                                variant="outline"
                                onclick={() => router.post(fetchTranscript.url(item.id), {}, { preserveScroll: true })}
                            >
                                Try fetching the transcript again
                            </Button>
                        </div>
                    {/if}

                    {#if item.content_html}
                        <details class="text-sm">
                            <summary class="cursor-pointer text-muted-foreground">Video description</summary>
                            <div class="mt-2 text-sm leading-relaxed [&_a]:text-primary [&_a]:underline">{@html item.content_html}</div>
                        </details>
                    {/if}
                </section>
            {:else if item.fetch_status === 'pending' && !item.content_html}
                <div class="flex flex-col gap-3" aria-label="Loading article">
                    <Skeleton class="h-4 w-full" />
                    <Skeleton class="h-4 w-11/12" />
                    <Skeleton class="h-4 w-4/5" />
                    <Skeleton class="h-4 w-full" />
                    <Skeleton class="h-4 w-2/3" />
                </div>
            {:else if item.content_html}
                {#if item.fetch_status === 'pending'}
                    <p class="flex items-center gap-2 text-sm text-muted-foreground"><LoaderCircle class="size-4 animate-spin" /> Fetching the full article…</p>
                {:else if !item.has_full_content && item.fetch_error}
                    <p class="text-sm text-muted-foreground">Showing the feed's copy: the full article couldn't be fetched ({item.fetch_error}).</p>
                {/if}
                <!-- svelte-ignore a11y_click_events_have_key_events, a11y_no_noninteractive_element_interactions -->
                <article
                    bind:this={contentRoot}
                    class="reader-content"
                    onmouseup={onSelectionEnd}
                    onkeyup={onSelectionEnd}
                    onclick={onContentClick}
                    data-testid="reader-content"
                >
                    {@html item.content_html}
                </article>
            {:else}
                <div class="rounded-md border border-dashed p-6 text-sm">
                    <p class="font-medium">Couldn't get readable text for this page.</p>
                    <p class="mt-1 text-muted-foreground">{item.fetch_error ?? 'The page had no article content.'}</p>
                    <a href={item.url} target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex items-center gap-1 text-primary hover:underline">
                        Read it on the original site <ExternalLink class="size-3" />
                    </a>
                </div>
            {/if}
        </div>
    </main>

    <aside class="flex w-full shrink-0 flex-col gap-3 border-t p-4 lg:sticky lg:top-0 lg:h-[calc(100svh-4rem)] lg:w-80 lg:overflow-y-auto lg:border-t-0 lg:border-l">
        {#key item.id}
            <NotebookPanel
                {item}
                {highlights}
                notes={literatureNotes}
                located={indexedRoot === contentRoot && item.fetch_status !== 'pending' ? new Set(spans.keys()) : null}
                bind:activeId
                onReveal={(highlight) => reveal(highlight.id)}
                onNote={(highlight) => (openHighlight = highlight.id)}
                onOpenLiterature={openLiterature}
            />
        {/key}
        <details class="rounded-md border p-3 text-sm">
            <summary class="cursor-pointer font-medium">Info</summary>
            <div class="mt-3"><InfoPanel {item} highlightCount={highlights.length} /></div>
        </details>
    </aside>
</div>
{/if}

{#if modalHighlight}
    {#key modalHighlight.id}
        <LiteratureDialog
            highlight={modalHighlight}
            notes={literatureNotes}
            timestamp={passageTimestamp(modalHighlight.id)}
            onClose={() => (openHighlight = null)}
        />
    {/key}
{/if}

{#if pending}
    <div
        class="fixed z-50 flex -translate-x-1/2 gap-1 rounded-md border bg-popover p-1 shadow-lg"
        style:top={`${Math.max(8, pending.top)}px`}
        style:left={`${pending.left}px`}
    >
        <Button size="sm" onmousedown={(event: MouseEvent) => event.preventDefault()} onclick={() => createHighlight(false)}>
            <Highlighter class="size-4" /> Highlight
        </Button>
        <Button size="sm" variant="outline" onmousedown={(event: MouseEvent) => event.preventDefault()} onclick={() => createHighlight(true)}>
            <MessageSquarePlus class="size-4" /> Highlight + note
        </Button>
    </div>
{/if}
