<?php

namespace Database\Factories;

use App\Enums\AdminRole;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<Admin>
 */
class AdminFactory extends Factory
{
    /**
     * The model that this factory builds.
     *
     * @var class-string<Admin>
     */
    protected $model = Admin::class;

    /**
     * The current password being used by the factory.
     */
    protected static ?string $password = null;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $hasFake = function_exists('fake');

        return [
            'username' => $hasFake ? Str::replace('.', '_', fake()->unique()->userName()) : 'admin_'.Str::lower(Str::random(8)),
            'email' => $hasFake ? fake()->unique()->safeEmail() : 'admin_'.Str::lower(Str::random(8)).'@example.com',
            'first_name' => $hasFake ? fake()->firstName() : 'Admin',
            'last_name' => $hasFake ? fake()->lastName() : 'User',
            'phone' => null,
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => AdminRole::Admin,
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the admin is a super admin.
     */
    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => AdminRole::SuperAdmin,
        ]);
    }

    /**
     * Indicate that the admin is support staff.
     */
    public function support(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => AdminRole::Support,
        ]);
    }

    /**
     * Indicate that the admin account is inactive.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }

    /**
     * Indicate that the admin's email is unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
