import { Link, usePage } from '@inertiajs/react';
import { useVisibleNav } from '@/components/app-sidebar';
import { findActive } from '@/lib/navigation';
import { cn } from '@/lib/utils';

/** Tabs for the pages that share one sidebar link (e.g. Reports › Profit & loss), so they stay one click away. */
export function SectionTabs() {
    const { url } = usePage();
    const { groups } = useVisibleNav();
    const active = findActive(groups, url);

    if (!active || active.item.pages.length < 2) {
        return null;
    }

    return (
        <nav aria-label={`${active.item.title} sections`} className="border-b border-sidebar-border/50 px-4 md:px-6">
            <ul className="-mb-px flex gap-1 overflow-x-auto [scrollbar-width:none]">
                {active.item.pages.map((p) => {
                    const current = p === active.page;

                    return (
                        <li key={p.href}>
                            <Link
                                href={p.href}
                                prefetch
                                aria-current={current ? 'page' : undefined}
                                className={cn(
                                    'inline-flex h-10 items-center border-b-2 px-3 text-[13px] whitespace-nowrap transition-colors',
                                    current
                                        ? 'border-primary font-medium text-foreground'
                                        : 'border-transparent text-muted-foreground hover:border-border hover:text-foreground',
                                )}
                            >
                                {p.title}
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </nav>
    );
}
