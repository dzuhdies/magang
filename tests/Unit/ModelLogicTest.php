<?php

namespace Tests\Unit;

use App\Helpers\LogHelper;
use App\Models\ApplicationMember;
use App\Models\Attendance;
use App\Models\Division;
use App\Models\InternshipApplication;
use App\Models\Logbook;
use App\Models\StudentMonthlyProgress;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ModelLogicTest extends TestCase
{
    use RefreshDatabase;

    public function test_division_occupancy_counts_active_students_and_approved_applications_without_double_counting(): void
    {
        $division = Division::factory()->create(['quota' => 3]);

        $memberUser = User::factory()->siswa()->create();
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $memberUser->id,
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);
        ApplicationMember::factory()->leader()->create([
            'application_id' => $application->id,
            'user_id' => $memberUser->id,
        ]);
        StudentProfile::factory()->create([
            'user_id' => $memberUser->id,
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        StudentProfile::factory()->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $this->assertSame(2, $division->getOccupiedOnDate('2026-06-15'));
        $this->assertSame(1, $division->remaining_quota);
        $this->assertSame(2, $division->current_occupied);
    }

    public function test_division_availability_flags_dates_where_quota_would_be_exceeded(): void
    {
        $division = Division::factory()->create(['quota' => 2]);
        StudentProfile::factory()->count(2)->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-10',
            'end_date' => '2026-06-20',
        ]);

        $result = $division->checkAvailability('2026-06-10', '2026-06-12', 1);

        $this->assertFalse($result['available']);
        $this->assertFalse($result['tersedia']);
        $this->assertSame(2, $result['max_occupied']);
        $this->assertSame(0, $result['min_remaining_quota']);
        $this->assertCount(3, $result['full_dates']);
        $this->assertSame('2026-06-10', $result['full_dates'][0]['tanggal']);
    }

    public function test_division_availability_is_open_when_there_is_enough_room(): void
    {
        $division = Division::factory()->create(['quota' => 3]);
        StudentProfile::factory()->count(2)->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-10',
            'end_date' => '2026-06-20',
        ]);

        $result = $division->checkAvailability('2026-06-10', '2026-06-12', 1);

        $this->assertTrue($result['available']);
        $this->assertSame(2, $result['max_occupied']);
        $this->assertSame(1, $result['min_remaining_quota']);
        $this->assertSame(0, $result['division_quota'] - $result['max_occupied'] - $result['min_remaining_quota']);
        $this->assertSame([], $result['full_dates']);
    }

    public function test_division_quota_accessor_maps_backward_compatible_attributes(): void
    {
        $division = Division::factory()->create([
            'name' => 'Divisi Statistik Sosial',
            'description' => 'Mengolah data sosial.',
            'quota' => 4,
        ]);

        $this->assertSame('Divisi Statistik Sosial', $division->nama_divisi);
        $this->assertSame('Mengolah data sosial.', $division->deskripsi);
        $this->assertSame(4, $division->kuota);
        $this->assertSame('Divisi Statistik Sosial', $division->fresh()->nama_divisi);
    }

    public function test_attendance_work_duration_is_formatted_in_hours_and_minutes(): void
    {
        $full = new Attendance([
            'check_in_time' => '08:00:00',
            'check_out_time' => '16:30:00',
        ]);
        $this->assertSame('8 jam 30 menit', $full->work_duration);
        $this->assertSame('8 jam 30 menit', $full->durasi_kerja);

        $lessThanAnHour = new Attendance([
            'check_in_time' => '08:00:00',
            'check_out_time' => '08:45:00',
        ]);
        $this->assertSame('0 jam 45 menit', $lessThanAnHour->work_duration);

        $open = new Attendance([
            'check_in_time' => '08:00:00',
            'check_out_time' => null,
        ]);
        $this->assertNull($open->work_duration);
    }

    public function test_student_profile_lists_each_internship_month_inclusively(): void
    {
        $profile = new StudentProfile([
            'start_date' => '2026-06-15',
            'end_date' => '2026-08-03',
        ]);

        $months = $profile->getInternshipMonths();

        $this->assertCount(3, $months);
        $this->assertSame([
            'index' => 1,
            'year' => 2026,
            'month' => 6,
        ], array_intersect_key($months[0], array_flip(['index', 'year', 'month'])));
        $this->assertSame(7, $months[1]['month']);
        $this->assertSame(8, $months[2]['month']);
        $this->assertSame(3, $months[2]['index']);
        $this->assertNotEmpty($months[0]['name']);
    }

    public function test_student_profile_returns_no_months_without_a_complete_period(): void
    {
        $this->assertSame([], (new StudentProfile(['start_date' => '2026-06-15']))->getInternshipMonths());
        $this->assertSame([], (new StudentProfile(['end_date' => '2026-06-15']))->getInternshipMonths());
        $this->assertSame([], (new StudentProfile)->getInternshipMonths());
    }

    public function test_monthly_progress_exposes_status_labels_and_file_sizes(): void
    {
        $approved = new StudentMonthlyProgress([
            'status' => StudentMonthlyProgress::STATUS_APPROVED,
            'year' => 2026,
            'month' => 6,
            'file_size' => 2048,
        ]);
        $this->assertSame('Disetujui (ACC)', $approved->status_label);
        $this->assertSame('2 KB', $approved->file_size_formatted);
        $this->assertStringContainsString('Juni', $approved->formatted_month);

        $rejected = new StudentMonthlyProgress(['status' => StudentMonthlyProgress::STATUS_REJECTED, 'file_size' => 0]);
        $this->assertSame('Perlu Perbaikan', $rejected->status_label);
        $this->assertSame('0 B', $rejected->file_size_formatted);

        $pending = new StudentMonthlyProgress(['status' => StudentMonthlyProgress::STATUS_PENDING, 'file_size' => 1048576]);
        $this->assertSame('Menunggu Verifikasi', $pending->status_label);
        $this->assertSame('1 MB', $pending->file_size_formatted);
    }

    public function test_logbook_status_and_editability_accessors(): void
    {
        $approved = new Logbook(['date' => '2026-06-15', 'status' => Logbook::STATUS_APPROVED]);
        $this->assertTrue($approved->isApproved());
        $this->assertFalse($approved->isRejected());
        $this->assertSame('Disetujui', $approved->status_label);
        $this->assertSame('2026-06-16', $approved->editable_until->toDateString());
        $this->assertTrue($approved->isDateStillEditable());
        $this->assertFalse($approved->isEditableByStudent());

        $pending = new Logbook(['date' => '2026-06-15', 'status' => Logbook::STATUS_PENDING]);
        $this->assertFalse($pending->isApproved());
        $this->assertSame('Menunggu Review', $pending->status_label);
        $this->assertTrue($pending->isEditableByStudent());

        $rejected = new Logbook(['date' => '2026-06-13', 'status' => Logbook::STATUS_REJECTED]);
        $this->assertTrue($rejected->isRejected());
        $this->assertSame('Ditolak', $rejected->status_label);
        $this->assertFalse($rejected->isDateStillEditable());
        $this->assertFalse($rejected->isEditableByStudent());
    }

    public function test_log_helper_converts_ipv6_addresses_deterministically(): void
    {
        $this->assertSame('127.0.0.1', LogHelper::convertIpv6ToIpv4('::1'));
        $this->assertSame('127.0.0.1', LogHelper::convertIpv6ToIpv4('localhost'));
        $this->assertSame('192.168.1.10', LogHelper::convertIpv6ToIpv4('::ffff:192.168.1.10'));

        $first = LogHelper::convertIpv6ToIpv4('2001:db8::1');
        $second = LogHelper::convertIpv6ToIpv4('2001:db8::1');
        $this->assertSame($first, $second);
        $this->assertNotFalse(filter_var($first, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4));
        $this->assertStringStartsWith('100.', $first);
    }

    public function test_log_helper_prefers_forwarded_ipv4_over_ipv6_remote_address(): void
    {
        $request = Request::create('/', 'GET');
        $request->headers->set('X-Forwarded-For', '203.0.113.5, 10.0.0.1');
        $request->server->set('REMOTE_ADDR', '::1');

        $this->assertSame('203.0.113.5', LogHelper::getIpv4($request));

        $cloudflare = Request::create('/', 'GET');
        $cloudflare->headers->set('CF-Pseudo-IPv4', '198.51.100.7');
        $cloudflare->headers->set('X-Forwarded-For', '203.0.113.5');
        $this->assertSame('198.51.100.7', LogHelper::getIpv4($cloudflare));
    }

    public function test_log_helper_converts_an_ipv6_only_request_to_a_stable_ipv4(): void
    {
        $request = Request::create('/', 'GET');
        $request->server->set('REMOTE_ADDR', '2001:db8::1');
        $request->headers->remove('X-Forwarded-For');

        $ip = LogHelper::getIpv4($request);

        $this->assertSame(LogHelper::convertIpv6ToIpv4('2001:db8::1'), $ip);
        $this->assertNotFalse(filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4));
    }
}
