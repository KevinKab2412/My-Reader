<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import Archive from '@lucide/svelte/icons/archive';
    import Clock from '@lucide/svelte/icons/clock';
    import Inbox from '@lucide/svelte/icons/inbox';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import { Button } from '@/components/ui/button';
    import { formatDate, readingTime } from '@/lib/format';
    import { show as showFeed } from '@/routes/feeds';
    import { destroy, update } from '@/routes/items';
    import type { Item, ItemLocation } from '@/types';

    let { item, highlightCount }: { item: Item; highlightCount: number } = $props();

    const locations: { value: ItemLocation; label: string; icon: typeof Inbox }[] = [
        { value: 'inbox', label: 'Inbox', icon: Inbox },
        { value: 'later', label: 'Later', icon: Clock },
        { value: 'archive', label: 'Archive', icon: Archive },
    ];

    const rows = $derived(
        [
            ['Type', item.kind === 'video' ? 'Video' : 'Article'],
            ['Source', item.source],
            ['Author', item.author],
            ['Published', item.published_at ? new Date(item.published_at).toLocaleDateString() : null],
            ['Saved', formatDate(item.saved_at)],
            ['Length', item.kind === 'article' ? [item.word_count ? `${item.word_count.toLocaleString()} words` : null, readingTime(item.word_count)].filter(Boolean).join(' · ') : null],
            ['Highlights', String(highlightCount)],
        ].filter(([, value]) => value) as [string, string][],
    );

    function move(location: ItemLocation) {
        router.patch(update.url(item.id), { location }, { preserveScroll: true });
    }

    function remove() {
        if (confirm('Delete this item and its highlights?')) {
            router.delete(destroy.url(item.id, { query: { leave: 1 } }));
        }
    }
</script>

<div class="flex flex-col gap-5 text-sm">
    <div class="flex flex-col gap-2">
        <p class="text-xs font-medium tracking-wide text-muted-foreground uppercase">Location</p>
        <div class="grid grid-cols-3 gap-1">
            {#each locations as location (location.value)}
                <Button
                    size="sm"
                    variant={item.location === location.value ? 'default' : 'outline'}
                    onclick={() => move(location.value)}
                >
                    <location.icon class="size-3.5" />
                    {location.label}
                </Button>
            {/each}
        </div>
        {#if item.location === 'feed'}
            <p class="text-xs text-muted-foreground">In your Feed inbox. Pick a location to keep it.</p>
        {/if}
    </div>

    <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-2">
        {#each rows as [label, value] (label)}
            <dt class="text-muted-foreground">{label}</dt>
            <dd class="min-w-0 truncate">{value}</dd>
        {/each}
        {#if item.feed}
            <dt class="text-muted-foreground">Feed</dt>
            <dd class="min-w-0 truncate"><Link href={showFeed.url(item.feed.id)} class="text-primary hover:underline">{item.feed.title}</Link></dd>
        {/if}
        <dt class="text-muted-foreground">URL</dt>
        <dd class="min-w-0 truncate">
            <a href={item.url} target="_blank" rel="noopener noreferrer" class="text-primary hover:underline">{item.url}</a>
        </dd>
    </dl>

    <Button variant="ghost" size="sm" class="self-start text-destructive" onclick={remove}>
        <Trash2 class="size-4" /> Delete item
    </Button>
</div>
