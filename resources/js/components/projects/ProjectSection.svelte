<script lang="ts">
    import ChevronRight from '@lucide/svelte/icons/chevron-right';
    import type { Snippet } from 'svelte';

    let { title, preview, children }: { title: string; preview?: string; children: Snippet } = $props();
</script>

<details class="group/section border-b">
    <summary class="flex min-w-0 cursor-pointer list-none items-center gap-2.5 py-3.5 [&::-webkit-details-marker]:hidden">
        <ChevronRight class="size-4 shrink-0 text-muted-foreground group-open/section:rotate-90" />
        <span class="shrink-0 text-sm font-medium">{title}</span>
        {#if preview}
            <span class="truncate text-sm text-muted-foreground group-open/section:hidden">{preview}</span>
        {/if}
    </summary>
    <div class="pb-4 pl-6.5">
        {@render children()}
    </div>
</details>
