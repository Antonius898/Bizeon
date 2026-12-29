import { Link, router, usePage } from '@inertiajs/react';
import { Building2, Check, ChevronsUpDown, Plus } from 'lucide-react';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import {
    SidebarGroup,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { useIsMobile } from '@/hooks/use-mobile';
import workspaceRoutes from '@/routes/workspace';
import workspacesRoutes from '@/routes/workspaces';
import type { WorkspaceRole } from '@/types';

const ROLE_LABELS: Record<WorkspaceRole, string> = {
    owner: 'Owner',
    manager: 'Manager',
    staff: 'Staff',
};

export function WorkspaceSwitcher() {
    const { activeWorkspace, workspaces } = usePage().props;
    const { isMobile } = useSidebar();
    const isViewportMobile = useIsMobile();

    if (workspaces.length === 0) {
        return null;
    }

    const currentWorkspace =
        workspaces.find((item) => item.slug === activeWorkspace?.slug) ??
        workspaces[0];

    if (workspaces.length === 1) {
        return (
            <SidebarGroup className="space-y-1.5 px-2 pt-2 pb-1 group-data-[collapsible=icon]:hidden">
                <div className="flex items-center gap-2.5 rounded-md border border-border bg-background px-2.5 py-2">
                    <div className="flex size-7 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground">
                        <Building2 className="size-4" aria-hidden="true" />
                    </div>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-sm font-medium text-foreground">
                            {currentWorkspace.name}
                        </p>
                        <p className="truncate text-xs text-muted-foreground">
                            {ROLE_LABELS[currentWorkspace.role]} ·{' '}
                            {currentWorkspace.default_currency}
                        </p>
                    </div>
                </div>
                <Link
                    href={workspacesRoutes.create()}
                    className="flex min-h-9 items-center gap-1.5 rounded-md px-2.5 text-xs font-medium text-muted-foreground transition-colors hover:bg-accent/60 hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                >
                    <Plus className="size-3.5 shrink-0" aria-hidden="true" />
                    <span>Create workspace</span>
                </Link>
            </SidebarGroup>
        );
    }

    const handleSwitch = (slug: string) => {
        if (slug === activeWorkspace?.slug) {
            return;
        }

        router.post(workspaceRoutes.switch.url(slug));
    };

    return (
        <SidebarGroup className="px-2 pt-2 pb-1 group-data-[collapsible=icon]:hidden">
            <SidebarMenu>
                <SidebarMenuItem>
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <SidebarMenuButton
                                size="lg"
                                className="min-h-11 border border-input bg-card hover:bg-accent/60 data-[state=open]:bg-accent"
                                aria-label={`Active workspace ${currentWorkspace.name}. Switch workspace`}
                            >
                                <div className="flex size-7 shrink-0 items-center justify-center rounded-md bg-accent text-accent-foreground">
                                    <Building2
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </div>
                                <div className="grid min-w-0 flex-1 text-left text-sm leading-tight">
                                    <span className="truncate font-medium text-foreground">
                                        {currentWorkspace.name}
                                    </span>
                                    <span className="truncate text-xs text-muted-foreground">
                                        {ROLE_LABELS[currentWorkspace.role]} ·{' '}
                                        {currentWorkspace.default_currency}
                                    </span>
                                </div>
                                <ChevronsUpDown
                                    className="ml-auto size-4 text-muted-foreground"
                                    aria-hidden="true"
                                />
                            </SidebarMenuButton>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent
                            className="w-(--radix-dropdown-menu-trigger-width) min-w-56 rounded-lg"
                            align="start"
                            side={
                                isMobile || isViewportMobile
                                    ? 'bottom'
                                    : 'right'
                            }
                            sideOffset={4}
                        >
                            <DropdownMenuLabel className="text-xs font-medium text-muted-foreground">
                                Your workspaces
                            </DropdownMenuLabel>
                            {workspaces.map((item) => {
                                const isCurrent =
                                    item.slug === activeWorkspace?.slug;

                                return (
                                    <DropdownMenuItem
                                        key={item.id}
                                        className="min-h-10 cursor-pointer gap-2 p-2"
                                        onSelect={() => handleSwitch(item.slug)}
                                    >
                                        <div className="min-w-0 flex-1">
                                            <div className="truncate text-sm font-medium">
                                                {item.name}
                                            </div>
                                            <div className="truncate text-xs text-muted-foreground">
                                                {ROLE_LABELS[item.role]} ·{' '}
                                                {item.default_currency}
                                            </div>
                                        </div>
                                        {isCurrent && (
                                            <Check
                                                className="size-4 shrink-0 text-primary"
                                                aria-hidden="true"
                                            />
                                        )}
                                    </DropdownMenuItem>
                                );
                            })}
                            <DropdownMenuSeparator />
                            <DropdownMenuItem asChild className="min-h-10 p-2">
                                <Link
                                    href={workspacesRoutes.create()}
                                    className="flex w-full cursor-pointer items-center gap-2"
                                >
                                    <Plus
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                    <span>Create workspace</span>
                                </Link>
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarGroup>
    );
}
