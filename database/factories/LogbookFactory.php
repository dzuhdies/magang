<?php

namespace Database\Factories;

use App\Models\Logbook;
use App\Models\StudentProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Logbook>
 */
class LogbookFactory extends Factory
{
    protected $model = Logbook::class;

    public function definition(): array
    {
        return [
            'student_id' => StudentProfile::factory(),
            'date' => now()->toDateString(),
            'activity' => fake()->sentence(6),
            'result' => fake()->sentence(4),
            'status' => Logbook::STATUS_PENDING,
        ];
    }

    public function onDate(string $date): static
    {
        return $this->state(fn (array $attributes) => ['date' => $date]);
    }

    public function approved(?int $reviewedBy = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Logbook::STATUS_APPROVED,
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => now(),
        ]);
    }

    public function rejected(?int $reviewedBy = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => Logbook::STATUS_REJECTED,
            'review_note' => 'Mohon lengkapi uraian kegiatan.',
            'reviewed_by' => $reviewedBy,
            'reviewed_at' => now(),
        ]);
    }
}
