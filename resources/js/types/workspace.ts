export type WorkspaceRole = 'owner' | 'manager' | 'staff';

export type WorkspaceSummary = {
    id: string;
    name: string;
    slug: string;
    default_currency: string;
    role: WorkspaceRole;
};

export type ActiveWorkspace = {
    id: string;
    name: string;
    slug: string;
    business_type: string | null;
    country_code: string;
    default_currency: string;
    timezone: string;
    locale: string;
    role: WorkspaceRole;
    can: {
        updateSettings: boolean;
        manageMembers: boolean;
    };
};

export type WorkspaceSelectOption = {
    value: string;
    label: string;
};
