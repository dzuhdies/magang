<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_participant_can_register(): void
    {
        $response = $this->post('/register', [
            'username' => 'calon_01',
            'email' => 'Calon01@Example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $response->assertRedirect('/pendaftaran');
        $this->assertAuthenticated();

        $user = User::where('username', 'calon_01')->firstOrFail();
        $this->assertSame('calon_peserta', $user->role);
        $this->assertSame('calon01@example.com', $user->email);
        $this->assertTrue(Hash::check('rahasia123', $user->password));
    }

    public function test_duplicate_username_is_rejected(): void
    {
        User::factory()->create(['username' => 'calon_01']);

        $this->post('/register', [
            'username' => 'calon_01',
            'email' => 'baru@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'baru@example.com']);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'terdaftar@example.com']);

        $this->post('/register', [
            'username' => 'calon_02',
            'email' => 'terdaftar@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ])->assertSessionHasErrors('email');

        $this->assertDatabaseMissing('users', ['username' => 'calon_02']);
    }

    public function test_password_confirmation_must_match(): void
    {
        $this->post('/register', [
            'username' => 'calon_03',
            'email' => 'calon03@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'berbeda123',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['username' => 'calon_03']);
    }

    public function test_weak_password_is_rejected(): void
    {
        $this->post('/register', [
            'username' => 'calon_04',
            'email' => 'calon04@example.com',
            'password' => '12345',
            'password_confirmation' => '12345',
        ])->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['username' => 'calon_04']);
    }

    /**
     * @dataProvider invalidRegistrationInputs
     */
    public function test_invalid_registration_input_is_rejected(array $payload, string $field): void
    {
        $this->post('/register', $payload)->assertSessionHasErrors($field);

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public static function invalidRegistrationInputs(): array
    {
        $valid = [
            'username' => 'calon_valid',
            'email' => 'valid@example.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ];

        return [
            'missing username' => [array_merge($valid, ['username' => '']), 'username'],
            'username too short' => [array_merge($valid, ['username' => 'abc']), 'username'],
            'username with spaces' => [array_merge($valid, ['username' => 'calon satu']), 'username'],
            'missing email' => [array_merge($valid, ['email' => '']), 'email'],
            'malformed email' => [array_merge($valid, ['email' => 'bukan-email']), 'email'],
            'missing password' => [array_merge($valid, ['password' => '', 'password_confirmation' => '']), 'password'],
        ];
    }

    public function test_username_availability_endpoint_reports_available_and_taken_usernames(): void
    {
        User::factory()->create(['username' => 'sudah_ada']);

        $this->getJson('/register/check-username?username=belum_ada')
            ->assertOk()
            ->assertJson(['available' => true]);

        $this->getJson('/register/check-username?username=sudah_ada')
            ->assertOk()
            ->assertJson(['available' => false]);

        $this->getJson('/register/check-username?username=ab')
            ->assertOk()
            ->assertJson(['available' => false]);

        $this->getJson('/register/check-username?username=spasi tidak boleh')
            ->assertOk()
            ->assertJson(['available' => false]);
    }
}
