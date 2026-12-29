import type { Auth } from '@/types/auth';
import type { ActiveWorkspace, WorkspaceSummary } from '@/types/workspace';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            activeWorkspace: ActiveWorkspace | null;
            workspaces: WorkspaceSummary[];
            flash: {
                status?: string | null;
            };
            sidebarOpen: boolean;
            [key: string]: unknown;
        };
    }
}
