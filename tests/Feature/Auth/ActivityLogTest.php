<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_successful_registration_is_logged(): void
    {
        $this->post('/register', [
            'username' => 'calon_log',
            'email' => 'calon_log@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertRedirect('/pendaftaran');

        $this->assertDatabaseHas('log_activities', [
            'user' => 'calon_log',
            'role' => 'calon_peserta',
            'status' => 'berhasil',
            'action' => 'Registrasi Berhasil',
            'ip_address' => '127.0.0.1',
        ]);
    }

    public function test_invalid_registration_is_logged_as_invalid_input(): void
    {
        $this->post('/register', [
            'username' => 'x',
            'email' => 'bukan-email',
            'password' => '123',
            'password_confirmation' => '456',
        ])->assertSessionHasErrors(['username', 'email', 'password']);

        $this->assertDatabaseHas('log_activities', [
            'role' => 'calon_peserta',
            'status' => 'salah_isi',
            'action' => 'Registrasi Gagal (Salah Isi)',
        ]);
    }

    public function test_successful_login_is_logged(): void
    {
        $user = User::factory()->admin()->create(['username' => 'admin_log']);

        $this->post('/login', [
            'username' => $user->username,
            'password' => 'password',
        ])->assertRedirect('/admin/dashboard');

        $this->assertDatabaseHas('log_activities', [
            'user' => 'admin_log',
            'role' => 'admin',
            'status' => 'berhasil',
            'action' => 'Login Berhasil',
        ]);
    }

    public function test_failed_login_for_an_existing_user_is_logged_with_its_role(): void
    {
        $user = User::factory()->siswa()->create(['username' => 'siswa_log']);

        $this->from('/login')->post('/login', [
            'username' => $user->username,
            'password' => 'password-salah',
        ])->assertRedirect('/login');

        $this->assertDatabaseHas('log_activities', [
            'user' => 'siswa_log',
            'role' => 'siswa',
            'status' => 'gagal',
            'action' => 'Login Gagal',
        ]);
    }

    public function test_failed_login_for_an_unknown_user_is_logged_as_guest(): void
    {
        $this->from('/login')->post('/login', [
            'username' => 'tidak_dikenal',
            'password' => 'password',
        ])->assertRedirect('/login');

        $this->assertDatabaseHas('log_activities', [
            'user' => 'tidak_dikenal',
            'role' => 'guest',
            'status' => 'gagal',
            'action' => 'Login Gagal',
        ]);
    }

    public function test_login_validation_failure_is_logged_as_invalid_input(): void
    {
        $this->post('/login', [
            'username' => 'tanpa_password',
            'password' => '',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseHas('log_activities', [
            'user' => 'tanpa_password',
            'role' => 'guest',
            'status' => 'salah_isi',
            'action' => 'Login Gagal (Salah Isi)',
        ]);
    }

    public function test_logout_is_logged_before_the_session_is_cleared(): void
    {
        $user = User::factory()->pegawai()->create(['username' => 'pegawai_log']);

        $this->actingAs($user)
            ->post('/logout')
            ->assertRedirect('/login');

        $this->assertDatabaseHas('log_activities', [
            'user' => 'pegawai_log',
            'role' => 'pegawai',
            'status' => 'berhasil',
            'action' => 'Logout',
        ]);
    }

    public function test_user_agent_is_recorded_on_activity_logs(): void
    {
        $user = User::factory()->pegawai()->create();

        $this->withHeader('User-Agent', 'TestAgent/1.0')
            ->post('/login', [
                'username' => $user->username,
                'password' => 'password',
            ]);

        $this->assertDatabaseHas('log_activities', [
            'action' => 'Login Berhasil',
            'user_agent' => 'TestAgent/1.0',
        ]);
    }
}
