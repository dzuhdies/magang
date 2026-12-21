<?php

namespace Database\Factories;

use App\Models\ApplicationMember;
use App\Models\InternshipApplication;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\ApplicationMember>
 */
class ApplicationMemberFactory extends Factory
{
    protected $model = ApplicationMember::class;

    public function definition(): array
    {
        return [
            'application_id' => InternshipApplication::factory(),
            'user_id' => User::factory()->calonPeserta(),
            'full_name' => fake()->name(),
            'institution' => fake()->company().' University',
            'major' => fake()->randomElement(['Informatika', 'Statistika', 'Akuntansi']),
            'phone' => fake()->numerify('08##########'),
            'cv_path' => 'pendaftaran/cv/2026-06/cv_dummy.pdf',
            'is_leader' => false,
        ];
    }

    public function leader(): static
    {
        return $this->state(fn (array $attributes) => ['is_leader' => true]);
    }
}
