<?php

namespace Database\Factories;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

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
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'outlet_id'    => null,
            'username'     => fake()->unique()->userName(),
            'email'        => fake()->unique()->safeEmail(),
            'password'     => static::$password ??= Hash::make('password123'),
            'nama_lengkap' => fake()->name(),
            'role'         => UserRole::Staff->value,
            'is_active'    => true,
        ];
    }

    public function owner(): static
    {
        return $this->state(fn () => [
            'role'      => UserRole::Owner->value,
            'outlet_id' => null,
        ]);
    }

    public function supervisor(): static
    {
        return $this->state(fn () => [
            'role' => UserRole::Supervisor->value,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn () => [
            'is_active' => false,
        ]);
    }
}
