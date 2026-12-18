<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Notification;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PatientCancellationPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo(now()->startOfSecond());
    }

    private function booking(int $hours, string $status = 'confirmed', ?string $paymentStatus = 'paid'): array
    {
        $patient = User::factory()->create(['role' => 'PATIENT']);
        $psychologist = User::factory()->create(['role' => 'PSYCHOLOGIST']);
        $admin = User::factory()->create(['role' => 'ADMIN']);
        $start = now()->addHours($hours);
        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'psychologist_id' => $psychologist->id,
            'booking_for' => 'self',
            'scheduled_start' => $start,
            'scheduled_end' => $start->copy()->addHour(),
            'status' => $status,
            'price' => 120,
            'currency' => 'TND',
        ]);
        $payment = $paymentStatus ? Payment::create([
            'appointment_id' => $appointment->id,
            'amount' => 120,
            'currency' => 'TND',
            'provider' => 'clictopay',
            'transaction_id' => 'test-cancellation-'.$appointment->id,
            'status' => $paymentStatus,
            'paid_at' => $paymentStatus === 'paid' ? now() : null,
        ]) : null;

        return [$patient, $psychologist, $admin, $appointment, $payment];
    }

    public function test_exactly_48_hours_is_eligible_without_marking_payment_refunded(): void
    {
        [$patient, , $admin, $appointment, $payment] = $this->booking(48);
        $this->actingAs($patient)->deleteJson(route('appointments.destroy', $appointment))
            ->assertOk()->assertJson(['refund_due' => true, 'paid' => true]);
        $this->assertSame('cancelled', $appointment->fresh()->status);
        $this->assertSame('patient', $appointment->fresh()->canceled_by);
        $this->assertSame('paid', $payment->fresh()->status);
        $notice = Notification::where('user_id', $admin->id)->where('type', 'appointment')->latest('id')->firstOrFail();
        $this->assertTrue($notice->data['refund_due']);
        $this->actingAs($patient)->deleteJson(route('appointments.destroy', $appointment))
            ->assertUnprocessable();
        $this->assertSame(1, Notification::where('user_id', $admin->id)->where('type', 'appointment')->count());
    }

    public function test_late_cancellation_is_allowed_without_automatic_refund_entitlement(): void
    {
        [$patient, , , $appointment, $payment] = $this->booking(47);
        $this->actingAs($patient)->deleteJson(route('appointments.destroy', $appointment))
            ->assertOk()->assertJson(['refund_due' => false, 'paid' => true]);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('cancelled', $appointment->fresh()->status);
    }

    public function test_unpaid_pending_booking_can_be_cancelled(): void
    {
        [$patient, , , $appointment] = $this->booking(6, 'pending', null);
        $this->actingAs($patient)->deleteJson(route('appointments.destroy', $appointment))
            ->assertOk()->assertJson(['refund_due' => false, 'paid' => false]);
    }

    public function test_unresolved_payment_blocks_cancellation_and_preserves_booking(): void
    {
        [$patient, , , $appointment, $payment] = $this->booking(72, 'pending', 'pending');
        $this->actingAs($patient)->deleteJson(route('appointments.destroy', $appointment))
            ->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->assertSame('pending', $appointment->fresh()->status);
        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_past_booking_cannot_be_cancelled_online(): void
    {
        [$patient, , , $appointment] = $this->booking(-1);
        $this->actingAs($patient)->deleteJson(route('appointments.destroy', $appointment))
            ->assertUnprocessable();
        $this->assertSame('confirmed', $appointment->fresh()->status);
    }

    public function test_another_patient_and_generic_psychologist_routes_cannot_cancel(): void
    {
        [, $psychologist, , $appointment] = $this->booking(12);
        $other = User::factory()->create(['role' => 'PATIENT']);
        $this->actingAs($other)->deleteJson(route('appointments.destroy', $appointment))->assertForbidden();
        $this->actingAs($psychologist)->deleteJson(route('appointments.destroy', $appointment))->assertForbidden();
        $this->actingAs($psychologist)->patchJson(route('appointments.update', $appointment), ['status' => 'cancelled'])->assertForbidden();
        $this->assertSame('confirmed', $appointment->fresh()->status);
    }
}
