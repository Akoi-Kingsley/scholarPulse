<?php

namespace Database\Factories;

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
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'institution' => 'University of Cape Coast',
            'program_of_study' => 'B.Sc. Computer Science',
            'grading_system' => 'cgpa',
            'university_preset' => 'ucc',
            'current_level' => 200,
            'target_score' => 3.60,
            'onboarding_completed' => true,
            'remember_token' => Str::random(10),
        ];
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

    /**
     * Indicate that the user has not completed onboarding yet.
     */
    public function needsOnboarding(): static
    {
        return $this->state(fn (array $attributes) => [
            'institution' => null,
            'program_of_study' => null,
            'target_score' => null,
            'onboarding_completed' => false,
        ]);
    }
}
