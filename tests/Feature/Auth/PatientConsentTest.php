<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

class PatientConsentTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_can_view_withdraw_and_renew_registration_consent(): void
    {
        $patient = User::factory()->create(['role' => 'PATIENT']);
        DB::table('registration_consents')->insert([
            'user_id' => $patient->id,
            'consent_version' => '2.2',
            'privacy_version' => '1.0',
            'source' => 'web',
            'language' => 'fr',
            'accepted_at' => now(),
        ]);

        $this->actingAs($patient)->get(route('patient.consent'))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Patient/Account')
                ->has('consent.history', 1)
                ->where('consent.history.0.action', 'accepted'));

        $this->post(route('patient.consent.withdraw'))->assertSessionHasErrors('confirm_withdrawal');
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $this->post(route('patient.consent.withdraw'), ['confirm_withdrawal' => true])
                ->assertRedirect(route('patient.consent'));
        }
        $this->assertDatabaseCount('patient_consent_events', 1);
        $this->post(route('appointments.store'))->assertRedirect(route('patient.consent'));

        $this->post(route('patient.consent.accept'), [
            'consent_accepted' => true,
            'consent_language' => 'ar',
            'consent_version' => '2.2',
            'privacy_version' => '1.0',
        ])->assertRedirect(route('patient.consent'));
        $this->get(route('patient.consent'))->assertInertia(fn (AssertableInertia $page) => $page
            ->has('consent.history', 3)
            ->where('consent.history.0.action', 'accepted')
            ->where('consent.history.0.language', 'ar')
            ->where('consent.history.1.action', 'withdrawn')
            ->where('consent.history.2.language', 'fr'));
        $this->post(route('appointments.store'))->assertSessionHasErrors('psychologist_id');

        $other = User::factory()->create(['role' => 'PATIENT']);
        $this->actingAs($other)->get(route('patient.consent'))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('consent.history', 0));
    }
}
