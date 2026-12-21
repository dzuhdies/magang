<?php

namespace Database\Factories;

use App\Models\Division;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Division>
 */
class DivisionFactory extends Factory
{
    protected $model = Division::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->bothify('Divisi ??? ####'),
            'description' => fake()->sentence(),
            'quota' => 5,
            'is_active' => true,
            'activities' => ['Entri data statistik', 'Rekap laporan harian'],
        ];
    }
}
