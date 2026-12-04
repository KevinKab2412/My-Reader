<script lang="ts">
    import type { PassageFields } from '@/types/literature';

    let { fields = $bindable() }: { fields: PassageFields } = $props();

    const prompts: { key: keyof PassageFields; label: string; help?: string }[] = [
        { key: 'point', label: "Author’s or speaker’s point, in my words" },
        {
            key: 'context',
            label: 'Support and context',
            help: 'What reasons, evidence, examples, or conditions matter to this claim?',
        },
        {
            key: 'response',
            label: 'My response / questions',
            help: "Why did this catch my attention? What do I question, connect, or want to investigate? Keep your response distinct from the author's or speaker's claims.",
        },
    ];
</script>

<div class="flex flex-col gap-3">
    {#each prompts as { key, label, help } (key)}
        <label class="flex flex-col gap-1 text-sm">
            <span class="font-medium">{label}</span>
            {#if help}<span class="text-xs text-muted-foreground">{help}</span>{/if}
            <textarea
                rows="2"
                maxlength="20000"
                value={fields[key] ?? ''}
                oninput={(event) => (fields = { ...fields, [key]: event.currentTarget.value })}
                class="rounded-md border bg-background p-2 font-serif"
            ></textarea>
        </label>
    {/each}
</div>
