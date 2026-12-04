<script lang="ts">
    import { Link, page } from '@inertiajs/svelte';
    import FileText from '@lucide/svelte/icons/file-text';
    import House from '@lucide/svelte/icons/house';
    import BookOpen from '@lucide/svelte/icons/book-open';
    import Inbox from '@lucide/svelte/icons/inbox';
    import Folder from '@lucide/svelte/icons/folder';
    import NotebookText from '@lucide/svelte/icons/notebook-text';
    import PencilLine from '@lucide/svelte/icons/pencil-line';
    import Library from '@lucide/svelte/icons/library';
    import Settings2 from '@lucide/svelte/icons/settings-2';
    import Youtube from '@lucide/svelte/icons/circle-play';
    import type { Snippet } from 'svelte';
    import AppLogo from '@/components/AppLogo.svelte';
    import NavUser from '@/components/NavUser.svelte';
    import {
        Sidebar,
        SidebarContent,
        SidebarFooter,
        SidebarGroup,
        SidebarGroupLabel,
        SidebarHeader,
        SidebarMenu,
        SidebarMenuButton,
        SidebarMenuItem,
    } from '@/components/ui/sidebar';
    import { capture } from '@/lib/capture.svelte';
    import { dashboard, library } from '@/routes';
    import { inbox, index as notesIndex } from '@/routes/notes';
    import { index as keywordsIndex } from '@/routes/notes/keywords';
    import { index as literatureIndex } from '@/routes/notes/literature';
    import { index as projectsIndex } from '@/routes/projects';
    import { index as manageFeeds } from '@/routes/feeds';

    let {
        children,
    }: {
        children?: Snippet;
    } = $props();

    type Entry = {
        title: string;
        href: string;
        icon: typeof House;
        indent?: boolean;
        isActive: (path: string, kind: string | null) => boolean;
        badge?: () => number;
    };

    const current = $derived.by(() => {
        const url = new URL(page.url, 'http://localhost');

        return { path: url.pathname, kind: url.searchParams.get('kind') };
    });

    const sections: { label: string; entries: Entry[] }[] = [
        {
            label: 'Reader',
            entries: [
                {
                    title: 'Home',
                    href: dashboard.url(),
                    icon: House,
                    isActive: (path) => path === dashboard.url(),
                },
                {
                    title: 'Library',
                    href: library.url(),
                    icon: Library,
                    isActive: (path, kind) => path === library.url() && !kind,
                },
                {
                    title: 'Articles',
                    href: library.url({ query: { kind: 'article' } }),
                    icon: FileText,
                    indent: true,
                    isActive: (path, kind) => path === library.url() && kind === 'article',
                },
                {
                    title: 'Videos',
                    href: library.url({ query: { kind: 'video' } }),
                    icon: Youtube,
                    indent: true,
                    isActive: (path, kind) => path === library.url() && kind === 'video',
                },
                {
                    title: 'Manage feeds',
                    href: manageFeeds.url(),
                    icon: Settings2,
                    isActive: (path) => path.startsWith(manageFeeds.url()),
                },
            ],
        },
        {
            label: 'Notes',
            entries: [
                {
                    title: 'Inbox',
                    href: inbox.url(),
                    icon: Inbox,
                    isActive: (path) => path === inbox.url(),
                    badge: () => (page.props.inboxCount as number | null) ?? 0,
                },
                {
                    title: 'Literature',
                    href: literatureIndex.url(),
                    icon: BookOpen,
                    isActive: (path) => path === literatureIndex.url(),
                },
                {
                    title: 'Atomic',
                    href: notesIndex.url(),
                    icon: NotebookText,
                    isActive: (path) => path.startsWith(notesIndex.url()) && path !== inbox.url() && path !== keywordsIndex.url() && path !== literatureIndex.url(),
                    badge: () => (page.props.notesCount as number | null) ?? 0,
                },
                {
                    title: 'Projects',
                    href: projectsIndex.url(),
                    icon: Folder,
                    isActive: (path) => path.startsWith(projectsIndex.url()),
                },
                {
                    title: 'Index',
                    href: keywordsIndex.url(),
                    icon: BookOpen,
                    isActive: (path) => path === keywordsIndex.url(),
                },
            ],
        },
    ];
</script>

<Sidebar collapsible="icon" variant="inset">
    <SidebarHeader>
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton size="lg" asChild>
                    {#snippet children(props)}
                        <Link {...props} href={dashboard.url()} class={props.class}>
                            <AppLogo />
                        </Link>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarHeader>

    <SidebarContent>
        {#each sections as section (section.label)}
            <SidebarGroup class="px-2 py-0">
                <SidebarGroupLabel>{section.label}</SidebarGroupLabel>
                <SidebarMenu>
                    {#each section.entries as entry (entry.href)}
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                isActive={entry.isActive(current.path, current.kind)}
                                tooltip={entry.title}
                            >
                                {#snippet children(props)}
                                    <Link
                                        {...props}
                                        href={entry.href}
                                        class={`${props.class} ${entry.indent ? 'pl-6' : ''}`}
                                    >
                                        <entry.icon class="size-4 shrink-0" />
                                        <span class="flex-1">{entry.title}</span>
                                        {#if entry.badge && entry.badge() > 0}
                                            <span
                                                class="rounded-full bg-sidebar-accent px-1.5 text-xs tabular-nums text-sidebar-accent-foreground"
                                            >
                                                {entry.badge()}
                                            </span>
                                        {/if}
                                    </Link>
                                {/snippet}
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    {/each}
                </SidebarMenu>
            </SidebarGroup>
        {/each}
    </SidebarContent>

    <SidebarFooter>
        <SidebarMenu>
            <SidebarMenuItem>
                <SidebarMenuButton asChild tooltip="Capture a thought">
                    {#snippet children(props)}
                        <button {...props} type="button" class={props.class} onclick={() => (capture.open = true)}>
                            <PencilLine class="size-4 shrink-0" />
                            <span class="flex-1">Capture a thought</span>
                            <kbd class="font-sans text-xs text-muted-foreground">⌘⇧K</kbd>
                        </button>
                    {/snippet}
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
        <NavUser />
    </SidebarFooter>
</Sidebar>
{@render children?.()}
