<script lang="ts">
    let { teacher = false }: { teacher?: boolean } = $props();
</script>

<details class="rounded-md border p-3 text-sm">
    <summary class="cursor-pointer font-medium">{teacher ? 'Read as a teacher' : 'Highlights · processing questions'}</summary>
    <div class="mt-3 flex flex-col gap-3 text-muted-foreground">
        {#if teacher}
            <ul class="list-disc space-y-1 pl-5">
                <li>What am I trying to help a beginner understand?</li>
                <li>What few points must they take away, and which passages or moments contain them?</li>
                <li>Which words or concepts would I need to define?</li>
                <li>Where would a beginner get confused, and how could I break it down or give an example?</li>
                <li>Can I explain the idea clearly without looking back at the text or recording?</li>
            </ul>
        {:else}
            <div class="flex flex-col gap-1">
                <p class="font-medium text-foreground">Select</p>
                <ul class="list-disc space-y-1 pl-5">
                    <li>What caught my attention?</li>
                    <li>What question or interest of mine does this touch?</li>
                    <li>Is this worth developing now?</li>
                </ul>
            </div>
            <div class="flex flex-col gap-1">
                <p class="font-medium text-foreground">Understand the author or speaker</p>
                <ul class="list-disc space-y-1 pl-5">
                    <li>What is the author or speaker claiming, in my own words?</li>
                    <li>What reasons or evidence support it?</li>
                    <li>What context, assumptions, or limits matter?</li>
                    <li>Could I explain it plainly with an example?</li>
                </ul>
            </div>
        {/if}
    </div>
</details>
