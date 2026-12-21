<?php

namespace Tests\Feature\Progress;

use App\Models\StudentMonthlyProgress;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MonthlyProgressTest extends TestCase
{
    use RefreshDatabase;

    private function uploadFile(string $name = 'laporan.pdf', int $kilobytes = 100)
    {
        return UploadedFile::fake()->create($name, $kilobytes, 'application/pdf');
    }

    public function test_student_can_upload_monthly_progress_and_it_starts_pending(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $response = $this->actingAs($student->user)
            ->post('/siswa/progres/upload', [
                'year' => 2026,
                'month' => 6,
                'file' => $this->uploadFile(),
                'notes' => 'Laporan bulan Juni',
            ], ['Accept' => 'application/json']);

        $response->assertOk()->assertJsonPath('success', true);

        $progress = StudentMonthlyProgress::firstOrFail();
        $this->assertSame($student->id, $progress->student_id);
        $this->assertSame(2026, $progress->year);
        $this->assertSame(6, $progress->month);
        $this->assertSame('laporan.pdf', $progress->file_name);
        $this->assertSame(StudentMonthlyProgress::STATUS_PENDING, $progress->status);
        $this->assertSame('Laporan bulan Juni', $progress->notes);
        Storage::disk('public')->assertExists($progress->file_path);
    }

    public function test_upload_redirects_back_to_progress_tab_for_form_requests(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->post('/siswa/progres/upload', [
                'year' => 2026,
                'month' => 6,
                'file' => $this->uploadFile(),
            ])
            ->assertRedirect(route('siswa.absen.form', ['tab' => 'progres']))
            ->assertSessionHas('success');
    }

    /**
     * @dataProvider invalidProgressPayloads
     */
    public function test_invalid_progress_upload_is_rejected(array $payload, string $field): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->post('/siswa/progres/upload', $payload, ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('student_monthly_progress', 0);
    }

    public static function invalidProgressPayloads(): array
    {
        return [
            'missing year' => [['month' => 6, 'file' => 'auto'], 'year'],
            'missing month' => [['year' => 2026, 'file' => 'auto'], 'month'],
            'invalid month' => [['year' => 2026, 'month' => 13, 'file' => 'auto'], 'month'],
            'missing file' => [['year' => 2026, 'month' => 6], 'file'],
        ];
    }

    public function test_progress_upload_rejects_non_document_files_and_oversized_files(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->post('/siswa/progres/upload', [
                'year' => 2026,
                'month' => 6,
                'file' => UploadedFile::fake()->create('catatan.txt', 10, 'text/plain'),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->actingAs($student->user)
            ->post('/siswa/progres/upload', [
                'year' => 2026,
                'month' => 6,
                'file' => $this->uploadFile('raksasa.pdf', 10241),
            ], ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('student_monthly_progress', 0);
    }

    public function test_reuploading_resets_approval_and_replaces_the_old_file(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Storage::disk('public')->put('progress/'.$student->id.'/old.pdf', 'old-bytes');

        $progress = StudentMonthlyProgress::factory()
            ->for($student, 'student')
            ->forPeriod(2026, 6)
            ->approved()
            ->create([
                'file_path' => 'progress/'.$student->id.'/old.pdf',
                'feedback' => 'Sudah bagus',
            ]);

        $this->actingAs($student->user)
            ->post('/siswa/progres/upload', [
                'year' => 2026,
                'month' => 6,
                'file' => $this->uploadFile('revisi.pdf'),
            ], ['Accept' => 'application/json'])
            ->assertOk();

        $progress->refresh();
        $this->assertSame(StudentMonthlyProgress::STATUS_PENDING, $progress->status);
        $this->assertNull($progress->feedback);
        $this->assertNull($progress->reviewed_by);
        $this->assertNull($progress->reviewed_at);
        $this->assertSame('revisi.pdf', $progress->file_name);
        Storage::disk('public')->assertMissing('progress/'.$student->id.'/old.pdf');
        Storage::disk('public')->assertExists($progress->file_path);
    }

    public function test_student_can_download_their_own_progress_file(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Storage::disk('public')->put('progress/'.$student->id.'/laporan.pdf', 'pdf-bytes');
        $progress = StudentMonthlyProgress::factory()->for($student, 'student')->create([
            'file_path' => 'progress/'.$student->id.'/laporan.pdf',
            'file_name' => 'Laporan Juni.pdf',
        ]);

        $this->actingAs($student->user)
            ->get("/siswa/progres/{$progress->id}/download")
            ->assertOk()
            ->assertDownload('Laporan Juni.pdf');
    }

    public function test_student_cannot_download_another_students_progress_file(): void
    {
        $owner = StudentProfile::factory()->active()->create();
        $intruder = StudentProfile::factory()->active()->create();
        Storage::disk('public')->put('progress/'.$owner->id.'/laporan.pdf', 'pdf-bytes');
        $progress = StudentMonthlyProgress::factory()->for($owner, 'student')->create([
            'file_path' => 'progress/'.$owner->id.'/laporan.pdf',
        ]);

        $this->actingAs($intruder->user)
            ->get("/siswa/progres/{$progress->id}/download")
            ->assertForbidden();
    }

    public function test_supervisor_can_download_a_students_progress_file(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = StudentProfile::factory()->active()->create();
        Storage::disk('public')->put('progress/'.$student->id.'/laporan.pdf', 'pdf-bytes');
        $progress = StudentMonthlyProgress::factory()->for($student, 'student')->create([
            'file_path' => 'progress/'.$student->id.'/laporan.pdf',
            'file_name' => 'Laporan.pdf',
        ]);

        $this->actingAs($pegawai)
            ->get("/siswa/progres/{$progress->id}/download")
            ->assertOk()
            ->assertDownload('Laporan.pdf');
    }

    public function test_admin_can_download_a_students_progress_file(): void
    {
        $admin = User::factory()->admin()->create();
        $student = StudentProfile::factory()->active()->create();
        Storage::disk('public')->put('progress/'.$student->id.'/laporan.pdf', 'pdf-bytes');
        $progress = StudentMonthlyProgress::factory()->for($student, 'student')->create([
            'file_path' => 'progress/'.$student->id.'/laporan.pdf',
            'file_name' => 'Laporan.pdf',
        ]);

        $this->actingAs($admin)
            ->get("/siswa/progres/{$progress->id}/download")
            ->assertOk()
            ->assertDownload('Laporan.pdf');
    }

    public function test_applicant_cannot_download_a_students_progress_file(): void
    {
        $applicant = User::factory()->calonPeserta()->create();
        $student = StudentProfile::factory()->active()->create();
        Storage::disk('public')->put('progress/'.$student->id.'/laporan.pdf', 'pdf-bytes');
        $progress = StudentMonthlyProgress::factory()->for($student, 'student')->create([
            'file_path' => 'progress/'.$student->id.'/laporan.pdf',
        ]);

        $this->actingAs($applicant)
            ->get("/siswa/progres/{$progress->id}/download")
            ->assertForbidden();
    }

    public function test_download_returns_not_found_when_the_file_is_missing(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $progress = StudentMonthlyProgress::factory()->for($student, 'student')->create([
            'file_path' => 'progress/'.$student->id.'/hilang.pdf',
        ]);

        $this->actingAs($student->user)
            ->get("/siswa/progres/{$progress->id}/download")
            ->assertNotFound();
    }

    public function test_supervisor_can_approve_a_progress_file(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $progress = StudentMonthlyProgress::factory()->create();

        $this->actingAs($pegawai)
            ->postJson("/pegawai/progres/{$progress->id}/approve")
            ->assertOk()
            ->assertJsonPath('success', true);

        $progress->refresh();
        $this->assertSame(StudentMonthlyProgress::STATUS_APPROVED, $progress->status);
        $this->assertSame($pegawai->id, $progress->reviewed_by);
        $this->assertNotNull($progress->reviewed_at);
    }

    public function test_supervisor_rejecting_progress_requires_feedback(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $progress = StudentMonthlyProgress::factory()->create();

        $this->actingAs($pegawai)
            ->postJson("/pegawai/progres/{$progress->id}/reject", [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['message']);

        $this->assertSame(StudentMonthlyProgress::STATUS_PENDING, $progress->fresh()->status);
    }

    public function test_supervisor_can_request_revision_with_feedback(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $progress = StudentMonthlyProgress::factory()->create();

        $this->actingAs($pegawai)
            ->postJson("/pegawai/progres/{$progress->id}/reject", [
                'feedback' => '  Lampirkan bukti kegiatan mingguan.  ',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $progress->refresh();
        $this->assertSame(StudentMonthlyProgress::STATUS_REJECTED, $progress->status);
        $this->assertSame('Lampirkan bukti kegiatan mingguan.', $progress->feedback);
        $this->assertSame($pegawai->id, $progress->reviewed_by);
    }

    public function test_student_cannot_approve_their_own_progress_file(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $progress = StudentMonthlyProgress::factory()->for($student, 'student')->create();

        $this->actingAs($student->user)
            ->post("/pegawai/progres/{$progress->id}/approve")
            ->assertRedirect('/siswa/absen');

        $this->assertSame(StudentMonthlyProgress::STATUS_PENDING, $progress->fresh()->status);
    }

    public function test_student_progress_data_lists_each_internship_month_and_its_status(): void
    {
        $student = StudentProfile::factory()->active()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);
        StudentMonthlyProgress::factory()->for($student, 'student')->forPeriod(2026, 6)->approved()->create();

        $this->actingAs($student->user)
            ->getJson('/siswa/progres/data')
            ->assertOk()
            ->assertJsonPath('total_months', 1)
            ->assertJsonPath('total_uploaded', 1)
            ->assertJsonPath('total_approved', 1)
            ->assertJsonPath('months.0.status', 'approved');
    }

    public function test_supervisor_progress_endpoint_returns_the_students_months(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = StudentProfile::factory()->active()->create([
            'full_name' => 'Rina Kusuma',
            'start_date' => '2026-06-01',
            'end_date' => '2026-07-31',
        ]);

        $this->actingAs($pegawai)
            ->getJson("/pegawai/siswa/{$student->id}/progres")
            ->assertOk()
            ->assertJsonPath('student_name', 'Rina Kusuma')
            ->assertJsonPath('total_months', 2)
            ->assertJsonPath('months.0.status', 'not_uploaded');
    }
}
