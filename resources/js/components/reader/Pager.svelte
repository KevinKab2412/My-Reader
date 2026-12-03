<script lang="ts">
    import { Link } from '@inertiajs/svelte';
    import type { SimplePaginated } from '@/types';

    let { paginator }: { paginator: SimplePaginated<unknown> } = $props();
</script>

{#if paginator.links.prev || paginator.links.next}
    <nav class="flex items-center justify-between px-4 py-3 text-sm">
        {#if paginator.links.prev}
            <Link href={paginator.links.prev} preserveScroll={false} class="text-primary hover:underline">← Newer</Link>
        {:else}
            <span></span>
        {/if}
        <span class="text-muted-foreground">Page {paginator.meta.current_page}</span>
        {#if paginator.links.next}
            <Link href={paginator.links.next} class="text-primary hover:underline">Older →</Link>
        {:else}
            <span></span>
        {/if}
    </nav>
{/if}
