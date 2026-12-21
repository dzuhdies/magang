<?php

namespace Database\Factories;

use App\Models\Attendance;
use App\Models\LeaveType;
use App\Models\StudentProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Attendance>
 */
class AttendanceFactory extends Factory
{
    protected $model = Attendance::class;

    public function definition(): array
    {
        return [
            'student_id' => StudentProfile::factory(),
            'date' => now()->toDateString(),
            'check_in_time' => '08:00:00',
            'punctuality_status' => 'Tepat Waktu',
            'check_out_time' => null,
            'work_type' => true,
            'attendance_status' => true,
            'check_in_photo' => '2026-06/absen_masuk_dummy.jpg',
            'check_in_latitude' => -7.983908,
            'check_in_longitude' => 112.621391,
            'is_permission' => false,
        ];
    }

    public function late(): static
    {
        return $this->state(fn (array $attributes) => [
            'check_in_time' => '08:30:00',
            'punctuality_status' => 'Terlambat',
        ]);
    }

    public function checkedOut(): static
    {
        return $this->state(fn (array $attributes) => [
            'check_out_time' => '16:00:00',
            'check_out_photo' => '2026-06/absen_keluar_dummy.jpg',
        ]);
    }

    public function onDate(string $date): static
    {
        return $this->state(fn (array $attributes) => ['date' => $date]);
    }

    public function permission(?LeaveType $leaveType = null): static
    {
        return $this->state(fn (array $attributes) => [
            'attendance_status' => false,
            'is_permission' => true,
            'check_in_time' => null,
            'check_in_photo' => null,
            'punctuality_status' => null,
            'leave_type_id' => $leaveType?->id ?? LeaveType::factory(),
            'leave_description' => 'Izin keperluan keluarga',
        ]);
    }
}
