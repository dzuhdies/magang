<?php

namespace Tests\Feature\Portal;

use App\Models\ApplicationMember;
use App\Models\Division;
use App\Models\InternshipApplication;
use App\Models\ParticipantProfile;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ApplicationPortalTest extends TestCase
{
    use RefreshDatabase;

    private function participant(array $profile = []): User
    {
        $user = User::factory()->calonPeserta()->create();
        ParticipantProfile::factory()->create(array_merge([
            'user_id' => $user->id,
        ], $profile));

        return $user;
    }

    private function pdfFile(string $name = 'berkas.pdf', int $kilobytes = 100): UploadedFile
    {
        return UploadedFile::fake()->create($name, $kilobytes, 'application/pdf');
    }

    public function test_participant_can_complete_profile_and_upload_cv(): void
    {
        $user = User::factory()->calonPeserta()->create();

        $this->actingAs($user)
            ->post('/pendaftaran/profile', [
                'full_name' => 'Ani Rahmawati',
                'institution' => 'Universitas Brawijaya',
                'major' => 'Statistika',
                'phone' => '081234567890',
                'cv' => $this->pdfFile('cv-ani.pdf'),
                'portofolio_url' => 'https://example.com/portofolio',
            ])
            ->assertRedirect(route('pendaftaran.index', ['tab' => 'pendaftaran']))
            ->assertSessionHas('success');

        $profile = ParticipantProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('Ani Rahmawati', $profile->full_name);
        $this->assertSame('Universitas Brawijaya', $profile->institution);
        $this->assertSame('Statistika', $profile->major);
        $this->assertSame('081234567890', $profile->phone);
        $this->assertSame('https://example.com/portofolio', $profile->portofolio_url);
        $this->assertNotNull($profile->cv_path);
        Storage::disk('public')->assertExists($profile->cv_path);
    }

    public function test_profile_update_requires_cv_when_none_is_stored(): void
    {
        $user = User::factory()->calonPeserta()->create();

        $this->actingAs($user)
            ->from('/pendaftaran/profile')
            ->post('/pendaftaran/profile', [
                'full_name' => 'Ani Rahmawati',
                'institution' => 'Universitas Brawijaya',
                'major' => 'Statistika',
                'phone' => '081234567890',
            ])
            ->assertRedirect('/pendaftaran/profile')
            ->assertSessionHasErrors('cv');

        $this->assertDatabaseCount('participant_profiles', 0);
    }

    public function test_existing_cv_means_it_does_not_need_to_be_reuploaded(): void
    {
        $user = $this->participant([
            'full_name' => 'Ani Lama',
            'institution' => 'UB',
            'major' => 'Statistika',
            'phone' => '0811',
        ]);

        $this->actingAs($user)
            ->post('/pendaftaran/profile', [
                'full_name' => 'Ani Baru',
                'institution' => 'UB',
                'major' => 'Statistika',
                'phone' => '0812',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertSame('Ani Baru', $user->participantProfile->fresh()->full_name);
    }

    /**
     * @dataProvider invalidProfilePayloads
     */
    public function test_invalid_profile_input_is_rejected(array $payload, string $field): void
    {
        $user = $this->participant();

        $this->actingAs($user)
            ->from('/pendaftaran/profile')
            ->post('/pendaftaran/profile', $payload)
            ->assertSessionHasErrors($field);
    }

    public static function invalidProfilePayloads(): array
    {
        $valid = [
            'full_name' => 'Ani Rahmawati',
            'institution' => 'Universitas Brawijaya',
            'major' => 'Statistika',
            'phone' => '081234567890',
        ];

        return [
            'missing full name' => [array_diff_key($valid, ['full_name' => true]), 'nama_lengkap'],
            'missing institution' => [array_diff_key($valid, ['institution' => true]), 'asal_univ'],
            'missing major' => [array_diff_key($valid, ['major' => true]), 'jurusan'],
            'missing phone' => [array_diff_key($valid, ['phone' => true]), 'no_hp'],
            'invalid portfolio url' => [array_merge($valid, ['portofolio_url' => 'bukan-url']), 'portofolio_url'],
            'non pdf cv' => [array_merge($valid, ['cv' => UploadedFile::fake()->create('cv.docx', 50, 'application/msword')]), 'cv'],
        ];
    }

    public function test_incomplete_profile_is_redirected_to_profile_tab_when_applying(): void
    {
        $user = User::factory()->calonPeserta()->create();
        $division = Division::factory()->create();

        $this->actingAs($user)
            ->post('/pendaftaran', [
                'division_id' => $division->id,
                'start_date' => '2026-06-20',
                'end_date' => '2026-07-20',
            ])
            ->assertRedirect(route('pendaftaran.index', ['tab' => 'profile']))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('internship_applications', 0);
    }

    public function test_participant_can_submit_an_individual_application(): void
    {
        $user = $this->participant();
        $division = Division::factory()->create();

        $this->actingAs($user)
            ->post('/pendaftaran', [
                'division_id' => $division->id,
                'start_date' => '2026-06-20',
                'end_date' => '2026-07-20',
            ])
            ->assertRedirect(route('pendaftaran.index', ['tab' => 'status']))
            ->assertSessionHas('success');

        $application = InternshipApplication::firstOrFail();
        $this->assertSame($user->id, $application->leader_user_id);
        $this->assertSame($division->id, $application->division_id);
        $this->assertSame('individu', $application->type);
        $this->assertSame('pending', $application->status);
        $this->assertSame('2026-06-20', $application->start_date->toDateString());
        $this->assertSame('2026-07-20', $application->end_date->toDateString());
        $this->assertNull($application->group_name);

        $this->assertDatabaseHas('application_members', [
            'application_id' => $application->id,
            'user_id' => $user->id,
            'is_leader' => true,
        ]);
    }

    public function test_participant_can_submit_a_group_application_with_members(): void
    {
        $leader = $this->participant(['full_name' => 'Ketua Kelompok']);
        $division = Division::factory()->create();
        $memberA = $this->participant(['full_name' => 'Anggota A']);
        $memberB = $this->participant(['full_name' => 'Anggota B']);

        $this->actingAs($leader)
            ->post('/pendaftaran', [
                'division_id' => $division->id,
                'start_date' => '2026-06-20',
                'end_date' => '2026-07-20',
                'group_name' => 'Tim Statistik Hebat',
                'member_user_ids' => [$memberA->id, $memberB->id],
            ])
            ->assertRedirect(route('pendaftaran.index', ['tab' => 'status']))
            ->assertSessionHas('success');

        $application = InternshipApplication::with('members')->firstOrFail();
        $this->assertSame('kelompok', $application->type);
        $this->assertSame('Tim Statistik Hebat', $application->group_name);
        $this->assertCount(3, $application->members);
        $this->assertDatabaseHas('application_members', ['application_id' => $application->id, 'user_id' => $memberA->id, 'is_leader' => false]);
        $this->assertDatabaseHas('application_members', ['application_id' => $application->id, 'user_id' => $memberB->id, 'is_leader' => false]);
    }

    public function test_group_name_defaults_when_members_are_added_without_one(): void
    {
        $leader = $this->participant(['full_name' => 'Ketua Tanpa Nama']);
        $division = Division::factory()->create();
        $member = $this->participant();

        $this->actingAs($leader)
            ->post('/pendaftaran', [
                'division_id' => $division->id,
                'start_date' => '2026-06-20',
                'end_date' => '2026-07-20',
                'member_user_ids' => [$member->id],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Kelompok Ketua Tanpa Nama', InternshipApplication::firstOrFail()->group_name);
    }

    /**
     * @dataProvider invalidApplicationPayloads
     */
    public function test_invalid_application_input_is_rejected(array $overrides, string $field): void
    {
        $user = $this->participant();
        $division = Division::factory()->create();

        $payload = array_merge([
            'division_id' => $division->id,
            'start_date' => '2026-06-20',
            'end_date' => '2026-07-20',
        ], $overrides);

        $this->actingAs($user)
            ->from('/pendaftaran')
            ->post('/pendaftaran', $payload)
            ->assertSessionHasErrors($field);

        $this->assertDatabaseCount('internship_applications', 0);
    }

    public static function invalidApplicationPayloads(): array
    {
        return [
            'missing division' => [['division_id' => null], 'division_id'],
            'unknown division' => [['division_id' => 9999], 'division_id'],
            'start in the past' => [['start_date' => '2026-06-14'], 'start_date'],
            'end before or equal start' => [['start_date' => '2026-06-20', 'end_date' => '2026-06-20'], 'end_date'],
            'missing start' => [['start_date' => null], 'start_date'],
            'missing end' => [['end_date' => null], 'end_date'],
        ];
    }

    public function test_participant_with_an_active_application_cannot_apply_again(): void
    {
        $user = $this->participant();
        $division = Division::factory()->create();
        InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'division_id' => $division->id,
            'status' => 'pending',
            'start_date' => '2026-06-20',
            'end_date' => '2026-07-20',
        ]);

        $this->actingAs($user)
            ->from('/pendaftaran')
            ->post('/pendaftaran', [
                'division_id' => $division->id,
                'start_date' => '2026-06-20',
                'end_date' => '2026-07-20',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('internship_applications', 1);
    }

    public function test_member_with_an_active_application_blocks_group_submission(): void
    {
        $leader = $this->participant();
        $division = Division::factory()->create();
        $member = $this->participant();
        InternshipApplication::factory()->create([
            'leader_user_id' => $member->id,
            'division_id' => $division->id,
            'status' => 'pending',
            'start_date' => '2026-06-20',
            'end_date' => '2026-07-20',
        ]);

        $this->actingAs($leader)
            ->from('/pendaftaran')
            ->post('/pendaftaran', [
                'division_id' => $division->id,
                'start_date' => '2026-06-20',
                'end_date' => '2026-07-20',
                'member_user_ids' => [$member->id],
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('internship_applications', 1);
    }

    public function test_member_without_complete_profile_blocks_group_submission(): void
    {
        $leader = $this->participant();
        $division = Division::factory()->create();
        $member = User::factory()->calonPeserta()->create();

        $this->actingAs($leader)
            ->from('/pendaftaran')
            ->post('/pendaftaran', [
                'division_id' => $division->id,
                'start_date' => '2026-06-20',
                'end_date' => '2026-07-20',
                'member_user_ids' => [$member->id],
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('internship_applications', 0);
    }

    public function test_currently_active_student_cannot_apply_again(): void
    {
        $student = StudentProfile::factory()->active()->create();
        ParticipantProfile::factory()->create(['user_id' => $student->user_id]);
        $division = Division::factory()->create();

        $this->actingAs($student->user)
            ->from('/pendaftaran')
            ->post('/pendaftaran', [
                'division_id' => $division->id,
                'start_date' => '2026-06-20',
                'end_date' => '2026-07-20',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('internship_applications', 0);
    }

    public function test_quota_check_reports_available_and_full_divisions(): void
    {
        $division = Division::factory()->create(['quota' => 1]);
        $user = User::factory()->calonPeserta()->create();

        $this->actingAs($user)
            ->postJson('/pendaftaran/check-quota', [
                'division_id' => $division->id,
                'start_date' => '2026-06-15',
                'end_date' => '2026-06-20',
                'head_count' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('available', true)
            ->assertJsonPath('division_quota', 1);

        StudentProfile::factory()->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $this->actingAs($user)
            ->postJson('/pendaftaran/check-quota', [
                'division_id' => $division->id,
                'start_date' => '2026-06-15',
                'end_date' => '2026-06-20',
                'head_count' => 1,
            ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('available', false)
            ->assertJsonPath('max_occupied', 1);
    }

    public function test_quota_check_validates_required_fields(): void
    {
        $user = User::factory()->calonPeserta()->create();

        $this->actingAs($user)
            ->postJson('/pendaftaran/check-quota', [
                'start_date' => '2026-06-20',
                'end_date' => '2026-06-15',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['division_id', 'end_date']);
    }

    public function test_quota_check_logs_a_failure_when_the_division_is_full(): void
    {
        $division = Division::factory()->create(['quota' => 1]);
        $user = User::factory()->calonPeserta()->create();
        StudentProfile::factory()->create([
            'division_id' => $division->id,
            'start_date' => '2026-06-01',
            'end_date' => '2026-06-30',
        ]);

        $this->actingAs($user)
            ->postJson('/pendaftaran/check-quota', [
                'division_id' => $division->id,
                'start_date' => '2026-06-15',
                'end_date' => '2026-06-20',
            ])
            ->assertOk()
            ->assertJsonPath('available', false);

        $this->assertDatabaseHas('log_activities', [
            'action' => 'Cek Kuota Divisi (Penuh)',
            'status' => 'gagal',
        ]);
    }

    public function test_user_check_returns_eligible_members_and_rejects_other_cases(): void
    {
        $searcher = $this->participant();
        $candidate = $this->participant(['full_name' => 'Calon Anggota']);
        $staff = User::factory()->pegawai()->create();
        $activeStudent = StudentProfile::factory()->active()->create();
        $incomplete = User::factory()->calonPeserta()->create();
        ParticipantProfile::factory()->withoutCv()->create(['user_id' => $incomplete->id]);
        $busy = $this->participant();
        InternshipApplication::factory()->create([
            'leader_user_id' => $busy->id,
            'status' => 'pending',
            'start_date' => '2026-06-20',
            'end_date' => '2026-07-20',
        ]);

        $this->actingAs($searcher)
            ->postJson('/pendaftaran/check-user', ['identifier' => '@'.$candidate->username])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.nama_lengkap', 'Calon Anggota')
            ->assertJsonPath('data.cv_ready', true);

        $this->actingAs($searcher)
            ->postJson('/pendaftaran/check-user', ['identifier' => 'tidak_terdaftar_xyz'])
            ->assertNotFound()
            ->assertJsonPath('success', false);

        $this->actingAs($searcher)
            ->postJson('/pendaftaran/check-user', ['identifier' => $searcher->username])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->actingAs($searcher)
            ->postJson('/pendaftaran/check-user', ['identifier' => $staff->username])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->actingAs($searcher)
            ->postJson('/pendaftaran/check-user', ['identifier' => $activeStudent->user->username])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->actingAs($searcher)
            ->postJson('/pendaftaran/check-user', ['identifier' => $incomplete->username])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->actingAs($searcher)
            ->postJson('/pendaftaran/check-user', ['identifier' => $busy->username])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);
    }

    public function test_user_check_requires_an_identifier(): void
    {
        $searcher = $this->participant();

        $this->actingAs($searcher)
            ->postJson('/pendaftaran/check-user', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('identifier');
    }

    public function test_participant_can_cancel_their_pending_application(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'status' => 'pending',
        ]);
        ApplicationMember::factory()->leader()->create([
            'application_id' => $application->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->post("/pendaftaran/{$application->id}/cancel")
            ->assertRedirect(route('pendaftaran.index', ['tab' => 'pendaftaran']))
            ->assertSessionHas('success');

        $this->assertSame('cancelled', $application->fresh()->status);
    }

    public function test_approved_application_cannot_be_cancelled(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from('/pendaftaran')
            ->post("/pendaftaran/{$application->id}/cancel")
            ->assertSessionHas('error');

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_non_leader_cannot_cancel_an_application(): void
    {
        $leader = $this->participant();
        $member = $this->participant();
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $leader->id,
            'status' => 'pending',
        ]);
        ApplicationMember::factory()->create([
            'application_id' => $application->id,
            'user_id' => $member->id,
            'is_leader' => false,
        ]);

        $this->actingAs($member)
            ->post("/pendaftaran/{$application->id}/cancel")
            ->assertNotFound();

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_approved_participant_can_request_resignation_with_proof(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $user->id,
            'resignation_history' => [],
        ]);

        $this->actingAs($user)
            ->postJson("/pendaftaran/{$application->id}/undur-diri", [
                'resignation_reason' => 'Melanjutkan studi dan mendapat jadwal kuliah padat.',
                'resignation_proof' => $this->pdfFile('bukti.pdf'),
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('resignation_requested', $application->status);
        $this->assertSame('Melanjutkan studi dan mendapat jadwal kuliah padat.', $application->resignation_reason);
        $this->assertNotNull($application->resignation_proof);
        Storage::disk('public')->assertExists($application->resignation_proof);
        $this->assertSame('requested', $application->resignation_history[0]['action']);
        $this->assertNotNull($application->resignation_requested_at);
    }

    public function test_resignation_request_validates_reason_and_proof(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson("/pendaftaran/{$application->id}/undur-diri", [
                'resignation_reason' => 'pendek',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors(['reason', 'proof']);

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_resignation_request_is_only_allowed_for_approved_applications(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->from('/pendaftaran')
            ->post("/pendaftaran/{$application->id}/undur-diri", [
                'resignation_reason' => 'Alasan yang cukup panjang untuk pengunduran diri.',
                'resignation_proof' => $this->pdfFile(),
            ])
            ->assertSessionHas('error');

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_participant_can_cancel_a_pending_resignation_request(): void
    {
        $user = $this->participant();
        Storage::disk('public')->put('undur_diri/bukti.pdf', 'proof-bytes');
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $user->id,
            'status' => 'resignation_requested',
            'resignation_reason' => 'Alasan yang cukup panjang untuk pengunduran diri.',
            'resignation_proof' => 'undur_diri/bukti.pdf',
            'resignation_requested_at' => now(),
            'resignation_history' => [],
        ]);

        $this->actingAs($user)
            ->postJson("/pendaftaran/{$application->id}/batal-undur-diri")
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('approved', $application->status);
        $this->assertNull($application->resignation_reason);
        $this->assertNull($application->resignation_proof);
        $this->assertNull($application->resignation_requested_at);
        Storage::disk('public')->assertMissing('undur_diri/bukti.pdf');
        $this->assertSame('cancelled', $application->resignation_history[0]['action']);
    }

    public function test_cancelling_resignation_when_not_requested_is_rejected(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson("/pendaftaran/{$application->id}/batal-undur-diri")
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_participant_can_accept_a_rescheduled_offer(): void
    {
        $user = $this->participant();
        $division = Division::factory()->create(['quota' => 5]);
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'division_id' => $division->id,
            'status' => 'rescheduled',
            'start_date' => '2026-07-01',
            'end_date' => '2026-08-01',
            'suggested_start_date' => '2026-07-15',
            'suggested_end_date' => '2026-08-15',
            'rescheduled_by' => User::factory()->admin()->create()->id,
        ]);
        ApplicationMember::factory()->leader()->create([
            'application_id' => $application->id,
            'user_id' => $user->id,
            'full_name' => 'Peserta Reschedule',
            'institution' => 'UB',
            'major' => 'Statistika',
            'phone' => '0812',
            'cv_path' => 'cv.pdf',
        ]);

        $this->actingAs($user)
            ->post("/pendaftaran/{$application->id}/accept-reschedule")
            ->assertRedirect(route('pendaftaran.index', ['tab' => 'status']))
            ->assertSessionHas('success');

        $application->refresh();
        $this->assertSame('approved', $application->status);
        $this->assertSame('2026-07-15', $application->start_date->toDateString());
        $this->assertSame('2026-08-15', $application->end_date->toDateString());
        $this->assertSame('siswa', $user->fresh()->role);
        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $user->id,
            'division_id' => $division->id,
        ]);
    }

    public function test_accepting_a_reschedule_is_rejected_when_quota_is_full(): void
    {
        $user = $this->participant();
        $division = Division::factory()->create(['quota' => 1]);
        StudentProfile::factory()->create([
            'division_id' => $division->id,
            'start_date' => '2026-07-01',
            'end_date' => '2026-08-31',
        ]);
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'division_id' => $division->id,
            'status' => 'rescheduled',
            'suggested_start_date' => '2026-07-15',
            'suggested_end_date' => '2026-08-15',
        ]);
        ApplicationMember::factory()->leader()->create([
            'application_id' => $application->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->from('/pendaftaran')
            ->post("/pendaftaran/{$application->id}/accept-reschedule")
            ->assertSessionHas('error');

        $this->assertSame('rescheduled', $application->fresh()->status);
        $this->assertSame('calon_peserta', $user->fresh()->role);
    }

    public function test_accepting_a_reschedule_when_not_rescheduled_is_rejected(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'status' => 'pending',
        ]);

        $this->actingAs($user)
            ->from('/pendaftaran')
            ->post("/pendaftaran/{$application->id}/accept-reschedule")
            ->assertSessionHas('error');

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_participant_can_reject_a_rescheduled_offer_with_a_reason(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'status' => 'rescheduled',
            'suggested_start_date' => '2026-07-15',
            'suggested_end_date' => '2026-08-15',
        ]);
        ApplicationMember::factory()->leader()->create([
            'application_id' => $application->id,
            'user_id' => $user->id,
        ]);

        $this->actingAs($user)
            ->postJson("/pendaftaran/{$application->id}/reject-reschedule", [
                'rejection_reason' => 'Jadwal bentrok dengan semester baru.',
            ])
            ->assertOk()
            ->assertJsonPath('success', true);

        $application->refresh();
        $this->assertSame('rejected', $application->status);
        $this->assertSame('Jadwal bentrok dengan semester baru.', $application->applicant_rejection_reason);
    }

    public function test_rejecting_a_reschedule_requires_a_reason(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'status' => 'rescheduled',
        ]);

        $this->actingAs($user)
            ->postJson("/pendaftaran/{$application->id}/reject-reschedule", [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonValidationErrors('reason');

        $this->assertSame('rescheduled', $application->fresh()->status);
    }

    public function test_rejecting_a_reschedule_requires_a_rescheduled_application(): void
    {
        $user = $this->participant();
        $application = InternshipApplication::factory()->create([
            'leader_user_id' => $user->id,
            'status' => 'approved',
        ]);

        $this->actingAs($user)
            ->postJson("/pendaftaran/{$application->id}/reject-reschedule", [
                'rejection_reason' => 'Jadwal tidak cocok.',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('success', false);

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_participant_cannot_act_on_another_users_application(): void
    {
        $owner = $this->participant();
        $intruder = $this->participant();
        $application = InternshipApplication::factory()->approved()->create([
            'leader_user_id' => $owner->id,
        ]);

        $this->actingAs($intruder)
            ->postJson("/pendaftaran/{$application->id}/undur-diri", [
                'resignation_reason' => 'Alasan yang cukup panjang untuk pengunduran diri.',
                'resignation_proof' => $this->pdfFile(),
            ])
            ->assertNotFound();

        $this->assertSame('approved', $application->fresh()->status);
    }

    public function test_participant_index_page_renders(): void
    {
        $user = $this->participant();

        $this->actingAs($user)
            ->get('/pendaftaran')
            ->assertOk();
    }

    public function test_landing_page_renders_for_guests_and_redirects_authenticated_users(): void
    {
        $this->get('/')->assertOk();

        $student = StudentProfile::factory()->active()->create();

        $this->actingAs($student->user)
            ->get('/')
            ->assertRedirect(route('siswa.absen.form'));
    }
}
