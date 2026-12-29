import { Head, useForm, usePage } from '@inertiajs/react';
import { Building2, CheckCircle2, Pencil } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import workspaceRoutes from '@/routes/workspace';
import type { WorkspaceRole, WorkspaceSelectOption } from '@/types';

type SettingsOptions = {
    businessTypes: WorkspaceSelectOption[];
    countries: WorkspaceSelectOption[];
    timezones: WorkspaceSelectOption[];
    locales: WorkspaceSelectOption[];
};

type Props = {
    memberCount: number;
    settingsOptions: SettingsOptions | null;
};

const ROLE_LABELS: Record<WorkspaceRole, string> = {
    owner: 'Owner',
    manager: 'Manager',
    staff: 'Staff',
};

const BUSINESS_TYPE_LABELS: Record<string, string> = {
    retail: 'Retail store',
    wholesale: 'Wholesale & distribution',
    retail_and_wholesale: 'Retail & wholesale',
    other: 'Other product business',
};

const selectClassName =
    'border-input bg-card text-foreground focus-visible:border-ring focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 flex h-11 w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-50';

export default function WorkspaceDashboard({
    memberCount,
    settingsOptions,
}: Props) {
    const { activeWorkspace, flash } = usePage().props;
    const [editOpen, setEditOpen] = useState(false);

    if (!activeWorkspace) {
        return null;
    }

    const canEdit =
        activeWorkspace.can.updateSettings && settingsOptions !== null;

    return (
        <>
            <Head title={`${activeWorkspace.name} Overview`} />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-6 px-4 py-6 sm:px-6 lg:px-8">
                {flash?.status && (
                    <div
                        role="status"
                        className="flex items-center gap-2.5 rounded-lg border border-border bg-card px-4 py-3 text-sm text-foreground shadow-xs"
                    >
                        <CheckCircle2
                            className="size-4 shrink-0 text-emerald-700"
                            aria-hidden="true"
                        />
                        <span>{flash.status}</span>
                    </div>
                )}

                <div className="flex flex-col gap-4 border-b border-border pb-5 sm:flex-row sm:items-start sm:justify-between">
                    <div className="space-y-1.5">
                        <div className="flex flex-wrap items-center gap-2.5">
                            <h1 className="text-2xl font-semibold tracking-tight text-foreground">
                                {activeWorkspace.name}
                            </h1>
                            <Badge
                                variant={
                                    activeWorkspace.role === 'owner'
                                        ? 'default'
                                        : 'secondary'
                                }
                                className={
                                    activeWorkspace.role === 'owner'
                                        ? 'bg-accent text-accent-foreground hover:bg-accent'
                                        : undefined
                                }
                            >
                                {ROLE_LABELS[activeWorkspace.role]}
                            </Badge>
                        </div>
                        <p className="text-sm text-muted-foreground">
                            Tenant route{' '}
                            <code className="rounded bg-secondary px-1.5 py-0.5 text-xs text-foreground">
                                /w/{activeWorkspace.slug}
                            </code>{' '}
                            · Currency {activeWorkspace.default_currency}
                        </p>
                    </div>

                    {canEdit && (
                        <EditWorkspaceDetailsDialog
                            key={`${activeWorkspace.id}:${activeWorkspace.name}:${activeWorkspace.business_type ?? ''}:${activeWorkspace.country_code}:${activeWorkspace.timezone}:${activeWorkspace.locale}`}
                            open={editOpen}
                            onOpenChange={setEditOpen}
                            slug={activeWorkspace.slug}
                            initialValues={{
                                name: activeWorkspace.name,
                                business_type:
                                    activeWorkspace.business_type ?? '',
                                country_code: activeWorkspace.country_code,
                                timezone: activeWorkspace.timezone,
                                locale: activeWorkspace.locale,
                            }}
                            options={settingsOptions}
                        />
                    )}
                </div>

                <div className="grid gap-6 lg:grid-cols-3">
                    <Card className="border-border bg-card shadow-xs lg:col-span-2">
                        <CardHeader>
                            <CardTitle className="text-base font-semibold text-foreground">
                                Workspace profile
                            </CardTitle>
                            <CardDescription className="text-sm text-muted-foreground">
                                Verified operating configuration stored for this
                                tenant workspace.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <dl className="grid gap-4 sm:grid-cols-2">
                                <div className="space-y-1 rounded-lg border border-border bg-background p-3.5">
                                    <dt className="text-xs font-medium text-muted-foreground">
                                        Default currency
                                    </dt>
                                    <dd className="text-sm font-medium text-foreground">
                                        {activeWorkspace.default_currency}
                                    </dd>
                                </div>
                                <div className="space-y-1 rounded-lg border border-border bg-background p-3.5">
                                    <dt className="text-xs font-medium text-muted-foreground">
                                        Business type
                                    </dt>
                                    <dd className="text-sm font-medium text-foreground">
                                        {activeWorkspace.business_type
                                            ? (BUSINESS_TYPE_LABELS[
                                                  activeWorkspace.business_type
                                              ] ??
                                              activeWorkspace.business_type)
                                            : 'Not specified'}
                                    </dd>
                                </div>
                                <div className="space-y-1 rounded-lg border border-border bg-background p-3.5">
                                    <dt className="text-xs font-medium text-muted-foreground">
                                        Country
                                    </dt>
                                    <dd className="text-sm font-medium text-foreground">
                                        {activeWorkspace.country_code}
                                    </dd>
                                </div>
                                <div className="space-y-1 rounded-lg border border-border bg-background p-3.5">
                                    <dt className="text-xs font-medium text-muted-foreground">
                                        Timezone &amp; locale
                                    </dt>
                                    <dd className="text-sm font-medium text-foreground">
                                        {activeWorkspace.timezone} ·{' '}
                                        {activeWorkspace.locale}
                                    </dd>
                                </div>
                                <div className="space-y-1 rounded-lg border border-border bg-background p-3.5 sm:col-span-2">
                                    <dt className="text-xs font-medium text-muted-foreground">
                                        Active members
                                    </dt>
                                    <dd className="text-sm font-medium text-foreground tabular-nums">
                                        {memberCount}
                                    </dd>
                                </div>
                            </dl>
                        </CardContent>
                    </Card>

                    <Card className="border-border bg-card shadow-xs">
                        <CardHeader className="gap-2">
                            <div className="flex size-10 items-center justify-center rounded-lg bg-accent text-accent-foreground">
                                <Building2
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </div>
                            <CardTitle className="text-base font-semibold text-foreground">
                                Workspace foundation ready
                            </CardTitle>
                            <CardDescription className="text-sm leading-relaxed text-muted-foreground">
                                Multi-tenant isolation and role permissions are
                                active for this workspace.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm leading-relaxed text-muted-foreground">
                                Product catalog, inventory tracking, sales,
                                contacts, finance, and reporting modules will
                                appear in your workspace navigation as later MVP
                                phases are completed.
                            </p>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </>
    );
}

