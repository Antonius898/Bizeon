<?php

namespace App\Http\Controllers\Settings;

use App\Domain\Workspaces\Models\AuditLog;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('settings/profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->fill($request->validated());

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile when no protected workspace records reference it.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            DB::transaction(function () use ($user): void {
                $lockedUser = User::query()
                    ->where('id', $user->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($lockedUser->workspaceMemberships()->exists()
                    || AuditLog::query()->where('actor_user_id', $lockedUser->id)->exists()) {
                    throw ValidationException::withMessages([
                        'account' => 'This account cannot be deleted while it is linked to workspace memberships or audit history.',
                    ]);
                }

                $lockedUser->delete();
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23503') {
                throw ValidationException::withMessages([
                    'account' => 'This account cannot be deleted while it is linked to workspace memberships or audit history.',
                ]);
            }

            throw $exception;
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
