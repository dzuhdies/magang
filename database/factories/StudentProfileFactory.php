<?php

namespace Database\Factories;

use App\Models\Building;
use App\Models\Division;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StudentProfile>
 */
class StudentProfileFactory extends Factory
{
    protected $model = StudentProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->siswa(),
            'full_name' => fake()->name(),
            'institution' => fake()->company().' University',
            'major' => fake()->randomElement(['Informatika', 'Statistika', 'Akuntansi', 'Sistem Informasi']),
            'building_id' => Building::factory(),
            'division_id' => Division::factory(),
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
        ];
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'start_date' => now()->subWeek()->toDateString(),
            'end_date' => now()->addMonth()->toDateString(),
        ]);
    }

    public function upcoming(): static
    {
        return $this->state(fn (array $attributes) => [
            'start_date' => now()->addWeek()->toDateString(),
            'end_date' => now()->addMonths(2)->toDateString(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'start_date' => now()->subMonths(3)->toDateString(),
            'end_date' => now()->subDay()->toDateString(),
        ]);
    }

    public function wfhOn(string $start, string $end): static
    {
        return $this->state(fn (array $attributes) => [
            'wfh_start_date' => $start,
            'wfh_end_date' => $end,
            'wfh_notes' => 'WFH ditugaskan',
        ]);
    }
}
