<script lang="ts">
    let {
        class: className = '',
        ...rest
    }: {
        class?: string;
        [key: string]: unknown;
    } = $props();
</script>

<!--
    Slipbox's mark: a line of slips, the newest in front and highlighted. The outlines take the
    current text colour; the slips behind are filled with --logo-paper (the colour the mark sits on),
    so set that when the background isn't the page's.
-->
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" class={className} {...rest}>
    <rect x="8" y="2.5" width="13.5" height="9" rx="1.6" fill="var(--logo-paper, var(--background))" stroke="currentColor" stroke-width="1.9" />
    <rect x="5.25" y="7.25" width="13.5" height="9" rx="1.6" fill="var(--logo-paper, var(--background))" stroke="currentColor" stroke-width="1.9" />
    <rect x="2.5" y="12" width="13.5" height="9" rx="1.6" fill="#FACC15" stroke="#FACC15" stroke-width="1.9" />
</svg>
