<script lang="ts">
    import { tick } from 'svelte';

    let {
        ready,
        nudges,
        onAsk,
        onToggleNudges,
    }: {
        /** Whether the margin has an API key to answer with. */
        ready: boolean;
        nudges: boolean;
        /** Asks about the passage; an empty question asks for one nudge. */
        onAsk: (question: string) => void;
        onToggleNudges: () => void;
    } = $props();

    let open = $state(false);
    let question = $state('');
    let field = $state<HTMLInputElement | null>(null);

    async function toggle() {
        open = !open;
        question = '';
        await tick();
        field?.focus();
    }

    function submit() {
        onAsk(question.trim());
        open = false;
        question = '';
    }

    function onKeydown(event: KeyboardEvent) {
        if (event.key === 'Enter') {
            event.preventDefault();
            submit();
        } else if (event.key === 'Escape') {
            open = false;
        }
    }
</script>

<div class="sticky bottom-6 z-30 flex justify-center">
    <div class="relative flex flex-col items-center">
        {#if open}
            <div class="absolute bottom-full mb-2 flex w-105 flex-col gap-2.5 rounded-lg border bg-background p-3 shadow-[0_12px_32px_rgba(0,0,0,0.12)]">
                <input
                    bind:this={field}
                    bind:value={question}
                    onkeydown={onKeydown}
                    maxlength="1000"
                    aria-label="Ask about the passage"
                    placeholder="Ask about the selection or this paragraph…"
                    class="rounded-sm border px-2.5 py-2 text-sm outline-none focus:border-foreground/40"
                />
                <div class="flex items-center justify-between">
                    <span class="text-xs text-muted-foreground">Empty question = one nudge</span>
                    <button type="button" class="h-7 rounded-sm bg-primary px-3 text-[13px] font-medium text-primary-foreground" onclick={submit}>Ask</button>
                </div>
            </div>
        {/if}
        <div class="flex items-center gap-1 rounded-lg border bg-background py-1.5 pr-1.5 pl-3.5 text-xs text-muted-foreground shadow-[0_4px_16px_rgba(0,0,0,0.06)]">
            {#if ready}
                <span><span class="font-medium text-foreground">⌘↵</span> question what I just wrote</span>
                <span class="mx-2 h-4 w-px bg-border"></span>
                <button
                    type="button"
                    class="flex h-7 items-center gap-1.5 rounded-md border px-2.5 text-[13px] text-foreground hover:bg-muted"
                    aria-expanded={open}
                    onclick={toggle}
                >
                    <span class="size-1.5 rounded-full bg-pencil"></span>
                    Ask
                </button>
                <button type="button" class="h-7 rounded-md px-2.5 text-[13px] hover:bg-muted hover:text-foreground" aria-pressed={nudges} onclick={onToggleNudges}>
                    {nudges ? 'Nudges on' : 'Nudges off'}
                </button>
            {:else}
                <span class="py-1.5 pr-2">The margin is off. Add <span class="font-mono text-foreground">ANTHROPIC_API_KEY</span> to .env to turn it on.</span>
            {/if}
        </div>
    </div>
</div>
