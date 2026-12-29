import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { SidebarTrigger } from '@/components/ui/sidebar';
import workspaceRoutes from '@/routes/workspace';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { activeWorkspace } = usePage().props;

    const resolvedBreadcrumbs: BreadcrumbItemType[] =
        breadcrumbs.length > 0
            ? breadcrumbs
            : activeWorkspace
              ? [
                    {
                        title: activeWorkspace.name,
                        href: workspaceRoutes.dashboard(activeWorkspace.slug),
                    },
                    {
                        title: 'Overview',
                        href: workspaceRoutes.dashboard(activeWorkspace.slug),
                    },
                ]
              : [];

    return (
        <header className="flex h-16 shrink-0 items-center gap-2 border-b border-sidebar-border px-6 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12 md:px-4">
            <div className="flex items-center gap-2">
                <SidebarTrigger className="-ml-1" />
                <Breadcrumbs breadcrumbs={resolvedBreadcrumbs} />
            </div>
        </header>
    );
}
