<?php

namespace Database\Factories\Domain\Workspaces;

use App\Domain\Workspaces\Enums\WorkspaceStatus;
use App\Domain\Workspaces\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    /** @var class-string<Workspace> */
    protected $model = Workspace::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'business_type' => fake()->randomElement(['retail', 'wholesale', 'retail_and_wholesale', null]),
            'country_code' => 'US',
            'default_currency' => 'USD',
            'timezone' => 'UTC',
            'locale' => 'en-US',
            'status' => WorkspaceStatus::Active,
        ];
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => WorkspaceStatus::Suspended,
        ]);
    }

    public function pendingDeletion(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => WorkspaceStatus::PendingDeletion,
        ]);
    }
}
