import { router } from '@inertiajs/react';
import { Plus, Search, Star } from 'lucide-react';
import { useEffect, useState } from 'react';
import {
    CommandDialog,
    CommandEmpty,
    CommandGroup,
    CommandInput,
    CommandItem,
    CommandList,
    CommandSeparator,
} from '@/components/ui/command';
import { SidebarMenuButton } from '@/components/ui/sidebar';
import { useNavFavourites } from '@/hooks/use-nav-favourites';
import { canOpen, type NavAccess, type NavGroup } from '@/lib/navigation';
import web from '@/routes/web';

const createActions = [
    { title: 'New lead', href: web.leads.create().url, module: 'leads', area: 'sales' },
    { title: 'New client', href: web.clients.create().url, module: 'clients', area: 'sales' },
    { title: 'New contact', href: web.contacts.create().url, module: 'contacts', area: 'sales' },
    { title: 'New opportunity', href: web.opportunities.create().url, module: 'opportunities', area: 'sales' },
    { title: 'New project', href: web.projects.create().url, module: 'projects', area: 'projects' },
    { title: 'New invoice', href: web.invoices.create().url, module: 'invoices', area: 'finance' },
    { title: 'New expense', href: web.expenses.create().url, module: 'expenses', area: 'finance' },
];

const isMac = typeof navigator !== 'undefined' && /Mac|iPhone|iPad/.test(navigator.platform);

/** Ctrl/⌘+K palette: jump to any page you can open, start a new record, or pin a page to the sidebar. */
export function CommandMenu({ groups, access, disabled }: { groups: NavGroup[]; access: NavAccess; disabled: string[] }) {
    const [open, setOpen] = useState(false);
    const { isFavourite, toggle } = useNavFavourites();

    useEffect(() => {
        const onKeyDown = (event: KeyboardEvent) => {
            if (event.key.toLowerCase() === 'k' && (event.metaKey || event.ctrlKey)) {
                event.preventDefault();
                setOpen((value) => !value);
            }
        };

        document.addEventListener('keydown', onKeyDown);

        return () => document.removeEventListener('keydown', onKeyDown);
    }, []);

    const go = (href: string) => {
        setOpen(false);
        router.visit(href);
    };

    const creatable = createActions.filter((action) => canOpen(access, action.module) && !disabled.includes(action.area));

    return (
        <>
            <SidebarMenuButton
                onClick={() => setOpen(true)}
                tooltip="Search (Ctrl K)"
                className="h-9 gap-2.5 border border-sidebar-border/60 bg-sidebar-accent/30 text-[13px] text-sidebar-foreground/60 hover:text-sidebar-accent-foreground"
            >
                <Search className="h-4 w-4 shrink-0" />
                <span className="flex-1 text-left">Search…</span>
                <kbd className="pointer-events-none rounded border border-sidebar-border bg-sidebar px-1.5 font-mono text-[10px] text-sidebar-foreground/50">
                    {isMac ? '⌘' : 'Ctrl'} K
                </kbd>
            </SidebarMenuButton>

            <CommandDialog open={open} onOpenChange={setOpen} title="Search" description="Jump to a page or create something new">
                <CommandInput placeholder="Where do you want to go? Try “invoice” or “leave”" />
                <CommandList>
                    <CommandEmpty>Nothing matches that. Try another word.</CommandEmpty>

                    {creatable.length > 0 && (
                        <CommandGroup heading="Create">
                            {creatable.map((action) => (
                                <CommandItem key={action.href} value={action.title} onSelect={() => go(action.href)}>
                                    <Plus className="h-4 w-4" />
                                    <span>{action.title}</span>
                                </CommandItem>
                            ))}
                        </CommandGroup>
                    )}

                    {groups.map((group) => (
                        <div key={group.label}>
                            <CommandSeparator />
                            <CommandGroup heading={group.label}>
                                {group.items.flatMap((item) =>
                                    item.pages.map((p, index) => {
                                        const Icon = item.icon;
                                        const label = item.pages.length > 1 && p.title !== item.title ? `${item.title} › ${p.title}` : item.title;
                                        const pinned = isFavourite(item.title);

                                        return (
                                            <CommandItem
                                                key={p.href}
                                                value={`${label} ${group.label}`}
                                                onSelect={() => go(p.href)}
                                                className="group/cmd"
                                            >
                                                <Icon className="h-4 w-4" />
                                                <span className="flex-1">{label}</span>
                                                {index === 0 && (
                                                    <button
                                                        type="button"
                                                        aria-label={pinned ? `Unpin ${item.title}` : `Pin ${item.title} to the sidebar`}
                                                        title={pinned ? 'Unpin from sidebar' : 'Pin to sidebar'}
                                                        onClick={(event) => {
                                                            event.stopPropagation();
                                                            toggle(item.title);
                                                        }}
                                                        onPointerDown={(event) => event.preventDefault()}
                                                        className={pinned ? 'text-amber-500' : 'opacity-0 group-data-[selected=true]/cmd:opacity-60 hover:opacity-100'}
                                                    >
                                                        <Star className="h-3.5 w-3.5" fill={pinned ? 'currentColor' : 'none'} />
                                                    </button>
                                                )}
                                            </CommandItem>
                                        );
                                    }),
                                )}
                            </CommandGroup>
                        </div>
                    ))}
                </CommandList>
            </CommandDialog>
        </>
    );
}