function EditWorkspaceDetailsDialog({
    open,
    onOpenChange,
    slug,
    initialValues,
    options,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    slug: string;
    initialValues: {
        name: string;
        business_type: string;
        country_code: string;
        timezone: string;
        locale: string;
    };
    options: SettingsOptions;
}) {
    const { data, setData, patch, processing, errors, clearErrors } =
        useForm(initialValues);

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        patch(workspaceRoutes.settings.update.url(slug), {
            preserveScroll: true,
            onSuccess: () => {
                onOpenChange(false);
            },
        });
    };

    const handleOpenChange = (nextOpen: boolean) => {
        if (!nextOpen) {
            setData(initialValues);
            clearErrors();
        }
        onOpenChange(nextOpen);
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>
                <Button variant="outline" className="h-11 shrink-0">
                    <Pencil className="size-4" aria-hidden="true" />
                    Edit workspace details
                </Button>
            </DialogTrigger>
            <DialogContent className="bg-card sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Edit workspace details</DialogTitle>
                    <DialogDescription>
                        Update workspace profile settings. Currency and URL slug
                        remain fixed.
                    </DialogDescription>
                </DialogHeader>
                <form onSubmit={handleSubmit} className="space-y-4" noValidate>
                    <div className="space-y-2">
                        <Label htmlFor="edit-name">Workspace name</Label>
                        <Input
                            id="edit-name"
                            name="name"
                            type="text"
                            required
                            maxLength={120}
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            aria-invalid={Boolean(errors.name)}
                            aria-describedby={
                                errors.name ? 'edit-name-error' : undefined
                            }
                            className="h-11 bg-card"
                        />
                        <InputError
                            id="edit-name-error"
                            message={errors.name}
                        />
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="edit-country">Country</Label>
                            <select
                                id="edit-country"
                                name="country_code"
                                value={data.country_code}
                                onChange={(e) =>
                                    setData('country_code', e.target.value)
                                }
                                aria-invalid={Boolean(errors.country_code)}
                                aria-describedby={
                                    errors.country_code
                                        ? 'edit-country-error'
                                        : undefined
                                }
                                className={selectClassName}
                            >
                                {options.countries.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                id="edit-country-error"
                                message={errors.country_code}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="edit-business-type">
                                Business type
                            </Label>
                            <select
                                id="edit-business-type"
                                name="business_type"
                                value={data.business_type}
                                onChange={(e) =>
                                    setData('business_type', e.target.value)
                                }
                                aria-invalid={Boolean(errors.business_type)}
                                aria-describedby={
                                    errors.business_type
                                        ? 'edit-business-type-error'
                                        : undefined
                                }
                                className={selectClassName}
                            >
                                <option value="">Not specified</option>
                                {options.businessTypes.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                id="edit-business-type-error"
                                message={errors.business_type}
                            />
                        </div>
                    </div>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="space-y-2">
                            <Label htmlFor="edit-timezone">Timezone</Label>
                            <select
                                id="edit-timezone"
                                name="timezone"
                                value={data.timezone}
                                onChange={(e) =>
                                    setData('timezone', e.target.value)
                                }
                                aria-invalid={Boolean(errors.timezone)}
                                aria-describedby={
                                    errors.timezone
                                        ? 'edit-timezone-error'
                                        : undefined
                                }
                                className={selectClassName}
                            >
                                {options.timezones.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                id="edit-timezone-error"
                                message={errors.timezone}
                            />
                        </div>

                        <div className="space-y-2">
                            <Label htmlFor="edit-locale">Locale</Label>
                            <select
                                id="edit-locale"
                                name="locale"
                                value={data.locale}
                                onChange={(e) =>
                                    setData('locale', e.target.value)
                                }
                                aria-invalid={Boolean(errors.locale)}
                                aria-describedby={
                                    errors.locale
                                        ? 'edit-locale-error'
                                        : undefined
                                }
                                className={selectClassName}
                            >
                                {options.locales.map((item) => (
                                    <option key={item.value} value={item.value}>
                                        {item.label}
                                    </option>
                                ))}
                            </select>
                            <InputError
                                id="edit-locale-error"
                                message={errors.locale}
                            />
                        </div>
                    </div>

                    <DialogFooter className="gap-2 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => handleOpenChange(false)}
                            className="h-11"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            disabled={processing}
                            className="h-11"
                        >
                            {processing ? 'Saving...' : 'Save changes'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
