<script module lang="ts">
    import { index } from '@/routes/feeds';

    export const layout = {
        breadcrumbs: [{ title: 'Manage feeds', href: index() }],
    };
</script>

<script lang="ts">
    import { Form, Link } from '@inertiajs/svelte';
    import RefreshCw from '@lucide/svelte/icons/refresh-cw';
    import Rss from '@lucide/svelte/icons/rss';
    import Youtube from '@lucide/svelte/icons/circle-play';
    import AppHead from '@/components/AppHead.svelte';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { formatDate } from '@/lib/format';
    import { refreshAll, show, store } from '@/routes/feeds';
    import type { Feed } from '@/types';

    let { feeds }: { feeds: Feed[] } = $props();
</script>

<AppHead title="Manage feeds" />

<div class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4 md:p-6">
    <section class="flex flex-col gap-3">
        <h1 class="text-xl font-semibold">Manage feeds</h1>
        <Form {...store.form()} resetOnSuccess>
            {#snippet children({ errors, processing })}
                <div class="flex gap-2">
                    <Input
                        name="url"
                        type="text"
                        placeholder="A feed, a website, or a YouTube channel, @handle or video link"
                        aria-label="Feed address"
                        autocomplete="off"
                        required
                    />
                    <Button type="submit" disabled={processing}>{processing ? 'Finding feed…' : 'Subscribe'}</Button>
                </div>
                <InputError message={errors.url} class="mt-1" />
            {/snippet}
        </Form>
    </section>

    <section class="rounded-xl border">
        <header class="flex flex-wrap items-center justify-between gap-2 border-b px-4 py-3">
            <h2 class="font-medium">Feeds you follow</h2>
            {#if feeds.length > 0}
                <Form {...refreshAll.form()} options={{ preserveScroll: true }}>
                    {#snippet children({ processing })}
                        <Button type="submit" variant="outline" size="sm" disabled={processing}>
                            <RefreshCw class={processing ? 'motion-safe:animate-spin' : ''} />
                            {processing ? 'Refreshing…' : 'Refresh all'}
                        </Button>
                    {/snippet}
                </Form>
            {/if}
        </header>
        {#each feeds as feed (feed.id)}
            <Link href={show.url(feed.id)} class="flex items-center gap-3 border-b border-sidebar-border/60 px-4 py-3 hover:bg-accent/50">
                {#if feed.is_youtube}
                    <Youtube class="size-4 shrink-0 text-red-600" />
                {:else}
                    <Rss class="size-4 shrink-0 text-orange-500" />
                {/if}
                <div class="min-w-0 flex-1">
                    <p class="truncate font-medium">{feed.title}</p>
                    <p class="truncate text-xs text-muted-foreground">
                        {#if feed.last_error}
                            <span class="text-destructive">{feed.last_error}</span>
                        {:else}
                            Checked {formatDate(feed.last_fetched_at) || 'never'}
                        {/if}
                    </p>
                </div>
                <span class="text-sm tabular-nums text-muted-foreground">{feed.library_count ?? 0} in library</span>
            </Link>
        {:else}
            <p class="px-4 py-10 text-center text-sm text-muted-foreground">
                Paste a blog, a news site, or a YouTube channel above to follow it.
            </p>
        {/each}
    </section>
</div>
