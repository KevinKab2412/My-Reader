<script module lang="ts">
    import { library } from '@/routes';

    export const layout = {
        breadcrumbs: [{ title: 'Library', href: library() }],
    };
</script>

<script lang="ts">
    import { Link, usePoll } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import ClipForm from '@/components/reader/ClipForm.svelte';
    import ItemRow from '@/components/reader/ItemRow.svelte';
    import Pager from '@/components/reader/Pager.svelte';
    import type { ItemKind, ItemLocation, ItemSummary, SimplePaginated } from '@/types';

    let {
        items,
        location,
        kind,
        counts,
    }: {
        items: SimplePaginated<ItemSummary>;
        location: ItemLocation;
        kind: ItemKind | null;
        counts: Partial<Record<ItemLocation, number>>;
    } = $props();

    const tabs: { value: ItemLocation; label: string }[] = [
        { value: 'library', label: 'Library' },
        { value: 'archive', label: 'Archive' },
    ];

    const heading = $derived(kind === 'article' ? 'Articles' : kind === 'video' ? 'Videos' : 'Library');

    const poll = usePoll(2000, { only: ['items'] }, { autoStart: false });
    const hasPending = $derived(items.data.some((item) => item.fetch_status === 'pending'));

    $effect(() => {
        if (hasPending) {
            poll.start();
        } else {
            poll.stop();
        }
    });
</script>

<AppHead title={heading} />

<div class="mx-auto flex w-full max-w-4xl flex-col gap-4 p-4 md:p-6">
    <div class="flex flex-col gap-3">
        <h1 class="text-xl font-semibold">{heading}</h1>
        <ClipForm />
    </div>

    <section class="rounded-xl border">
        <nav class="flex gap-1 border-b px-2" aria-label="Library location">
            {#each tabs as tab (tab.value)}
                <Link
                    href={library.url({ query: { location: tab.value, ...(kind ? { kind } : {}) } })}
                    class="-mb-px border-b-2 px-3 py-2.5 text-sm {location === tab.value
                        ? 'border-primary font-medium text-foreground'
                        : 'border-transparent text-muted-foreground hover:text-foreground'}"
                >
                    {tab.label}
                    <span class="ml-1 text-xs tabular-nums text-muted-foreground">{counts[tab.value] ?? 0}</span>
                </Link>
            {/each}
        </nav>

        {#each items.data as item (item.id)}
            <ItemRow {item} />
        {:else}
            <p class="px-4 py-10 text-center text-sm text-muted-foreground">
                {location === 'archive' ? 'Nothing archived yet.' : 'Nothing here yet. Save a link above, or follow a feed.'}
            </p>
        {/each}

        <Pager paginator={items} />
    </section>
</div>
