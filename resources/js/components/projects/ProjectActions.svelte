<script lang="ts">
    import { Link, router } from '@inertiajs/svelte';
    import ArrowDown from '@lucide/svelte/icons/arrow-down';
    import ArrowUp from '@lucide/svelte/icons/arrow-up';
    import Trash2 from '@lucide/svelte/icons/trash-2';
    import { Button } from '@/components/ui/button';
    import InputError from '@/components/InputError.svelte';
    import { destroy, reorder, store, update } from '@/routes/projects/actions';
    import type { ProjectAction } from '@/types/projects';

    let { projectId, actions }: { projectId: number; actions: ProjectAction[] } = $props();

    let body = $state('');
    let editing = $state<number | null>(null);
    let editBody = $state('');
    let processing = $state(false);
    let error = $state<string | null>(null);

    function start() {
        if (processing) return false;

        processing = true;
        error = null;
        return true;
    }

    const options = () => ({
        only: ['actions', 'errors'],
        preserveScroll: true,
        onError: (errors: Record<string, string>) => (error = Object.values(errors)[0] ?? 'Could not save the action.'),
        onFinish: () => (processing = false),
    });

    function add(event: SubmitEvent) {
        event.preventDefault();
        if (!body.trim() || !start()) return;

        router.post(store.url(projectId), { body }, { ...options(), onSuccess: () => { body = ''; } });
    }

    function edit(event: SubmitEvent, action: ProjectAction) {
        event.preventDefault();
        if (!editBody.trim() || !start()) return;

        router.patch(update.url({ project: projectId, action: action.id }), { body: editBody }, {
            ...options(),
            onSuccess: () => { editing = null; },
        });
    }

    function toggle(action: ProjectAction, input: HTMLInputElement) {
        if (!start()) return;

        const requestOptions = options();
        router.patch(update.url({ project: projectId, action: action.id }), { done: input.checked }, {
            ...requestOptions,
            onError: (errors) => {
                input.checked = action.done;
                requestOptions.onError(errors);
            },
        });
    }

    function move(index: number, offset: number) {
        const target = index + offset;
        if (target < 0 || target >= actions.length || !start()) return;

        const order = actions.map((action) => action.id);
        [order[index], order[target]] = [order[target], order[index]];
        router.patch(reorder.url(projectId), { action_ids: order }, options());
    }

    function remove(action: ProjectAction) {
        if (!start()) return;

        router.delete(destroy.url({ project: projectId, action: action.id }), options());
    }
</script>

<div class="flex flex-col gap-2">
    <p class="text-sm text-muted-foreground">Put actions in the order they can be done. Dates are optional; no automation is required.</p>

    {#if actions.length}
        <ul class="divide-y">
            {#each actions as action, index (action.id)}
                <li class="flex flex-col gap-1.5 py-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <input
                            type="checkbox"
                            class="size-4 accent-primary"
                            aria-label={action.body}
                            checked={action.done}
                            disabled={processing}
                            onchange={(event) => toggle(action, event.currentTarget)}
                        />
                        {#if editing === action.id}
                            <form class="flex min-w-36 flex-1 flex-wrap gap-2" onsubmit={(event) => edit(event, action)}>
                                <input aria-label="Edit action" class="min-w-32 flex-1 rounded-md border bg-background px-2 py-1.5 text-sm" bind:value={editBody} maxlength={5000} required />
                                <Button type="submit" size="sm" disabled={processing}>Save</Button>
                                <button type="button" class="text-xs text-muted-foreground hover:text-foreground" onclick={() => (editing = null)}>Cancel</button>
                            </form>
                        {:else}
                            <button
                                type="button"
                                title="Edit action"
                                class="min-w-0 flex-1 text-left text-sm wrap-anywhere {action.done ? 'line-through text-muted-foreground' : 'hover:underline'}"
                                onclick={() => { editBody = action.body; editing = action.id; }}
                            >{action.body}</button>
                            <div class="flex shrink-0 items-center gap-1 text-muted-foreground">
                                <button type="button" class="rounded p-1 hover:text-foreground disabled:opacity-30" aria-label={`Move ${action.body} up`} disabled={processing || index === 0} onclick={() => move(index, -1)}><ArrowUp class="size-4" /></button>
                                <button type="button" class="rounded p-1 hover:text-foreground disabled:opacity-30" aria-label={`Move ${action.body} down`} disabled={processing || index === actions.length - 1} onclick={() => move(index, 1)}><ArrowDown class="size-4" /></button>
                                <button type="button" class="rounded p-1 hover:text-destructive" aria-label={`Remove ${action.body}`} disabled={processing} onclick={() => remove(action)}><Trash2 class="size-4" /></button>
                            </div>
                        {/if}
                    </div>
                    {#if action.capture}
                        <details class="ml-6 text-xs text-muted-foreground">
                            <summary class="cursor-pointer hover:text-foreground">Original capture</summary>
                            <blockquote class="border-l pl-2 whitespace-pre-wrap">{action.capture.body}</blockquote>
                            {#if action.capture.source}
                                <Link href={action.capture.source.href} class="underline">{action.capture.source.title}</Link>
                            {/if}
                        </details>
                    {/if}
                </li>
            {/each}
        </ul>
    {/if}

    <form class="flex items-start gap-2" onsubmit={add}>
        <input aria-label="New action" placeholder="Next action" class="min-w-0 flex-1 rounded-md border bg-background px-3 py-2 text-sm" bind:value={body} maxlength={5000} required />
        <Button type="submit" size="sm" disabled={processing || !body.trim()}>Add action</Button>
    </form>
    <InputError message={error ?? undefined} />
</div>
