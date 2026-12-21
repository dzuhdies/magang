<?php

namespace Tests\Feature\Logbook;

use App\Models\Logbook;
use App\Models\Setting;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_submit_todays_logbook_as_pending_review(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->post('/siswa/logbook', [
                'date' => '2026-06-15',
                'activity' => 'Merekap data survei harga konsumen',
                'result' => 'Tabel rekap selesai',
            ])
            ->assertRedirect(route('siswa.absen.form', ['tab' => 'logbook', 'date' => '2026-06-15']))
            ->assertSessionHas('success');

        $logbook = Logbook::firstOrFail();
        $this->assertSame($student->id, $logbook->student_id);
        $this->assertSame('2026-06-15', $logbook->date->toDateString());
        $this->assertSame('Merekap data survei harga konsumen', $logbook->activity);
        $this->assertSame('Tabel rekap selesai', $logbook->result);
        $this->assertSame(Logbook::STATUS_PENDING, $logbook->status);
    }

    public function test_logbook_submission_returns_json_when_requested(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activity' => 'Mengolah data statistik',
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('logbook.status', Logbook::STATUS_PENDING);
    }

    public function test_logbook_is_auto_approved_when_review_is_disabled(): void
    {
        Setting::create(['key' => 'logbook_review_enabled', 'value' => '0']);
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activity' => 'Mengolah data statistik',
            ])
            ->assertOk()
            ->assertJsonPath('logbook.status', Logbook::STATUS_APPROVED);

        $this->assertNotNull(Logbook::firstOrFail()->reviewed_at);
    }

    /**
     * @dataProvider invalidLogbookPayloads
     */
    public function test_invalid_logbook_input_is_rejected(array $payload, string $field): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        $this->assertDatabaseCount('logbooks', 0);
    }

    public static function invalidLogbookPayloads(): array
    {
        $valid = [
            'date' => '2026-06-15',
            'activity' => 'Kegiatan yang valid',
        ];

        return [
            'missing date' => [array_diff_key($valid, ['date' => true]), 'date'],
            'bad date format' => [array_merge($valid, ['date' => '15-06-2026']), 'date'],
            'missing activity' => [array_diff_key($valid, ['activity' => true]), 'activity'],
            'activity too short' => [array_merge($valid, ['activity' => 'ab']), 'activity'],
            'activity too long' => [array_merge($valid, ['activity' => str_repeat('a', 2001)]), 'activity'],
            'result too long' => [array_merge($valid, ['result' => str_repeat('b', 2001)]), 'result'],
        ];
    }

    public function test_logbook_for_tomorrow_is_rejected(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-16',
                'activity' => 'Mencoba mengisi masa depan',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('logbooks', 0);
    }

    public function test_logbook_for_yesterday_is_still_editable(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-14',
                'activity' => 'Mengisi logbook kemarin',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('2026-06-14', Logbook::firstOrFail()->date->toDateString());
    }

    public function test_logbook_older_than_the_grace_period_is_locked(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-13',
                'activity' => 'Mencoba mengisi logbook kedaluwarsa',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('logbooks', 0);
    }

    public function test_logbook_outside_the_internship_period_is_rejected(): void
    {
        $student = StudentProfile::factory()->active()->create([
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-10',
        ]);

        $this->travelTo(\Carbon\Carbon::create(2026, 6, 15, 8, 0, 0, 'Asia/Jakarta'));

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-14',
                'activity' => 'Di luar periode magang',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertDatabaseCount('logbooks', 0);
    }

    public function test_student_can_update_their_pending_logbook_for_today(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $existing = Logbook::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'activity' => 'Kegiatan lama',
            'status' => Logbook::STATUS_PENDING,
        ]);

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activity' => 'Kegiatan yang sudah diperbaiki',
                'result' => 'Hasil baru',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseCount('logbooks', 1);
        $existing->refresh();
        $this->assertSame('Kegiatan yang sudah diperbaiki', $existing->activity);
        $this->assertSame('Hasil baru', $existing->result);
        $this->assertSame(Logbook::STATUS_PENDING, $existing->status);
    }

    public function test_approved_logbook_cannot_be_changed(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $approved = Logbook::factory()->for($student, 'student')->approved()->create([
            'date' => '2026-06-15',
            'activity' => 'Kegiatan yang sudah disetujui',
        ]);

        $this->actingAs($student->user)
            ->postJson('/siswa/logbook', [
                'date' => '2026-06-15',
                'activity' => 'Usaha mengubah',
            ])
            ->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame('Kegiatan yang sudah disetujui', $approved->fresh()->activity);
    }

    public function test_logbook_detail_returns_the_students_own_entry_with_editability_flags(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $other = StudentProfile::factory()->active()->create();

        $logbook = Logbook::factory()->for($student, 'student')->create([
            'date' => '2026-06-15',
            'status' => Logbook::STATUS_PENDING,
        ]);
        Logbook::factory()->for($other, 'student')->create(['date' => '2026-06-14']);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=2026-06-15')
            ->assertOk()
            ->assertJsonPath('exists', true)
            ->assertJsonPath('can_edit', true)
            ->assertJsonPath('logbook.id', $logbook->id);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=2026-06-14')
            ->assertOk()
            ->assertJsonPath('exists', false)
            ->assertJsonPath('can_edit', true);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=2026-06-16')
            ->assertOk()
            ->assertJsonPath('exists', false)
            ->assertJsonPath('is_future', true)
            ->assertJsonPath('can_edit', false);
    }

    public function test_approved_logbook_detail_is_not_editable(): void
    {
        $student = StudentProfile::factory()->active()->create();
        Logbook::factory()->for($student, 'student')->approved()->create([
            'date' => '2026-06-15',
        ]);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=2026-06-15')
            ->assertOk()
            ->assertJsonPath('exists', true)
            ->assertJsonPath('can_edit', false)
            ->assertJsonPath('lock_reason', 'Logbook sudah disetujui dan tidak dapat diubah lagi.');
    }

    public function test_logbook_detail_rejects_an_invalid_date(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/detail?date=bukan-tanggal')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');
    }

    public function test_monthly_logbook_status_only_includes_the_students_own_entries(): void
    {
        $student = StudentProfile::factory()->active()->create();
        $other = StudentProfile::factory()->active()->create();

        Logbook::factory()->for($student, 'student')->create(['date' => '2026-06-10']);
        Logbook::factory()->for($student, 'student')->approved()->create(['date' => '2026-06-11']);
        Logbook::factory()->for($student, 'student')->create(['date' => '2026-05-10']);
        Logbook::factory()->for($other, 'student')->create(['date' => '2026-06-10']);

        $this->actingAs($student->user)
            ->getJson('/siswa/logbook/bulan?bulan=6&tahun=2026')
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonFragment(['date' => '2026-06-10', 'status' => 'pending'])
            ->assertJsonFragment(['date' => '2026-06-11', 'status' => 'approved']);
    }

    public function test_supervisor_can_approve_a_pending_logbook(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $logbook = Logbook::factory()->create();

        $this->actingAs($pegawai)
            ->post("/pegawai/logbook/{$logbook->id}/approve")
            ->assertSessionHas('success');

        $logbook->refresh();
        $this->assertSame(Logbook::STATUS_APPROVED, $logbook->status);
        $this->assertSame($pegawai->id, $logbook->reviewed_by);
        $this->assertNotNull($logbook->reviewed_at);
    }

    public function test_supervisor_rejecting_a_logbook_requires_a_reason(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $logbook = Logbook::factory()->create();

        $this->actingAs($pegawai)
            ->post("/pegawai/logbook/{$logbook->id}/reject", [])
            ->assertSessionHasErrors('review_note');

        $this->assertSame(Logbook::STATUS_PENDING, $logbook->fresh()->status);
    }

    public function test_supervisor_can_reject_a_logbook_with_a_review_note(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $logbook = Logbook::factory()->create();

        $this->actingAs($pegawai)
            ->post("/pegawai/logbook/{$logbook->id}/reject", [
                'review_note' => '  Uraian kegiatan kurang rinci.  ',
            ])
            ->assertSessionHas('success');

        $logbook->refresh();
        $this->assertSame(Logbook::STATUS_REJECTED, $logbook->status);
        $this->assertSame('Uraian kegiatan kurang rinci.', $logbook->review_note);
        $this->assertSame($pegawai->id, $logbook->reviewed_by);
    }

    public function test_student_can_export_their_monthly_logbook(): void
    {
        $student = StudentProfile::factory()->active()->create(['full_name' => 'Budi Santoso']);
        Logbook::factory()->for($student, 'student')->create([
            'date' => '2026-06-10',
            'activity' => 'Kegiatan ekspor logbook',
        ]);

        $this->actingAs($student->user)
            ->get('/siswa/logbook/export?bulan=6&tahun=2026')
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Kegiatan ekspor logbook');
    }

    public function test_supervisor_can_export_a_students_monthly_logbook(): void
    {
        $pegawai = User::factory()->pegawai()->create();
        $student = StudentProfile::factory()->active()->create(['full_name' => 'Siti Aminah']);
        Logbook::factory()->for($student, 'student')->create([
            'date' => '2026-06-10',
            'activity' => 'Kegiatan ekspor oleh pegawai',
        ]);

        $this->actingAs($pegawai)
            ->get("/pegawai/siswa/{$student->id}/logbook/export?bulan=6&tahun=2026")
            ->assertOk()
            ->assertSee('Siti Aminah')
            ->assertSee('Kegiatan ekspor oleh pegawai');
    }

    public function test_logbook_page_redirects_to_the_attendance_logbook_tab(): void
    {
        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->get('/siswa/logbook?date=2026-06-14')
            ->assertRedirect(route('siswa.absen.form', ['tab' => 'logbook', 'date' => '2026-06-14']));
    }
}
