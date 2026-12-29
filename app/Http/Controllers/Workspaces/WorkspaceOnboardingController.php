<?php

namespace App\Http\Controllers\Workspaces;

use App\Domain\Workspaces\Actions\CreateWorkspace;
use App\Domain\Workspaces\Support\WorkspaceOptions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workspaces\StoreWorkspaceRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class WorkspaceOnboardingController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('workspaces/create', [
            'options' => [
                'businessTypes' => WorkspaceOptions::businessTypes(),
                'countries' => WorkspaceOptions::countryOptions(),
                'currencies' => WorkspaceOptions::currencyOptions(),
                'timezones' => WorkspaceOptions::timezoneOptions(),
                'locales' => WorkspaceOptions::localeOptions(),
            ],
            'defaults' => [
                'country_code' => 'US',
                'default_currency' => 'USD',
                'timezone' => 'UTC',
                'locale' => 'en-US',
            ],
        ]);
    }

    public function store(StoreWorkspaceRequest $request, CreateWorkspace $createWorkspace): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var array{
         *     name: string,
         *     slug?: string|null,
         *     business_type?: string|null,
         *     country_code: string,
         *     default_currency: string,
         *     timezone: string,
         *     locale: string,
         * } $validated
         */
        $validated = $request->validated();

        $workspace = $createWorkspace->handle(
            creator: $user,
            input: $validated,
            ipAddress: $request->ip(),
        );

        $request->session()->put('active_workspace_slug', $workspace->slug);

        return to_route('workspace.dashboard', [
            'workspace' => $workspace->slug,
        ])->with('status', 'Workspace created.');
    }
}
