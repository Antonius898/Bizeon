<?php

namespace App\Http\Requests\Workspaces;

use App\Domain\Workspaces\Support\WorkspaceOptions;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkspaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $slug = $this->input('slug');
        $country = $this->input('country_code');
        $currency = $this->input('default_currency');
        $businessType = $this->input('business_type');

        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'slug' => is_string($slug) ? (trim($slug) === '' ? null : trim($slug)) : $slug,
            'business_type' => is_string($businessType) && trim($businessType) === '' ? null : $businessType,
            'country_code' => is_string($country) ? strtoupper(trim($country)) : $country,
            'default_currency' => is_string($currency) ? strtoupper(trim($currency)) : $currency,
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
            'slug' => [
                'nullable',
                'string',
                'min:2',
                'max:64',
                'regex:'.WorkspaceOptions::SLUG_REGEX,
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (is_string($value) && WorkspaceOptions::isReservedSlug($value)) {
                        $fail('This workspace URL slug is reserved.');
                    }
                },
                Rule::unique('workspaces', 'slug'),
            ],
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
            'default_currency' => [
                'required',
                'string',
                'size:3',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! WorkspaceOptions::isValidCurrency($value)) {
                        $fail('Please select a supported ISO 4217 currency.');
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

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'slug.regex' => 'The workspace slug may only contain lowercase letters, numbers, and single hyphens between words.',
            'slug.unique' => 'This workspace URL slug is already taken.',
        ];
    }
}
