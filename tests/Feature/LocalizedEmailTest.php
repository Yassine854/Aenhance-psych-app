<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\User;
use App\Services\AppointmentMailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class LocalizedEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_verification_email_uses_the_interface_language_and_saves_the_preference(): void
    {
        $user = User::factory()->unverified()->create(['locale' => 'en']);

        $this->actingAs($user)
            ->withUnencryptedCookie('interface_locale', 'ar')
            ->post(route('language.update'))
            ->assertNoContent();
        $this->assertSame('ar', $user->fresh()->locale);

        $this->post(route('verification.send'))->assertSessionHas('status', 'verification-link-sent');

        $email = $this->emailAt(0);
        $this->assertSame('تحقّق من عنوان بريدك الإلكتروني', $email->getSubject());
        $this->assertStringContainsString('dir="rtl"', $email->getHtmlBody());
        $this->assertStringContainsString('جميع الحقوق محفوظة.', $email->getHtmlBody());
    }

    public function test_password_reset_uses_the_guest_page_language(): void
    {
        $user = User::factory()->create(['locale' => 'ar']);

        $this->withUnencryptedCookie('interface_locale', 'fr')
            ->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors();

        $email = $this->emailAt(0);
        $this->assertSame('Réinitialisation du mot de passe', $email->getSubject());
        $this->assertStringContainsString('Ce lien de réinitialisation expire', $email->getHtmlBody());
        $this->assertStringContainsString('lang="fr"', $email->getHtmlBody());
        $this->assertSame('ar', $user->fresh()->locale);
    }

    public function test_appointment_emails_and_calendar_invites_use_each_recipient_language(): void
    {
        $patient = User::factory()->create(['role' => 'PATIENT', 'locale' => 'ar']);
        $psychologist = User::factory()->create(['role' => 'PSYCHOLOGIST', 'locale' => 'en']);
        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'psychologist_id' => $psychologist->id,
            'status' => 'confirmed',
            'price' => 60,
            'currency' => 'TND',
            'scheduled_start' => '2027-01-10 10:00:00',
            'scheduled_end' => '2027-01-10 11:00:00',
        ]);

        AppointmentMailService::sendConfirmed($appointment);
        $appointment->update(['status' => 'cancelled', 'canceled_by' => 'patient']);

        $expected = [
            [$patient, 'تأكيد الموعد رقم '.$appointment->id, 'تم تأكيد الموعد', 'REQUEST'],
            [$psychologist, 'Appointment confirmed #'.$appointment->id, 'Appointment confirmed', 'REQUEST'],
            [$patient, 'إلغاء الموعد رقم '.$appointment->id, 'تم إلغاء الموعد', 'CANCEL'],
            [$psychologist, 'Appointment cancelled #'.$appointment->id, 'Appointment cancelled', 'CANCEL'],
        ];

        foreach ($expected as $index => [$recipient, $subject, $title, $method]) {
            $email = $this->emailAt($index);
            $this->assertSame($recipient->email, $email->getTo()[0]->getAddress());
            $this->assertSame($subject, $email->getSubject());
            $this->assertStringContainsString('lang="'.$recipient->locale.'"', $email->getHtmlBody());
            $this->assertStringContainsString($title, $email->getHtmlBody());
            $calendar = $email->getAttachments()[0]->getBody();
            $this->assertStringContainsString('METHOD:'.$method, $calendar);
            $this->assertStringContainsString('SUMMARY:'.$title, $calendar);
        }
    }

    private function emailAt(int $index): Email
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()[$index]->getOriginalMessage();
    }
}
