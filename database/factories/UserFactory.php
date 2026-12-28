<?php

namespace Database\Factories;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state: an owner with password "password".
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'role' => Role::Client,
            'username' => fake()->unique()->userName(),
            'phone' => fake()->unique()->numerify('03######'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'password_set_at' => now(),
        ];
    }

    /**
     * Invited: has not created a password yet.
     */
    public function invited(): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => Hash::make(Str::random(40)),
            'password_set_at' => null,
        ]);
    }

    public function deactivated(): static
    {
        return $this->state(fn (array $attributes) => [
            'deactivated_at' => now(),
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::Admin,
        ]);
    }

    public function client(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::Client,
        ]);
    }

    public function concierge(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::Concierge,
        ]);
    }

    public function unionResponsible(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::UnionResponsible,
        ]);
    }

    public function tenant(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => Role::Tenant,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
