<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import Archive from '@lucide/svelte/icons/archive';
    import Clock from '@lucide/svelte/icons/clock';
    import FileText from '@lucide/svelte/icons/file-text';
    import Inbox from '@lucide/svelte/icons/inbox';
    import LoaderCircle from '@lucide/svelte/icons/loader-circle';
    import Play from '@lucide/svelte/icons/play';
    import Star from '@lucide/svelte/icons/star';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import { formatDate, readingTime } from '@/lib/format';
    import { show, update, destroy } from '@/routes/items';
    import type { ItemLocation, ItemSummary } from '@/types';

    let {
        item,
        mode = 'library',
        selectable = false,
        selected = false,
        onSelectedChange,
    }: {
        item: ItemSummary;
        mode?: 'library' | 'feed';
        selectable?: boolean;
        selected?: boolean;
        onSelectedChange?: (selected: boolean) => void;
    } = $props();

    function move(location: ItemLocation) {
        router.patch(update.url(item.id), { location }, { preserveScroll: true });
    }

    function remove() {
        router.delete(destroy.url(item.id), { preserveScroll: true });
    }

    const actions = $derived(
        mode === 'feed'
            ? [
                  { label: 'Keep (move to Later)', icon: Star, run: () => move('later') },
                  { label: 'Archive', icon: Archive, run: () => move('archive') },
                  { label: 'Delete', icon: Trash2, run: remove },
              ]
            : [
                  { label: 'Move to Inbox', icon: Inbox, run: () => move('inbox'), hidden: item.location === 'inbox' },
                  { label: 'Move to Later', icon: Clock, run: () => move('later'), hidden: item.location === 'later' },
                  { label: 'Archive', icon: Archive, run: () => move('archive'), hidden: item.location === 'archive' },
                  { label: 'Delete', icon: Trash2, run: remove },
              ].filter((action) => !action.hidden),
    );

    const meta = $derived(
        [item.source, formatDate(item.published_at ?? item.saved_at), item.kind === 'article' ? readingTime(item.word_count) : null]
            .filter(Boolean)
            .join(' · '),
    );
</script>

<div
    class="group relative flex items-start gap-3 border-b border-sidebar-border/60 px-4 py-3 transition-colors hover:bg-accent/50 {selected ? 'bg-accent/60' : ''}"
    data-testid="item-row"
>
    {#if selectable}
        <input
            type="checkbox"
            class="mt-6 size-4 shrink-0 accent-primary"
            aria-label={`Select ${item.title}`}
            checked={selected}
            onchange={(event) =>
                onSelectedChange?.(event.currentTarget.checked)}
        />
    {/if}

    <Link href={show.url(item.id)} class="flex min-w-0 flex-1 items-start gap-4">
        <div
            class="relative flex h-16 w-24 shrink-0 items-center justify-center overflow-hidden rounded-md bg-muted text-muted-foreground"
        >
            {#if item.thumbnail_url}
                <img src={item.thumbnail_url} alt="" loading="lazy" referrerpolicy="no-referrer" class="size-full object-cover" />
            {:else}
                <FileText class="size-6" />
            {/if}
            {#if item.kind === 'video'}
                <span class="absolute right-1 bottom-1 rounded bg-black/70 p-0.5 text-white"><Play class="size-3" /></span>
            {/if}
        </div>

        <div class="min-w-0 flex-1">
            <h3 class="flex items-center gap-2 truncate font-medium leading-snug">
                {#if item.fetch_status === 'pending'}
                    <LoaderCircle class="size-3.5 shrink-0 animate-spin text-muted-foreground" />
                {/if}
                <span class="truncate">{item.title}</span>
            </h3>
            {#if item.fetch_status === 'failed'}
                <p class="mt-0.5 line-clamp-1 text-sm text-destructive">{item.fetch_error ?? 'Could not fetch this page.'}</p>
            {:else if item.excerpt}
                <p class="mt-0.5 line-clamp-2 text-sm text-muted-foreground">{item.excerpt}</p>
            {/if}
            <p class="mt-1 truncate text-xs text-muted-foreground">{meta}</p>
        </div>
    </Link>

    <div
        class="absolute top-2 right-3 flex gap-1 rounded-md border bg-background p-0.5 opacity-0 shadow-sm transition-opacity group-hover:opacity-100 focus-within:opacity-100"
    >
        {#each actions as action (action.label)}
            <button
                type="button"
                class="rounded p-1.5 text-muted-foreground hover:bg-accent hover:text-foreground"
                title={action.label}
                aria-label={action.label}
                onclick={action.run}
            >
                <action.icon class="size-4" />
            </button>
        {/each}
    </div>
</div>
