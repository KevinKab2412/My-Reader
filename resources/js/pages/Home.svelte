<script module lang="ts">
    import { dashboard } from '@/routes';

    export const layout = {
        breadcrumbs: [{ title: 'Home', href: dashboard() }],
    };
</script>

<script lang="ts">
    import { Link, usePoll } from '@inertiajs/svelte';
    import AppHead from '@/components/AppHead.svelte';
    import Bookmarklet from '@/components/reader/Bookmarklet.svelte';
    import ClipForm from '@/components/reader/ClipForm.svelte';
    import ItemRow from '@/components/reader/ItemRow.svelte';
    import { library } from '@/routes';
    import type { ItemSummary } from '@/types';

    let { items, bookmarklet }: { items: ItemSummary[]; bookmarklet: string } = $props();

    const poll = usePoll(2000, { only: ['items'] }, { autoStart: false });
    const hasPending = $derived(items.some((item) => item.fetch_status === 'pending'));

    $effect(() => {
        if (hasPending) {
            poll.start();
        } else {
            poll.stop();
        }
    });
</script>

<AppHead title="Home" />

<div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
    <section class="flex flex-col gap-3">
        <h1 class="text-xl font-semibold">Save something to read</h1>
        <ClipForm />
        <Bookmarklet saveUrl={bookmarklet} />
    </section>

    <section class="rounded-xl border">
        <header class="flex items-center justify-between border-b px-4 py-3">
            <h2 class="font-medium">Latest in your library</h2>
            <Link href={library.url()} class="text-sm text-primary hover:underline">Open library</Link>
        </header>
        {#each items as item (item.id)}
            <ItemRow {item} />
        {:else}
            <p class="px-4 py-10 text-center text-sm text-muted-foreground">
                Nothing here yet. Paste a link above to save your first article or video.
            </p>
        {/each}
    </section>
</div>
