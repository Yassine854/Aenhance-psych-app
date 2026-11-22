<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        Notification::fake();

        $response = $this->post('/register', [
            'role' => 'PATIENT',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'patient_first_name' => 'Test',
            'patient_last_name' => 'User',
            'patient_date_of_birth' => '1990-01-01',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertTrue($user->needsEmailVerification());
        Notification::assertSentTo($user, VerifyEmail::class);
        $this->get('/patient/appointments')->assertRedirect(route('verification.notice'));
    }
}
