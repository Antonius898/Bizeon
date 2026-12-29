<?php

namespace App\Http\Requests\Workspaces;

use App\Domain\Workspaces\Enums\WorkspaceRole;
use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Models\WorkspaceMembership;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkspaceMembershipRoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');
        $membership = $this->route('membership');

        if ($user === null || ! $workspace instanceof Workspace || ! $membership instanceof WorkspaceMembership) {
            return false;
        }

        abort_if($membership->workspace_id !== $workspace->id, 404);

        return $user->can('updateRole', [$membership, $workspace]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::enum(WorkspaceRole::class)],
        ];
    }
}
