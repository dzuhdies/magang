<?php

namespace Database\Factories;

use App\Models\Division;
use App\Models\InternshipApplication;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\InternshipApplication>
 */
class InternshipApplicationFactory extends Factory
{
    protected $model = InternshipApplication::class;

    public function definition(): array
    {
        return [
            'leader_user_id' => User::factory()->calonPeserta(),
            'division_id' => Division::factory(),
            'type' => 'individu',
            'group_name' => null,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
            'status' => 'pending',
        ];
    }

    public function approved(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'approved',
            'approved_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'rejected',
            'approved_at' => now(),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => 'completed']);
    }

    public function forPeriod(string $start, string $end): static
    {
        return $this->state(fn (array $attributes) => [
            'start_date' => $start,
            'end_date' => $end,
        ]);
    }

    public function kelompok(string $name = 'Kelompok Magang'): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => 'kelompok',
            'group_name' => $name,
        ]);
    }
}
