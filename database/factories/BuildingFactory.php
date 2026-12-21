<?php

namespace Database\Factories;

use App\Models\Building;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Building>
 */
class BuildingFactory extends Factory
{
    protected $model = Building::class;

    public function definition(): array
    {
        return [
            'name' => 'Kantor '.fake()->unique()->city(),
            'latitude' => -7.983908,
            'longitude' => 112.621391,
            'radius_meter' => 100,
        ];
    }
}
