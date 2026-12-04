<script lang="ts">
    import type { Snippet } from 'svelte';

    let { title, class: className = '', children }: { title: string; class?: string; children?: Snippet } = $props();
</script>

<span class="inline-flex max-w-full items-center gap-1.5 rounded-full py-0.5 pr-2 pl-1.5 text-xs text-muted-foreground {className}">
    <span class="h-3 w-0.75 shrink-0 rounded-[2px] bg-yellow-400"></span>
    <span class="truncate">{title}</span>
    {@render children?.()}
</span>
