<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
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
        $disk = Storage::fake('public');

        $registration = [
            'role' => 'PATIENT',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'patient_first_name' => 'Test',
            'patient_last_name' => 'User',
            'patient_date_of_birth' => '1990-01-01',
        ];

        $this->post('/register', $registration)->assertSessionHasErrors('consent_accepted');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => $registration['email']]);

        $consent = [
            'consent_accepted' => '1',
            'consent_language' => 'ar',
            'consent_version' => '2.2',
            'privacy_version' => '1.0',
        ];

        $this->post('/register', $registration + array_replace($consent, ['privacy_version' => '0.9']))
            ->assertSessionHasErrors('privacy_version');
        $this->assertGuest();

        $kernel = $this->app->make(Kernel::class);
        $image = UploadedFile::fake()->createWithContent('profile.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j81sAAAAASUVORK5CYII='
        ));
        $request = Request::create('/register', 'POST', $registration + $consent, ['interface_locale' => 'en'], [
            'patient_profile_image' => $image,
        ]);
        $response = $kernel->handle($request);

        $this->assertAuthenticated();
        TestResponse::fromBaseResponse($response)->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'test@example.com')->firstOrFail();
        $this->assertSame('en', $user->locale);
        $imagePath = $image->hashName('patient_profiles');
        $disk->assertExists($imagePath);
        $this->assertDatabaseHas('patient_profiles', [
            'user_id' => $user->id,
            'profile_image_url' => $disk->url($imagePath),
        ]);
        $this->assertDatabaseHas('registration_consents', [
            'user_id' => $user->id,
            'language' => 'ar',
            'consent_version' => '2.2',
            'privacy_version' => '1.0',
            'source' => 'web',
        ]);
        $this->assertTrue($user->needsEmailVerification());
        Notification::assertNothingSent();

        $kernel->terminate($request, $response);

        Notification::assertSentTo($user, VerifyEmail::class, fn (VerifyEmail $notification) =>
            $notification->toMail($user)->subject === 'Verify Email Address'
        );
        $this->get('/patient/appointments')->assertRedirect(route('verification.notice'));
    }
}
