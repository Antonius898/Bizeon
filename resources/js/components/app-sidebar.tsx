import { Link, usePage } from '@inertiajs/react';
import { Building2, LayoutGrid } from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { WorkspaceSwitcher } from '@/components/workspace-switcher';
import { dashboard } from '@/routes';
import workspaceRoutes from '@/routes/workspace';
import workspacesRoutes from '@/routes/workspaces';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { activeWorkspace, workspaces } = usePage().props;

    const resolvedWorkspace =
        activeWorkspace ?? (workspaces.length > 0 ? workspaces[0] : null);

    const homeHref = resolvedWorkspace
        ? workspaceRoutes.dashboard(resolvedWorkspace.slug)
        : dashboard();

    const mainNavItems: NavItem[] = resolvedWorkspace
        ? [
              {
                  title: 'Overview',
                  href: workspaceRoutes.dashboard(resolvedWorkspace.slug),
                  icon: LayoutGrid,
              },
          ]
        : [
              {
                  title: 'Workspace setup',
                  href: workspacesRoutes.create(),
                  icon: Building2,
              },
          ];

    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={homeHref} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <WorkspaceSwitcher />
                <NavMain
                    items={mainNavItems}
                    label={resolvedWorkspace ? 'Workspace' : 'Get started'}
                />
            </SidebarContent>

            <SidebarFooter>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
