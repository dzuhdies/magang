<?php

namespace Tests\Feature\Auth;

use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_logs_in_with_username_and_lands_on_attendance_page(): void
    {
        $profile = StudentProfile::factory()->active()->create();

        $this->post('/login', [
            'username' => $profile->user->username,
            'password' => 'password',
        ])->assertRedirect('/siswa/absen');

        $this->assertAuthenticatedAs($profile->user);
    }

    public function test_user_can_log_in_with_email(): void
    {
        $user = User::factory()->admin()->create(['email' => 'admin@example.com']);

        $this->post('/login', [
            'username' => 'admin@example.com',
            'password' => 'password',
        ])->assertRedirect('/admin/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    public function test_each_role_is_redirected_to_its_own_home(): void
    {
        $this->post('/login', ['username' => User::factory()->admin()->create()->username, 'password' => 'password'])
            ->assertRedirect('/admin/dashboard');
        Auth::logout();

        $this->post('/login', ['username' => User::factory()->pegawai()->create()->username, 'password' => 'password'])
            ->assertRedirect('/pegawai/rekap-absensi');
        Auth::logout();

        $this->post('/login', ['username' => User::factory()->calonPeserta()->create()->username, 'password' => 'password'])
            ->assertRedirect('/pendaftaran');
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->siswa()->create();

        $this->from('/login')->post('/login', [
            'username' => $user->username,
            'password' => 'password-salah',
        ])->assertRedirect('/login')->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_repeated_failed_login_attempts_are_rate_limited(): void
    {
        $user = User::factory()->siswa()->create();

        foreach (range(1, 5) as $attempt) {
            $this->from('/login')->post('/login', [
                'username' => $user->username,
                'password' => 'password-salah',
            ])->assertRedirect('/login')->assertSessionHasErrors('username');
        }

        $this->from('/login')->post('/login', [
            'username' => $user->username,
            'password' => 'password-salah',
        ])->assertStatus(429);

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ])->assertStatus(429);

        $this->assertGuest();
    }

    public function test_unknown_account_is_rejected(): void
    {
        $this->from('/login')->post('/login', [
            'username' => 'tidak_terdaftar',
            'password' => 'password',
        ])->assertRedirect('/login')->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    /**
     * @dataProvider invalidLoginInputs
     */
    public function test_missing_login_fields_are_rejected(array $payload, string $field): void
    {
        $this->post('/login', $payload)->assertSessionHasErrors($field);

        $this->assertGuest();
    }

    public static function invalidLoginInputs(): array
    {
        return [
            'missing username' => [['username' => '', 'password' => 'password'], 'username'],
            'missing password' => [['username' => 'someone', 'password' => ''], 'password'],
        ];
    }

    public function test_student_whose_internship_has_ended_is_moved_to_alumni_and_redirected_to_history(): void
    {
        $profile = StudentProfile::factory()->expired()->create();

        $this->post('/login', [
            'username' => $profile->user->username,
            'password' => 'password',
        ])->assertRedirect(route('pendaftaran.index', ['tab' => 'history']));

        $this->assertSame('calon_peserta', $profile->user->fresh()->role);
    }

    public function test_student_whose_internship_has_not_started_is_redirected_to_status_tab(): void
    {
        $profile = StudentProfile::factory()->upcoming()->create();

        $this->post('/login', [
            'username' => $profile->user->username,
            'password' => 'password',
        ])->assertRedirect(route('pendaftaran.index', ['tab' => 'status']));

        $this->assertSame('siswa', $profile->user->fresh()->role);
    }

    public function test_logout_invalidates_the_session(): void
    {
        $user = User::factory()->pegawai()->create();

        $this->actingAs($user)->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
    }

    public function test_registered_guests_are_redirected_away_from_login_page(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)->get('/login')->assertRedirect('/admin/dashboard');
    }
}
