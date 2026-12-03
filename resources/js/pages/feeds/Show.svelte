<script lang="ts">
    import { router, setLayoutProps } from '@inertiajs/svelte';
    import Archive from '@lucide/svelte/icons/archive';
    import ExternalLink from '@lucide/svelte/icons/external-link';
    import RefreshCw from '@lucide/svelte/icons/refresh-cw';
    import Star from '@lucide/svelte/icons/star';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import AppHead from '@/components/AppHead.svelte';
    import ItemRow from '@/components/reader/ItemRow.svelte';
    import Pager from '@/components/reader/Pager.svelte';
    import { Button } from '@/components/ui/button';
    import { formatDate } from '@/lib/format';
    import { destroy, index, refresh, show } from '@/routes/feeds';
    import { action as itemsAction } from '@/routes/feeds/items';
    import type { Feed, ItemSummary, SimplePaginated } from '@/types';

    let { feed, items }: { feed: Feed; items: SimplePaginated<ItemSummary> } = $props();

    $effect(() => {
        setLayoutProps({
            breadcrumbs: [
                { title: 'Manage feeds', href: index() },
                { title: feed.title, href: show(feed.id) },
            ],
        });
    });

    let selected = $state<Record<number, boolean>>({});
    let busy = $state(false);

    const selectedIds = $derived(items.data.filter((item) => selected[item.id]).map((item) => item.id));
    const allSelected = $derived(items.data.length > 0 && selectedIds.length === items.data.length);
    const total = $derived(feed.unprocessed_count ?? items.data.length);

    function toggleAll() {
        const value = !allSelected;
        selected = Object.fromEntries(items.data.map((item) => [item.id, value]));
    }

    function run(action: 'keep' | 'archive' | 'delete', scope: 'all' | 'selected') {
        const count = scope === 'all' ? total : selectedIds.length;
        const verb = { keep: 'Keep', archive: 'Archive', delete: 'Delete' }[action];

        if (scope === 'all' && !confirm(`${verb} all ${count} current items from ${feed.title}?`)) {
            return;
        }

        router.post(
            itemsAction.url(feed.id),
            { action, scope, ids: scope === 'selected' ? selectedIds : [] },
            {
                preserveScroll: true,
                onStart: () => (busy = true),
                onFinish: () => (busy = false),
                onSuccess: () => (selected = {}),
            },
        );
    }

    function unsubscribe() {
        if (confirm(`Unsubscribe from ${feed.title}? Its unprocessed items will be removed; anything you kept stays in your library.`)) {
            router.delete(destroy.url(feed.id));
        }
    }
</script>

<AppHead title={feed.title} />

<div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4 md:p-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="truncate text-xl font-semibold">{feed.title}</h1>
            <p class="text-sm text-muted-foreground">
                {total} current {total === 1 ? 'item' : 'items'} · checked {formatDate(feed.last_fetched_at) || 'never'}
                {#if feed.site_url}
                    · <a href={feed.site_url} target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 hover:underline">site <ExternalLink class="size-3" /></a>
                {/if}
            </p>
            {#if feed.last_error}
                <p class="text-sm text-destructive">{feed.last_error}</p>
            {/if}
        </div>
        <div class="flex gap-2">
            <Button variant="outline" size="sm" onclick={() => router.post(refresh.url(feed.id), {}, { preserveScroll: true })}>
                <RefreshCw class="size-4" /> Refresh
            </Button>
            <Button variant="ghost" size="sm" class="text-destructive" onclick={unsubscribe}>Unsubscribe</Button>
        </div>
    </div>

    <section class="rounded-xl border">
        <div class="sticky top-0 z-10 flex flex-wrap items-center gap-2 border-b bg-background/95 px-4 py-2 backdrop-blur">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" class="size-4 accent-primary" checked={allSelected} onchange={toggleAll} disabled={items.data.length === 0} />
                {selectedIds.length > 0 ? `${selectedIds.length} selected` : 'Select'}
            </label>
            <div class="ml-auto flex flex-wrap gap-2">
                {#if selectedIds.length > 0}
                    <Button size="sm" variant="outline" disabled={busy} onclick={() => run('keep', 'selected')}><Star class="size-4" /> Keep</Button>
                    <Button size="sm" variant="outline" disabled={busy} onclick={() => run('archive', 'selected')}><Archive class="size-4" /> Archive</Button>
                    <Button size="sm" variant="outline" disabled={busy} class="text-destructive" onclick={() => run('delete', 'selected')}><Trash2 class="size-4" /> Delete</Button>
                {:else}
                    <Button size="sm" variant="outline" disabled={busy || total === 0} onclick={() => run('archive', 'all')}><Archive class="size-4" /> Archive all</Button>
                    <Button size="sm" variant="outline" disabled={busy || total === 0} class="text-destructive" onclick={() => run('delete', 'all')}><Trash2 class="size-4" /> Delete all</Button>
                {/if}
            </div>
        </div>

        {#each items.data as item (item.id)}
            <ItemRow
                {item}
                mode="feed"
                selectable
                selected={selected[item.id] ?? false}
                onSelectedChange={(value) => (selected[item.id] = value)}
            />
        {:else}
            <p class="px-4 py-10 text-center text-sm text-muted-foreground">No current items in this feed.</p>
        {/each}

        <Pager paginator={items} />
    </section>
</div>
