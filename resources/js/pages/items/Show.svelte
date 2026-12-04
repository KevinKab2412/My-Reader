<script lang="ts">
    import { toast } from 'svelte-sonner';
    import { Form, router, setLayoutProps, usePoll } from '@inertiajs/svelte';
    import ExternalLink from '@lucide/svelte/icons/external-link';
    import Highlighter from '@lucide/svelte/icons/highlighter';
    import LoaderCircle from '@lucide/svelte/icons/loader-circle';
    import MessageSquarePlus from '@lucide/svelte/icons/message-square-plus';
    import ScrollText from '@lucide/svelte/icons/scroll-text';
    import { onDestroy, tick } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import InfoPanel from '@/components/reader/InfoPanel.svelte';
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
    import type { Highlight, Item } from '@/types';

    let { item, highlights }: { item: Item; highlights: Highlight[] } = $props();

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

    let tab = $state<'info' | 'notebook'>('notebook');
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

        void tick().then(() => {
            if (!root) {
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
                tab = 'notebook';

                return;
            }
        }

        const start = (event.target as Element | null)?.closest<HTMLElement>('[data-start]')?.dataset.start;

        if (start !== undefined) {
            tracked?.seek(Number(start));
        }
    }

    function createHighlight(withNote: boolean) {
        if (!pending) {
            return;
        }

        const { anchor } = pending;
        pending = null;
        window.getSelection()?.removeAllRanges();

        router.post(storeHighlight.url(item.id), anchor, {
            preserveScroll: true,
            preserveState: true,
            only: ['highlights'],
            onSuccess: () => {
                const created = highlights.find((h) => h.position === anchor.position && h.quote === anchor.quote);

                if (created && withNote) {
                    tab = 'notebook';
                    activeId = created.id;
                }
            },
            onError: (errors) => toast.error(Object.values(errors)[0] ?? 'Could not save this highlight.'),
        });
    }

    function reveal(highlight: Highlight) {
        const span = spans.get(highlight.id);
        const range = span && index ? rangeFor(index, span) : null;
        const element = range?.startContainer.parentElement;

        element?.scrollIntoView({ block: 'center', behavior: 'smooth' });
    }

    function seek(seconds: number) {
        tracked?.seek(seconds);
        player?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
    }
</script>

<svelte:window onscroll={() => (pending = null)} />

<AppHead title={item.title} />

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
                                No transcript could be fetched for this video. You can still watch it and take notes in the Notebook,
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

    <aside class="w-full shrink-0 border-t lg:sticky lg:top-0 lg:h-[calc(100svh-4rem)] lg:w-80 lg:overflow-y-auto lg:border-t-0 lg:border-l">
        <div class="sticky top-0 z-10 flex border-b bg-background" role="tablist">
            {#each [['info', 'Info'], ['notebook', `Notebook${highlights.length ? ` (${highlights.length})` : ''}`]] as [value, label] (value)}
                <button
                    type="button"
                    role="tab"
                    aria-selected={tab === value}
                    class="flex-1 border-b-2 px-3 py-2.5 text-sm {tab === value ? 'border-primary font-medium' : 'border-transparent text-muted-foreground'}"
                    onclick={() => (tab = value as 'info' | 'notebook')}
                >
                    {label}
                </button>
            {/each}
        </div>
        <div class="p-4">
            {#if tab === 'info'}
                <InfoPanel {item} highlightCount={highlights.length} />
            {:else}
                <NotebookPanel {item} {highlights} located={new Set(spans.keys())} bind:activeId onReveal={reveal} />
            {/if}
        </div>
    </aside>
</div>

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
            <MessageSquarePlus class="size-4" /> Add note
        </Button>
    </div>
{/if}
