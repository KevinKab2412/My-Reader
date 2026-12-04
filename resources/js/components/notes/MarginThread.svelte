<script lang="ts">
    import { tick } from 'svelte';
    import type { MarginCard } from '@/lib/margin';

    let {
        card,
        onReply,
        onResolve,
        onKeepWriting,
    }: {
        card: MarginCard;
        onReply: (threadId: number, body: string) => Promise<boolean>;
        onResolve: (threadId: number) => void;
        onKeepWriting: () => void;
    } = $props();

    const labels = { question: 'Margin · question', ask: 'Margin', nudge: 'Margin · nudge' };

    let replying = $state(false);
    let sending = $state(false);
    let body = $state('');
    let field = $state<HTMLTextAreaElement | null>(null);

    async function startReply() {
        replying = true;
        await tick();
        field?.focus();
    }

    async function send() {
        if (!('thread' in card) || !body.trim() || sending) {
            return;
        }

        sending = true;

        if (await onReply(card.thread.id, body.trim())) {
            body = '';
            replying = false;
        }

        sending = false;
    }

    function onKeydown(event: KeyboardEvent) {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            void send();
        } else if (event.key === 'Escape') {
            replying = false;
            onKeepWriting();
        }
    }
</script>

{#if 'pending' in card}
    <div class="my-3 flex items-center gap-2.5 rounded-r-md border-l-[3px] border-pencil bg-pencil-soft px-3.5 py-2.5 font-sans" role="status">
        <span class="flex gap-1.5" aria-hidden="true">
            <span class="size-1.5 animate-pulse rounded-full bg-pencil"></span>
            <span class="size-1.5 animate-pulse rounded-full bg-pencil/50 [animation-delay:150ms]"></span>
            <span class="size-1.5 animate-pulse rounded-full bg-pencil/25 [animation-delay:300ms]"></span>
        </span>
        <span class="flex-1 text-sm text-pencil">{card.pending === 'ask' ? 'Thinking about your question…' : 'Reading the passage…'}</span>
        <button type="button" class="text-xs text-muted-foreground hover:text-foreground" onclick={onKeepWriting}>Keep writing</button>
    </div>
{:else}
    {@const thread = card.thread}
    <div
        class="my-3 flex flex-col gap-2 rounded-r-md border-l-[3px] bg-pencil-soft px-4 py-3 font-sans {thread.kind === 'nudge'
            ? 'border-pencil/40'
            : 'border-pencil'}"
    >
        <div class="flex items-center justify-between gap-3">
            <span class="text-[11px] leading-3.5 font-semibold tracking-[0.08em] text-pencil uppercase">{labels[thread.kind]}</span>
            <span class="flex items-center gap-1 text-xs text-muted-foreground">
                {#if thread.kind !== 'nudge'}
                    <button type="button" class="hover:text-foreground" onclick={startReply}>Reply</button>
                    <span aria-hidden="true">·</span>
                {/if}
                <button type="button" class="hover:text-foreground" onclick={() => onResolve(thread.id)}>
                    {thread.kind === 'nudge' ? 'Dismiss' : 'Resolve'}
                </button>
            </span>
        </div>
        {#each thread.messages as message (message.id)}
            {#if message.role === 'assistant'}
                <p class="font-serif text-base leading-6.5 whitespace-pre-line text-neutral-800 dark:text-neutral-200">{message.content}</p>
            {:else}
                <p class="self-end rounded-md bg-background/80 px-3 py-1.5 text-sm leading-5 whitespace-pre-line text-foreground">{message.content}</p>
            {/if}
        {/each}
        {#if thread.kind === 'nudge'}
            <button type="button" class="self-start text-xs text-pencil hover:underline" onclick={startReply}>Answer it</button>
        {/if}
        {#if replying}
            <textarea
                bind:this={field}
                bind:value={body}
                onkeydown={onKeydown}
                rows="2"
                maxlength="1000"
                disabled={sending}
                aria-label="Reply to the margin"
                placeholder={sending ? 'Reading your reply…' : 'Reply… ↵ to send, esc to keep writing'}
                class="resize-none rounded-sm border border-pencil/20 bg-background px-2.5 py-2 text-sm leading-5 outline-none focus:border-pencil disabled:opacity-60"
            ></textarea>
        {/if}
    </div>
{/if}
