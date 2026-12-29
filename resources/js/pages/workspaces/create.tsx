import { Head, Link, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes';
import workspacesRoutes from '@/routes/workspaces';
import type { WorkspaceSelectOption } from '@/types';

type Props = {
    options: {
        businessTypes: WorkspaceSelectOption[];
        countries: WorkspaceSelectOption[];
        currencies: WorkspaceSelectOption[];
        timezones: WorkspaceSelectOption[];
        locales: WorkspaceSelectOption[];
    };
    defaults: {
        country_code: string;
        default_currency: string;
        timezone: string;
        locale: string;
    };
};

function toSlugPreview(value: string): string {
    return value
        .toLowerCase()
        .trim()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '')
        .slice(0, 64);
}

const selectClassName =
    'border-input bg-card text-foreground focus-visible:border-ring focus-visible:ring-ring/50 aria-invalid:border-destructive aria-invalid:ring-destructive/20 flex h-11 w-full rounded-md border px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:ring-[3px] disabled:cursor-not-allowed disabled:opacity-50';

export default function CreateWorkspace({ options, defaults }: Props) {
    const { data, setData, post, processing, errors } = useForm({
        name: '',
        slug: '',
        business_type: '',
        country_code: defaults.country_code,
        default_currency: defaults.default_currency,
        timezone: defaults.timezone,
        locale: defaults.locale,
    });

    const slugPreview =
        data.slug.trim() !== ''
            ? data.slug.trim()
            : toSlugPreview(data.name) || 'your-business';

    const handleSubmit = (event: FormEvent<HTMLFormElement>) => {
        event.preventDefault();
        post(workspacesRoutes.store.url());
    };

    return (
        <>
            <Head title="Create Workspace" />
            <div className="mx-auto w-full max-w-2xl px-4 py-8 sm:px-6 lg:px-8">
                <Card className="border-border bg-card shadow-xs">
                    <CardHeader className="space-y-1.5">
                        <CardTitle className="text-xl font-semibold tracking-tight text-foreground">
                            Create a business workspace
                        </CardTitle>
                        <CardDescription className="text-sm leading-relaxed text-muted-foreground">
                            Enter your business details below. Your account will
                            be assigned as the workspace Owner.
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        <form
                            onSubmit={handleSubmit}
                            className="space-y-6"
                            noValidate
                        >
                            <div className="space-y-2">
                                <Label htmlFor="name">
                                    Business or workspace name
                                </Label>
                                <Input
                                    id="name"
                                    name="name"
                                    type="text"
                                    required
                                    maxLength={120}
                                    autoFocus
                                    autoComplete="organization"
                                    placeholder="Northwind Goods"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    aria-invalid={Boolean(errors.name)}
                                    aria-describedby={
                                        errors.name ? 'name-error' : undefined
                                    }
                                    className="h-11 bg-card"
                                />
                                <InputError
                                    id="name-error"
                                    message={errors.name}
                                />
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="slug">
                                    Workspace URL slug (optional)
                                </Label>
                                <Input
                                    id="slug"
                                    name="slug"
                                    type="text"
                                    maxLength={64}
                                    placeholder={
                                        toSlugPreview(data.name) ||
                                        'northwind-goods'
                                    }
                                    value={data.slug}
                                    onChange={(e) =>
                                        setData(
                                            'slug',
                                            e.target.value.toLowerCase(),
                                        )
                                    }
                                    aria-invalid={Boolean(errors.slug)}
                                    aria-describedby="slug-help slug-error"
                                    className="h-11 bg-card font-mono text-sm"
                                />
                                <p
                                    id="slug-help"
                                    className="text-xs text-muted-foreground"
                                >
                                    Workspace URL:{' '}
                                    <span className="font-mono text-foreground">
                                        /w/{slugPreview}/dashboard
                                    </span>
                                    . Leave blank to generate one automatically.
                                </p>
                                <InputError
                                    id="slug-error"
                                    message={errors.slug}
                                />
                            </div>

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="default_currency">
                                        Default currency
                                    </Label>
                                    <select
                                        id="default_currency"
                                        name="default_currency"
                                        required
                                        value={data.default_currency}
                                        onChange={(e) =>
                                            setData(
                                                'default_currency',
                                                e.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.default_currency,
                                        )}
                                        aria-describedby="currency-help currency-error"
                                        className={selectClassName}
                                    >
                                        {options.currencies.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                    <p
                                        id="currency-help"
                                        className="text-xs text-muted-foreground"
                                    >
                                        Single operating currency for MVP
                                        transactions.
                                    </p>
                                    <InputError
                                        id="currency-error"
                                        message={errors.default_currency}
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="country_code">
                                        Country
                                    </Label>
                                    <select
                                        id="country_code"
                                        name="country_code"
                                        required
                                        value={data.country_code}
                                        onChange={(e) =>
                                            setData(
                                                'country_code',
                                                e.target.value,
                                            )
                                        }
                                        aria-invalid={Boolean(
                                            errors.country_code,
                                        )}
                                        aria-describedby={
                                            errors.country_code
                                                ? 'country-error'
                                                : undefined
                                        }
                                        className={selectClassName}
                                    >
                                        {options.countries.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        id="country-error"
                                        message={errors.country_code}
                                    />
                                </div>
                            </div>

                            <div className="grid gap-5 sm:grid-cols-2">
                                <div className="space-y-2">
                                    <Label htmlFor="timezone">Timezone</Label>
                                    <select
                                        id="timezone"
                                        name="timezone"
                                        required
                                        value={data.timezone}
                                        onChange={(e) =>
                                            setData('timezone', e.target.value)
                                        }
                                        aria-invalid={Boolean(errors.timezone)}
                                        aria-describedby={
                                            errors.timezone
                                                ? 'timezone-error'
                                                : undefined
                                        }
                                        className={selectClassName}
                                    >
                                        {options.timezones.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        id="timezone-error"
                                        message={errors.timezone}
                                    />
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="locale">Locale</Label>
                                    <select
                                        id="locale"
                                        name="locale"
                                        required
                                        value={data.locale}
                                        onChange={(e) =>
                                            setData('locale', e.target.value)
                                        }
                                        aria-invalid={Boolean(errors.locale)}
                                        aria-describedby={
                                            errors.locale
                                                ? 'locale-error'
                                                : undefined
                                        }
                                        className={selectClassName}
                                    >
                                        {options.locales.map((item) => (
                                            <option
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        id="locale-error"
                                        message={errors.locale}
                                    />
                                </div>
                            </div>

                            <div className="space-y-2">
                                <Label htmlFor="business_type">
                                    Business type (optional)
                                </Label>
                                <select
                                    id="business_type"
                                    name="business_type"
                                    value={data.business_type}
                                    onChange={(e) =>
                                        setData('business_type', e.target.value)
                                    }
                                    aria-invalid={Boolean(errors.business_type)}
                                    aria-describedby={
                                        errors.business_type
                                            ? 'business-type-error'
                                            : undefined
                                    }
                                    className={selectClassName}
                                >
                                    <option value="">Skip for now</option>
                                    {options.businessTypes.map((item) => (
                                        <option
                                            key={item.value}
                                            value={item.value}
                                        >
                                            {item.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError
                                    id="business-type-error"
                                    message={errors.business_type}
                                />
                            </div>

                            <div className="flex flex-col-reverse gap-3 border-t border-border pt-5 sm:flex-row sm:items-center sm:justify-between">
                                <Button
                                    type="button"
                                    variant="outline"
                                    asChild
                                    className="h-11"
                                >
                                    <Link href={dashboard()}>Cancel</Link>
                                </Button>
                                <Button
                                    type="submit"
                                    disabled={processing}
                                    className="h-11 px-6"
                                >
                                    {processing
                                        ? 'Creating workspace...'
                                        : 'Create workspace'}
                                </Button>
                            </div>
                        </form>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

CreateWorkspace.layout = {
    breadcrumbs: [
        {
            title: 'Create workspace',
            href: workspacesRoutes.create(),
        },
    ],
};
