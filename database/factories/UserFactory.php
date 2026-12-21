<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\User>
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
            'username' => 'user'.fake()->unique()->numberBetween(1000, 999999999),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => 'calon_peserta',
            'remember_token' => Str::random(10),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'admin']);
    }

    public function pegawai(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'pegawai']);
    }

    public function siswa(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'siswa']);
    }

    public function calonPeserta(): static
    {
        return $this->state(fn (array $attributes) => ['role' => 'calon_peserta']);
    }
}
