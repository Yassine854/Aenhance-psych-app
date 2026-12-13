<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ManualPaymentAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class);
    }

    public function test_patient_cannot_confirm_and_mark_their_pending_appointment_paid(): void
    {
        $appointment = (new Appointment)->forceFill(['id' => 1, 'patient_id' => 2, 'status' => 'pending']);
        Route::bind('appointment', fn () => $appointment);
        $this->actingAs($this->userWithRole('PATIENT'))
            ->patchJson(route('appointments.update', 1), ['status' => 'confirmed'])
            ->assertForbidden();
        $this->assertSame('pending', $appointment->status);
    }

    public function test_only_admins_can_access_manual_payment_actions(): void
    {
        Route::bind('appointment', fn () => new Appointment);
        Route::bind('payment', fn () => new Payment);
        foreach (['PATIENT', 'PSYCHOLOGIST'] as $role) {
            $this->actingAs($this->userWithRole($role));
            $this->patchJson(route('admin.appointments.update', 1), ['status' => 'confirmed'])->assertForbidden();
            $this->patchJson(route('admin.payments.update', 1), ['status' => 'paid'])->assertForbidden();
        }
    }

    private function userWithRole(string $role): User
    {
        return (new User)->forceFill(['id' => 2, 'role' => $role, 'is_active' => 1, 'email_verified_at' => now()]);
    }
}
