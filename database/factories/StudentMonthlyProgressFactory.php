<?php

namespace Database\Factories;

use App\Models\StudentMonthlyProgress;
use App\Models\StudentProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\StudentMonthlyProgress>
 */
class StudentMonthlyProgressFactory extends Factory
{
    protected $model = StudentMonthlyProgress::class;

    public function definition(): array
    {
        return [
            'student_id' => StudentProfile::factory(),
            'year' => (int) now()->year,
            'month' => (int) now()->month,
            'file_path' => 'progress/dummy.pdf',
            'file_name' => 'Laporan Bulanan.pdf',
            'file_size' => 204800,
            'status' => StudentMonthlyProgress::STATUS_PENDING,
            'notes' => 'Laporan bulanan',
        ];
    }

    public function forPeriod(int $year, int $month): static
    {
        return $this->state(fn (array $attributes) => [
            'year' => $year,
            'month' => $month,
        ]);
    }

    public function approved(?int $reviewedBy = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StudentMonthlyProgress::STATUS_APPROVED,
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(?int $reviewedBy = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => StudentMonthlyProgress::STATUS_REJECTED,
            'feedback' => 'Lengkapi bukti kegiatan.',
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => now(),
        ]);
    }
}
