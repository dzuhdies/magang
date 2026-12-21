<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Certificate>
 */
class CertificateFactory extends Factory
{
    protected $model = Certificate::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory()->calonPeserta(),
            'student_id' => StudentProfile::factory(),
            'certificate_number' => 'B-'.fake()->unique()->numerify('####').'/35730/KP.010/06/2026',
            'student_name' => fake()->name(),
            'institution' => fake()->company().' University',
            'division_name' => 'Divisi Statistik',
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->toDateString(),
            'issue_date' => now()->toDateString(),
            'predicate' => 'Sangat Baik',
            'signer_name' => 'Erny Fatma Setyoharini, S.E., M.Si.',
            'signer_position' => 'Kepala BPS Kota Malang',
            'status' => 'issued',
        ];
    }
}
