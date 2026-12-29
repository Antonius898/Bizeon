<?php

namespace App\Http\Requests\Workspaces;

use App\Domain\Workspaces\Models\Workspace;
use App\Domain\Workspaces\Support\WorkspaceOptions;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkspaceProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $workspace = $this->route('workspace');

        if ($user === null || ! $workspace instanceof Workspace) {
            return false;
        }

        return $user->can('update', $workspace);
    }

    protected function prepareForValidation(): void
    {
        $country = $this->input('country_code');
        $businessType = $this->input('business_type');

        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'business_type' => is_string($businessType) && trim($businessType) === '' ? null : $businessType,
            'country_code' => is_string($country) ? strtoupper(trim($country)) : $country,
            'timezone' => is_string($this->input('timezone')) ? trim($this->input('timezone')) : $this->input('timezone'),
            'locale' => is_string($this->input('locale')) ? trim($this->input('locale')) : $this->input('locale'),
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'business_type' => ['nullable', 'string', Rule::in(WorkspaceOptions::businessTypeValues())],
            'country_code' => [
                'required',
                'string',
                'size:2',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! WorkspaceOptions::isValidCountryCode($value)) {
                        $fail('Please select a valid country code.');
                    }
                },
            ],
            'timezone' => [
                'required',
                'string',
                'max:64',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! WorkspaceOptions::isValidTimezone($value)) {
                        $fail('Please select a valid IANA timezone.');
                    }
                },
            ],
            'locale' => [
                'required',
                'string',
                'max:35',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! WorkspaceOptions::isValidLocale($value)) {
                        $fail('Please select a valid locale.');
                    }
                },
            ],
        ];
    }
}
