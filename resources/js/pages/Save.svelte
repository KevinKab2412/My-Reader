<script lang="ts">
    import { router } from '@inertiajs/svelte';
    import CircleCheck from '@lucide/svelte/icons/circle-check';
    import LoaderCircle from '@lucide/svelte/icons/loader-circle';
    import { onMount } from 'svelte';
    import AppHead from '@/components/AppHead.svelte';
    import { show, store } from '@/routes/items';
    import type { ItemSummary } from '@/types';

    let {
        url,
        title,
        saved,
        autoSave,
    }: { url: string; title: string | null; saved: ItemSummary | null; autoSave: boolean } = $props();

    let error = $state<string | null>(null);
    let saving = $state(false);

    function save() {
        saving = true;
        router.post(
            store.url(),
            { url, title, from_bookmarklet: true },
            {
                onError: (errors) => (error = errors.url ?? 'Could not save this page.'),
                onFinish: () => (saving = false),
            },
        );
    }

    onMount(() => {
        if (saved) {
            const timer = setTimeout(() => window.close(), 1500);

            return () => clearTimeout(timer);
        }

        if (!url) {
            error = 'Nothing to save: open this from the bookmarklet on the page you want to keep.';

            return;
        }

        if (autoSave) {
            save();
        }
    });
</script>

<AppHead title={saved ? 'Saved' : 'Saving…'} />

<main class="flex min-h-screen flex-col items-center justify-center gap-3 p-6 text-center">
    {#if error}
        <p class="text-sm text-destructive">{error}</p>
    {:else if saved}
        <CircleCheck class="size-8 text-green-600" />
        <p class="font-medium">Saved to My Reader</p>
        <p class="line-clamp-2 text-sm text-muted-foreground">{saved.title}</p>
        <a href={show.url(saved.id)} target="_blank" rel="noopener" class="text-sm text-primary hover:underline">Open it</a>
    {:else if !autoSave && !saving}
        <p class="font-medium">Save this page to My Reader?</p>
        <p class="line-clamp-2 text-sm text-muted-foreground">{title || url}</p>
        <button
            type="button"
            class="rounded-md bg-primary px-4 py-1.5 text-sm font-medium text-primary-foreground"
            onclick={save}
        >
            Save
        </button>
    {:else}
        <LoaderCircle class="size-8 animate-spin text-muted-foreground" />
        <p class="font-medium">Saving…</p>
        <p class="line-clamp-2 text-sm text-muted-foreground">{title || url}</p>
    {/if}
</main>
