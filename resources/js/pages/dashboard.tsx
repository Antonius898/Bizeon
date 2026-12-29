import { Head, Link } from '@inertiajs/react';
import { ArrowRight, Building2, ShieldCheck } from 'lucide-react';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { dashboard } from '@/routes';
import workspacesRoutes from '@/routes/workspaces';

export default function Dashboard() {
    return (
        <>
            <Head title="Workspace Setup" />
            <div className="mx-auto flex w-full max-w-3xl flex-1 flex-col justify-center px-4 py-10 sm:px-6 lg:px-8">
                <Card className="border-border bg-card shadow-xs">
                    <CardHeader className="gap-3">
                        <div className="flex size-11 items-center justify-center rounded-lg bg-accent text-accent-foreground">
                            <Building2 className="size-5" aria-hidden="true" />
                        </div>
                        <div className="space-y-1.5">
                            <CardTitle className="text-xl font-semibold tracking-tight text-foreground">
                                Set up your first workspace
                            </CardTitle>
                            <CardDescription className="max-w-xl text-sm leading-relaxed text-muted-foreground">
                                Create a workspace for your retail or wholesale
                                business so Bizeon keeps all records isolated to
                                your company and configured in your operating
                                currency.
                            </CardDescription>
                        </div>
                    </CardHeader>
                    <CardContent className="space-y-6">
                        <div className="rounded-lg border border-border bg-background p-4">
                            <div className="flex items-start gap-3">
                                <ShieldCheck
                                    className="mt-0.5 size-5 shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <div className="space-y-1 text-sm">
                                    <p className="font-medium text-foreground">
                                        What onboarding sets up
                                    </p>
                                    <ul className="space-y-1 text-muted-foreground">
                                        <li>
                                            Your unique workspace URL (
                                            <code className="rounded bg-secondary px-1.5 py-0.5 text-xs text-foreground">
                                                /w/your-slug/dashboard
                                            </code>
                                            )
                                        </li>
                                        <li>
                                            Default operating currency, country,
                                            timezone, and locale
                                        </li>
                                        <li>
                                            Automatic Owner access for your
                                            account
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center">
                            <Button asChild className="h-11 px-5">
                                <Link href={workspacesRoutes.create()}>
                                    Create workspace
                                    <ArrowRight
                                        className="size-4"
                                        aria-hidden="true"
                                    />
                                </Link>
                            </Button>
                        </div>
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Workspace setup',
            href: dashboard(),
        },
    ],
};
