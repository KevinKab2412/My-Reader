<script lang="ts">
    import { Form } from '@inertiajs/svelte';
    import Plus from '@lucide/svelte/icons/plus';
    import InputError from '@/components/InputError.svelte';
    import { Button } from '@/components/ui/button';
    import { Input } from '@/components/ui/input';
    import { store } from '@/routes/items';
</script>

<Form {...store.form()} resetOnSuccess options={{ preserveScroll: true }} class="w-full">
    {#snippet children({ errors, processing })}
        <div class="flex gap-2">
            <Input
                name="url"
                type="text"
                inputmode="url"
                placeholder="Paste a link to an article, blog post, YouTube video or channel…"
                aria-label="URL to save"
                autocomplete="off"
                required
            />
            <Button type="submit" disabled={processing}>
                <Plus class="size-4" /> Save
            </Button>
        </div>
        <InputError message={errors.url} class="mt-1" />
    {/snippet}
</Form>
