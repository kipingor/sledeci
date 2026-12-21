import { Link, usePage } from '@inertiajs/react';
import { ChevronDown, Plus, Star } from 'lucide-react';
import { useEffect, useState } from 'react';
import AppLogoIcon from '@/components/app-logo-icon';
import { CommandMenu } from '@/components/command-menu';
import { NavUser } from '@/components/nav-user';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarGroup,
    SidebarGroupContent,
    SidebarGroupLabel,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuAction,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useNavFavourites } from '@/hooks/use-nav-favourites';
import {
    findActive,
    type NavAccess,
    type NavGroup,
    type NavItem,
    visibleNavGroups,
} from '@/lib/navigation';
import { cn } from '@/lib/utils';
import web from '@/routes/web';

interface SidebarPageProps extends Record<string, unknown> {
    auth?: { access?: NavAccess };
    disabledModules?: string[];
}

export function useVisibleNav() {
    const { props } = usePage<SidebarPageProps>();
    const access = props.auth?.access ?? {};
    const disabled = props.disabledModules ?? [];

    return { groups: visibleNavGroups(access, disabled), access, disabled };
}

function NavLink({
    item,
    active,
    pinned,
    onTogglePin,
}: {
    item: NavItem;
    active: boolean;
    pinned: boolean;
    onTogglePin: () => void;
}) {
    const Icon = item.icon;

    return (
        <SidebarMenuItem>
            <SidebarMenuButton
                asChild
                isActive={active}
                tooltip={item.title}
                className={cn(
                    'relative h-8 gap-2.5 rounded-md px-3 text-[13px]',
                    'transition-all duration-150',
                    'text-sidebar-foreground/70 hover:text-sidebar-accent-foreground',
                    'hover:bg-sidebar-accent/60',
                    active && [
                        'bg-sidebar-primary/15 font-medium text-sidebar-primary',
                        'hover:bg-sidebar-primary/20 hover:text-sidebar-primary',
                        'before:absolute before:top-1 before:bottom-1 before:left-0',
                        'before:w-0.5 before:rounded-full before:bg-sidebar-primary',
                    ],
                )}
            >
                <Link href={item.pages[0].href} prefetch aria-current={active ? 'page' : undefined}>
                    <Icon
                        className={cn(
                            'h-[15px] w-[15px] shrink-0',
                            active ? 'text-sidebar-primary' : 'text-sidebar-foreground/40',
                        )}
                    />
                    <span>{item.title}</span>
                </Link>
            </SidebarMenuButton>
            <SidebarMenuAction
                showOnHover={!pinned}
                onClick={onTogglePin}
                aria-label={pinned ? `Unpin ${item.title}` : `Pin ${item.title}`}
                title={pinned ? 'Unpin' : 'Pin to top'}
                className={cn('top-1.5', pinned ? 'text-amber-500' : 'text-sidebar-foreground/40')}
            >
                <Star className="h-3.5! w-3.5!" fill={pinned ? 'currentColor' : 'none'} />
            </SidebarMenuAction>
        </SidebarMenuItem>
    );
}

