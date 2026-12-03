<script module lang="ts">
    import { feed } from '@/routes';

    export const layout = {
        breadcrumbs: [{ title: 'Feed', href: feed() }],
    };
</script>

<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import ItemRow from '@/components/reader/ItemRow.svelte';
    import Pager from '@/components/reader/Pager.svelte';
    import { index as manageFeeds } from '@/routes/feeds';
    import type { ItemSummary, SimplePaginated } from '@/types';

    let { items, hasFeeds }: { items: SimplePaginated<ItemSummary>; hasFeeds: boolean } = $props();
</script>

<AppHead title="Feed" />

<div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4 md:p-6">
    <div class="flex items-end justify-between gap-4">
        <div>
            <h1 class="text-xl font-semibold">Feed</h1>
            <p class="text-sm text-muted-foreground">
                New items from the feeds you follow. Keep one to move it to Later, or archive or delete it.
            </p>
        </div>
        <Link href={manageFeeds.url()} class="shrink-0 text-sm text-primary hover:underline">Manage feeds</Link>
    </div>

    <section class="rounded-xl border">
        {#each items.data as item (item.id)}
            <ItemRow {item} mode="feed" />
        {:else}
            <p class="px-4 py-10 text-center text-sm text-muted-foreground">
                {#if hasFeeds}
                    You're all caught up.
                {:else}
                    You don't follow any feeds yet. <Link href={manageFeeds.url()} class="text-primary hover:underline">Add one</Link>.
                {/if}
            </p>
        {/each}

        <Pager paginator={items} />
    </section>
</div>
