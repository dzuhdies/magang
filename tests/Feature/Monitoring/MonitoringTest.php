<?php

namespace Tests\Feature\Monitoring;

use App\Models\Attendance;
use App\Models\EmployeeProfile;
use App\Models\InternshipApplication;
use App\Models\LogActivity;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Maatwebsite\Excel\Facades\Excel;
use Tests\TestCase;

class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_renders_with_students_and_staff(): void
    {
        $admin = User::factory()->admin()->create();
        $student = StudentProfile::factory()->active()->create(['full_name' => 'Dewi Lestari']);
        $pegawai = EmployeeProfile::factory()->create(['full_name' => 'Pak Joko']);
        InternshipApplication::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk()
            ->assertSee('Dewi Lestari')
            ->assertSee('Pak Joko');
    }

    public function test_admin_dashboard_renders_with_empty_database(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get('/admin/dashboard')
            ->assertOk();
    }

    public function test_supervisor_dashboard_only_lists_students_of_their_division(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $ownStudent = StudentProfile::factory()->active()->create([
            'division_id' => $employee->division_id,
            'full_name' => 'Siswa Divisi Sendiri',
        ]);
        $otherStudent = StudentProfile::factory()->active()->create([
            'full_name' => 'Siswa Divisi Lain',
        ]);

        $this->actingAs($employee->user)
            ->get('/pegawai/rekap-absensi')
            ->assertOk()
            ->assertSee('Siswa Divisi Sendiri')
            ->assertDontSee('Siswa Divisi Lain');
    }

    public function test_supervisor_dashboard_renders_with_no_students(): void
    {
        $employee = EmployeeProfile::factory()->create();

        $this->actingAs($employee->user)
            ->get('/pegawai/rekap-absensi')
            ->assertOk();
    }

    public function test_supervisor_dashboard_accepts_daily_monthly_and_range_filters(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $student = StudentProfile::factory()->active()->create([
            'division_id' => $employee->division_id,
            'full_name' => 'Siswa Terfilter',
        ]);
        Attendance::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'check_in_time' => '08:05:00',
        ]);

        $this->actingAs($employee->user)
            ->get('/pegawai/rekap-absensi?tanggal=2026-06-15')
            ->assertOk()
            ->assertSee('Siswa Terfilter');

        $this->actingAs($employee->user)
            ->get('/pegawai/rekap-absensi?dari=2026-06-01&ke=2026-06-30')
            ->assertOk()
            ->assertSee('Siswa Terfilter');

        $this->actingAs($employee->user)
            ->get('/pegawai/rekap-absensi?bulan=2026-06')
            ->assertOk()
            ->assertSee('Siswa Terfilter');
    }

    public function test_supervisor_can_view_attendance_history_of_their_own_student(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $student = StudentProfile::factory()->active()->create([
            'division_id' => $employee->division_id,
            'full_name' => 'Siswa Binaan',
        ]);
        Attendance::factory()->for($student, 'student')->onDate('2026-06-15')->create();

        $this->actingAs($employee->user)
            ->get("/pegawai/siswa/{$student->id}/riwayat-absensi")
            ->assertOk()
            ->assertSee('Siswa Binaan');
    }

    public function test_supervisor_cannot_view_history_of_a_student_from_another_division(): void
    {
        $employee = EmployeeProfile::factory()->create();
        $otherDivisionStudent = StudentProfile::factory()->active()->create();

        $this->actingAs($employee->user)
            ->get("/pegawai/siswa/{$otherDivisionStudent->id}/riwayat-absensi")
            ->assertForbidden();
    }

    public function test_supervisor_can_export_the_attendance_recap_to_excel(): void
    {
        Excel::fake();
        $employee = EmployeeProfile::factory()->create();
        StudentProfile::factory()->active()->create([
            'division_id' => $employee->division_id,
        ]);

        $this->actingAs($employee->user)
            ->get('/pegawai/rekap/export?bulan=2026-06')
            ->assertOk();

        Excel::assertDownloaded('rekap-absensi-pegawai-2026-06.xlsx');
    }

    public function test_admin_activity_log_renders_and_can_be_filtered_as_json(): void
    {
        $admin = User::factory()->admin()->create();
        LogActivity::create([
            'user' => 'budi',
            'role' => 'siswa',
            'status' => 'berhasil',
            'action' => 'Login Berhasil',
            'description' => 'Login dari kantor',
            'ip_address' => '10.0.0.1',
        ]);
        LogActivity::create([
            'user' => 'sari',
            'role' => 'pegawai',
            'status' => 'gagal',
            'action' => 'Approve Pendaftaran Gagal',
            'description' => 'Kuota penuh',
            'ip_address' => '10.0.0.2',
        ]);

        $this->actingAs($admin)->get(route('admin.log.index'))->assertOk();

        $this->actingAs($admin)
            ->getJson(route('admin.log.index').'?q=Login')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.action', 'Login Berhasil');

        $this->actingAs($admin)
            ->getJson(route('admin.log.index').'?status=gagal')
            ->assertOk()
            ->assertJsonPath('data.total', 1)
            ->assertJsonPath('data.data.0.user', 'sari');

        $this->actingAs($admin)
            ->getJson(route('admin.log.index').'?role=siswa&tanggal=2026-06-15')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $this->actingAs($admin)
            ->getJson(route('admin.log.index').'?user_id='.$admin->id)
            ->assertOk()
            ->assertJsonPath('data.total', 0);
    }

    public function test_admin_activity_log_uses_25_rows_when_per_page_is_not_allowed(): void
    {
        $admin = User::factory()->admin()->create();
        LogActivity::create([
            'user' => 'budi',
            'role' => 'siswa',
            'status' => 'berhasil',
            'action' => 'Login Berhasil',
        ]);

        $this->actingAs($admin)
            ->getJson(route('admin.log.index').'?per_page=999')
            ->assertOk()
            ->assertJsonPath('data.per_page', 25);
    }

    public function test_admin_activity_log_renders_with_no_entries(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.log.index'))
            ->assertOk();
    }
}
