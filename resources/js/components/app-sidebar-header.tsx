import { Link } from '@inertiajs/react';
import { UserPlus } from 'lucide-react';
import { useVisibleNav } from '@/components/app-sidebar';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { Button } from '@/components/ui/button';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { groups } = useVisibleNav();
    const canAddContact = groups.some((g) => g.items.some((i) => i.pages.some((p) => p.module === 'contacts')));

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border/50 px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex min-w-0 items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            {canAddContact && (
                <Button asChild className="ml-auto shrink-0 md:hidden">
                    <Link href="/contacts/create">
                        <UserPlus /> Met someone
                    </Link>
                </Button>
            )}
        </header>
    );
}
