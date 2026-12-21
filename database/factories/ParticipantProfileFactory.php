<?php

namespace Database\Factories;

use App\Models\ParticipantProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ParticipantProfile>
 */
class ParticipantProfileFactory extends Factory
{
    protected $model = ParticipantProfile::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->calonPeserta(),
            'full_name' => fake()->name(),
            'institution' => fake()->company().' University',
            'major' => fake()->randomElement(['Informatika', 'Statistika', 'Akuntansi']),
            'phone' => fake()->numerify('08##########'),
            'cv_path' => 'pendaftaran/cv/2026-06/cv_dummy.pdf',
        ];
    }

    public function withoutCv(): static
    {
        return $this->state(fn (array $attributes) => ['cv_path' => '']);
    }
}
