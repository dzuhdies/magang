<?php

namespace Database\Factories;

use App\Models\Building;
use App\Models\Division;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\EmployeeProfile>
 */
class EmployeeProfileFactory extends Factory
{
    protected $model = EmployeeProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->pegawai(),
            'full_name' => fake()->name(),
            'building_id' => Building::factory(),
            'division_id' => Division::factory(),
        ];
    }

    public function withoutDivision(): static
    {
        return $this->state(fn (array $attributes) => ['division_id' => null]);
    }
}
