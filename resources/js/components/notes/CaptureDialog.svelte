<script lang="ts">
    import { router, page } from '@inertiajs/svelte';
    import { tick } from 'svelte';
    import SourceChip from '@/components/notes/SourceChip.svelte';
    import { capture } from '@/lib/capture.svelte';
    import { store } from '@/routes/notes/fleeting';

    /** The item being read, when capturing from an item page. */
    const reading = $derived.by(() => {
        const item = page.props.item as { id?: number; title?: string } | undefined;

        return item?.id ? { id: item.id, title: item.title ?? 'This item' } : null;
    });

    let body = $state('');
    let attach = $state(true);
    let processing = $state(false);
    let error = $state<string | null>(null);
    let field = $state<HTMLTextAreaElement | null>(null);

    $effect(() => {
        if (capture.open) {
            attach = true;
            error = null;
            void tick().then(() => field?.focus());
        }
    });

    function keep() {
        if (!body.trim() || processing) {
            return;
        }

        router.post(
            store.url(),
            { body, item_id: attach && reading ? reading.id : null },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => (processing = true),
                onFinish: () => (processing = false),
                onSuccess: () => {
                    body = '';
                    capture.open = false;
                },
                onError: (errors) => (error = errors.body ?? errors.item_id ?? 'Could not keep this.'),
            },
        );
    }

    function onkeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            keep();
        }
    }
</script>

<svelte:window
    onkeydown={(event) => {
        if (event.key.toLowerCase() === 'k' && event.shiftKey && (event.metaKey || event.ctrlKey)) {
            event.preventDefault();
            capture.open = true;
        } else if (event.key === 'Escape' && capture.open) {
            capture.open = false;
        }
    }}
/>

{#if capture.open}
    <div class="fixed inset-0 z-50 flex items-start justify-center px-4 pt-[150px]">
        <button type="button" class="fixed inset-0 bg-neutral-950/30" aria-label="Close" onclick={() => (capture.open = false)}></button>
        <div
            class="relative z-10 flex w-full max-w-[560px] flex-col rounded-xl border bg-background shadow-[0_24px_64px_rgba(0,0,0,0.18)]"
            role="dialog"
            aria-modal="true"
            aria-labelledby="capture-title"
        >
            <div class="flex items-center justify-between px-4.5 pt-3.5">
                <h2 id="capture-title" class="text-[13px] leading-4 font-semibold">Capture</h2>
                <span class="text-xs text-muted-foreground">Goes to your Inbox</span>
            </div>
            <textarea
                bind:this={field}
                bind:value={body}
                {onkeydown}
                aria-label="Capture a thought"
                aria-describedby="capture-help"
                placeholder="Jot it down before it goes…"
                class="min-h-33 w-full resize-none bg-transparent px-4.5 pt-3.5 pb-4.5 font-serif text-lg leading-7.5 outline-none placeholder:text-neutral-400"
            ></textarea>
            {#if error}
                <p class="px-4.5 pb-2 text-sm text-destructive">{error}</p>
            {/if}
            <p id="capture-help" class="px-4.5 pb-2 text-xs text-muted-foreground">Capture quickly. No need to explain, connect, or polish yet.</p>
            <div class="flex items-center justify-between gap-3 rounded-b-xl border-t bg-sidebar py-2.5 pr-3 pl-4.5">
                <div class="min-w-0">
                    {#if reading && attach}
                        <SourceChip title={reading.title} class="border bg-background py-0.75">
                            <button type="button" class="text-neutral-400 hover:text-foreground" aria-label="Don't attach this item" onclick={() => (attach = false)}>×</button>
                        </SourceChip>
                    {/if}
                </div>
                <div class="flex shrink-0 items-center gap-2.5">
                    <span class="text-xs text-muted-foreground">Esc</span>
                    <button
                        type="button"
                        class="flex h-7.5 items-center gap-2 rounded-md bg-primary px-3 text-[13px] font-medium text-primary-foreground disabled:opacity-50"
                        disabled={!body.trim() || processing}
                        onclick={keep}
                    >
                        Keep <span class="text-xs opacity-65">⌘↵</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
{/if}