function NavGroupSection({
    group,
    activeItem,
    isFavourite,
    toggle,
}: {
    group: NavGroup;
    activeItem: NavItem | null;
    isFavourite: (title: string) => boolean;
    toggle: (title: string) => void;
}) {
    const hasActiveItem = group.items.some((item) => item === activeItem);
    const [open, setOpen] = useState(true);

    useEffect(() => {
        if (hasActiveItem) {
            setOpen(true);
        }
    }, [hasActiveItem]);

    return (
        <Collapsible open={open} onOpenChange={setOpen}>
            <SidebarGroup className="py-0">
                <SidebarGroupLabel asChild>
                    <CollapsibleTrigger
                        className={cn(
                            'mt-3 flex w-full cursor-pointer items-center justify-between px-3 py-2 select-none',
                            'text-[10px] font-semibold tracking-[0.08em] uppercase',
                            'text-sidebar-foreground/40 transition-colors hover:text-sidebar-foreground/70',
                        )}
                    >
                        {group.label}
                        <ChevronDown
                            className={cn(
                                'h-3 w-3 text-sidebar-foreground/30 transition-transform duration-200',
                                open && 'rotate-180',
                            )}
                        />
                    </CollapsibleTrigger>
                </SidebarGroupLabel>

                <CollapsibleContent>
                    <SidebarGroupContent>
                        <SidebarMenu className="gap-0">
                            {group.items.map((item) => (
                                <NavLink
                                    key={item.title}
                                    item={item}
                                    active={item === activeItem}
                                    pinned={isFavourite(item.title)}
                                    onTogglePin={() => toggle(item.title)}
                                />
                            ))}
                        </SidebarMenu>
                    </SidebarGroupContent>
                </CollapsibleContent>
            </SidebarGroup>
        </Collapsible>
    );
}

function SidebarLogo() {
    const logoUrl = (usePage().props as { brand?: { logo_url?: string | null } }).brand?.logo_url;

    return (
        <div className="flex items-center gap-2.5">
            {logoUrl ? (
                <img src={logoUrl} alt="" className="h-7 w-7 shrink-0 rounded-md object-contain" />
            ) : (
            <div className="flex h-7 w-7 shrink-0 items-center justify-center rounded-md border border-[oklch(0.76_0.176_74)] bg-[oklch(0.18_0.022_255)]">
                <AppLogoIcon className="h-6 w-6 fill-current text-black dark:text-white" />
            </div>
            )}
            <div className="leading-tight">
                <p className="text-[13px] font-bold tracking-tight text-sidebar-accent-foreground">
                    Sledeći
                </p>
                <p className="text-[10px] tracking-wide text-sidebar-foreground/40">
                    Sales Cloud
                </p>
            </div>
        </div>
    );
}

export function AppSidebar() {
    const { url } = usePage();
    const { groups, access, disabled } = useVisibleNav();
    const { favourites, isFavourite, toggle } = useNavFavourites();
    const activeItem = findActive(groups, url)?.item ?? null;
    const allItems = groups.flatMap((group) => group.items);
    const pinnedItems = favourites
        .map((title) => allItems.find((item) => item.title === title))
        .filter((item): item is NavItem => item !== undefined);
    const sections: NavGroup[] = pinnedItems.length > 0 ? [{ label: 'Pinned', items: pinnedItems }, ...groups] : groups;

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader className="border-b border-sidebar-border/50 pt-3 pb-3">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild className="hover:bg-sidebar-accent/50">
                            <Link href={web.dashboard().url} prefetch>
                                <SidebarLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                    <SidebarMenuItem className="mt-2">
                        <CommandMenu groups={groups} access={access} disabled={disabled} />
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="[scrollbar-width:thin] [scrollbar-color:var(--color-sidebar-border)_transparent] gap-0 overflow-y-auto py-2">
                {sections.map((group) => (
                    <NavGroupSection
                        key={group.label}
                        group={group}
                        activeItem={activeItem}
                        isFavourite={isFavourite}
                        toggle={toggle}
                    />
                ))}

                {access['@admin'] && disabled.length > 0 && (
                    <SidebarMenu className="mt-4 px-2">
                        <SidebarMenuItem>
                            <SidebarMenuButton
                                asChild
                                tooltip="Turn on more modules"
                                className="h-8 gap-2.5 rounded-md border border-dashed border-sidebar-border px-3 text-[13px] text-sidebar-foreground/60"
                            >
                                <Link href="/settings/company?tab=modules">
                                    <Plus className="h-[15px] w-[15px] shrink-0" />
                                    <span>Turn on more modules</span>
                                </Link>
                            </SidebarMenuButton>
                        </SidebarMenuItem>
                    </SidebarMenu>
                )}
            </SidebarContent>

            <SidebarFooter className="border-t border-sidebar-border/50 pt-2">
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
