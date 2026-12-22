<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Payment;
use App\Models\PsychologistProfile;
use App\Models\User;
use App\Services\ClicToPayClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Mockery\MockInterface;
use Tests\TestCase;

class ClickToPayReturnTest extends TestCase
{
    use RefreshDatabase;

    public function test_repeated_starts_reuse_the_same_private_checkout(): void
    {
        config(['services.clictopay.base_url' => 'https://gateway.example/payment/rest']);
        [$patient, , $appointment] = $this->makePendingAppointment();
        $url = 'https://gateway.example/checkout';
        $this->mock(ClicToPayClient::class, function (MockInterface $mock) use ($url) {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('amountToMinorUnits')->andReturn(120000);
            $mock->shouldReceive('currencyToIso4217Numeric')->andReturn('788');
            $mock->shouldReceive('register')->once()->andReturn(['orderId' => 'registered', 'formUrl' => $url]);
        });
        $this->actingAs($patient);
        $this->post(route('appointments.pay', $appointment))->assertRedirect($url);
        $this->post(route('appointments.pay', $appointment))->assertRedirect($url);
        $payment = Payment::sole();
        $this->assertSame('registered', $payment->transaction_id);
        $this->assertStringStartsWith('APT-'.$appointment->id.'-', $payment->gateway_order_number);
        $this->assertNotSame($url, $payment->getRawOriginal('checkout_url'));
        $this->assertArrayNotHasKey('checkout_url', $payment->toArray());

        config(['services.clictopay.base_url' => 'https://other.example/payment/rest']);
        $this->post(route('appointments.pay', $appointment))->assertSessionHasErrors('payment');
        $this->assertSame('pending', Payment::sole()->status);
    }

    public function test_only_sandbox_checkouts_can_be_retired_on_environment_switch(): void
    {
        [$patient, , $appointment] = $this->makePendingAppointment();
        $test = 'https://test.clictopay.com';
        $live = 'https://ipay.clictopay.com';
        $this->mock(ClicToPayClient::class, function (MockInterface $mock) use ($test, $live) {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('amountToMinorUnits')->andReturn(120000);
            $mock->shouldReceive('currencyToIso4217Numeric')->andReturn('788');
            $mock->shouldReceive('register')->twice()->andReturn(
                ['orderId' => 'sandbox', 'formUrl' => $test.'/checkout'],
                ['orderId' => 'live', 'formUrl' => $live.'/checkout']
            );
        });
        $this->actingAs($patient);
        $pay = route('appointments.pay', $appointment);
        config(['services.clictopay.base_url' => $test.'/payment/rest']);
        $this->post($pay)->assertRedirect($test.'/checkout');
        $this->travel(1)->second();
        config(['services.clictopay.base_url' => $live.'/payment/rest']);
        $this->post($pay)->assertRedirect($live.'/checkout');
        $this->assertDatabaseHas('payments', ['transaction_id' => 'sandbox', 'status' => 'failed', 'checkout_url' => null]);
        config(['services.clictopay.base_url' => $test.'/payment/rest']);
        $this->post($pay)->assertSessionHasErrors('payment');
        $this->assertDatabaseHas('payments', ['transaction_id' => 'live', 'status' => 'pending']);
    }

    public function test_access_denied_does_not_block_the_next_registration(): void
    {
        [$patient, , $appointment] = $this->makePendingAppointment();
        $url = 'https://gateway.example/checkout';
        $this->mock(ClicToPayClient::class, function (MockInterface $mock) use ($url) {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('amountToMinorUnits')->andReturn(120000);
            $mock->shouldReceive('currencyToIso4217Numeric')->andReturn('788');
            $mock->shouldReceive('register')->twice()->andReturn(
                ['errorCode' => '5', 'errorMessage' => 'Access denied'],
                ['orderId' => 'registered', 'formUrl' => $url]
            );
        });
        $this->actingAs($patient);
        $this->post(route('appointments.pay', $appointment))->assertSessionHasErrors('payment');
        $this->assertSame('failed', Payment::sole()->status);
        $this->travel(1)->second();
        $this->post(route('appointments.pay', $appointment))->assertRedirect($url);
    }

    public function test_an_uncertain_registration_remains_reserved(): void
    {
        [$patient, , $appointment] = $this->makePendingAppointment();
        $this->mock(ClicToPayClient::class, function (MockInterface $mock) {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('amountToMinorUnits')->andReturn(120000);
            $mock->shouldReceive('currencyToIso4217Numeric')->andReturn('788');
            $mock->shouldReceive('register')->once()->andThrow(new \RuntimeException('Timeout'));
        });
        $this->actingAs($patient);
        $this->post(route('appointments.pay', $appointment))->assertSessionHasErrors('payment');
        $this->post(route('appointments.pay', $appointment))->assertSessionHasErrors('payment');
        $this->assertSame('pending', Payment::sole()->status);
    }

    public function test_declined_clicktopay_return_marks_payment_failed(): void
    {
        Mail::fake();

        [$patient, $psychologist, $appointment] = $this->makePendingAppointment();

        Payment::create([
            'appointment_id' => $appointment->id,
            'amount' => $appointment->price,
            'currency' => 'TND',
            'transaction_id' => 'gateway-order-declined',
            'provider' => 'clictopay',
            'status' => 'pending',
        ]);

        $this->mock(ClicToPayClient::class, function (MockInterface $mock) use ($appointment) {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('getOrderStatusExtended')
                ->once()
                ->with('gateway-order-declined')
                ->andReturn([
                    'orderNumber' => 'APT-'.$appointment->id.'-20260415220000',
                    'orderStatus' => 6,
                    'actionCode' => 5,
                    'errorCode' => 0,
                    'actionCodeDescription' => 'Authorization declined',
                    'errorMessage' => 'Declined',
                ]);
        });

        $response = $this->actingAs($patient)
            ->get(route('payments.clictopay.return', [
                'appointment' => $appointment->id,
                'orderId' => 'gateway-order-declined',
            ]));

        $response->assertRedirect(route('patient.appointments'));
        $response->assertSessionHasErrors('payment');

        $appointment->refresh();
        $payment = Payment::query()->where('appointment_id', $appointment->id)->firstOrFail();

        $this->assertSame('pending', $appointment->status);
        $this->assertSame('failed', $payment->status);
        $this->assertSame('Authorization declined', $payment->failure_reason);
    }

    public function test_successful_clicktopay_return_marks_appointment_paid_and_confirmed(): void
    {
        Mail::fake();

        [$patient, $psychologist, $appointment] = $this->makePendingAppointment();

        Payment::create([
            'appointment_id' => $appointment->id,
            'amount' => $appointment->price,
            'currency' => 'TND',
            'transaction_id' => 'gateway-order-success',
            'gateway_order_number' => 'APT-'.$appointment->id.'-20260415220500',
            'provider' => 'clictopay',
            'status' => 'pending',
        ]);

        $this->mock(ClicToPayClient::class, function (MockInterface $mock) use ($appointment) {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('amountToMinorUnits')->andReturn(120000);
            $mock->shouldReceive('currencyToIso4217Numeric')->andReturn('788');
            $mock->shouldReceive('getOrderStatusExtended')
                ->twice()
                ->with('gateway-order-success')
                ->andReturn([
                    'amount' => 120000,
                    'currency' => '788',
                    'orderNumber' => 'APT-'.$appointment->id.'-20260415220500',
                    'orderStatus' => 2,
                    'actionCode' => 0,
                    'errorCode' => 0,
                    'actionCodeDescription' => 'Request processed successfully',
                    'errorMessage' => 'Success',
                ]);
        });

        $response = $this->actingAs($patient)
            ->get(route('payments.clictopay.return', [
                'appointment' => $appointment->id,
                'orderId' => 'gateway-order-success',
            ]));

        $response->assertRedirect(route('patient.appointments'));
        $response->assertSessionHas('status', __('appointments.payment_success_confirmed'));

        $appointment->refresh();
        $payment = Payment::query()->where('appointment_id', $appointment->id)->firstOrFail();

        $this->assertSame('confirmed', $appointment->status);
        $this->assertSame('paid', $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->get(route('payments.clictopay.fail', [$appointment, 'orderId' => 'gateway-order-success']))
            ->assertRedirect(route('patient.appointments'));
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertDatabaseCount('payments', 1);
        $this->assertDatabaseCount('appointment_sessions', 1);
    }

    public function test_only_matching_registered_orders_can_confirm_an_appointment(): void
    {
        Mail::fake();
        [$patient, , $appointment] = $this->makePendingAppointment();
        $url = route('payments.clictopay.return', [$appointment, 'orderId' => 'registered-id']);
        $this->actingAs(User::factory()->create(['role' => 'PATIENT']))->get($url)->assertForbidden();
        $this->actingAs($patient);
        $status = ['orderNumber' => 'expected', 'amount' => 120000, 'currency' => '788', 'orderStatus' => 2, 'actionCode' => 0];
        $this->mock(ClicToPayClient::class, function (MockInterface $mock) use ($status) {
            $mock->shouldReceive('isConfigured')->andReturnTrue();
            $mock->shouldReceive('amountToMinorUnits')->with(120, 'TND')->andReturn(120000);
            $mock->shouldReceive('currencyToIso4217Numeric')->with('TND')->andReturn('788');
            $mock->shouldReceive('getOrderStatusExtended')->with('registered-id')->andReturn(
                $status, ['orderNumber' => 'different'] + $status, ['amount' => 1] + $status,
                ['currency' => '978'] + $status, ['amount' => null] + $status, ['orderStatus' => 1] + $status
            );
        });
        $this->get($url)->assertSessionHasErrors('payment');
        $this->assertDatabaseCount('payments', 0);
        $payment = Payment::create([
            'appointment_id' => $appointment->id, 'amount' => 120, 'currency' => 'TND',
            'transaction_id' => 'registered-id', 'gateway_order_number' => 'expected',
            'provider' => 'clictopay', 'status' => 'pending',
        ]);
        for ($i = 0; $i < 5; $i++) {
            $this->get($url)->assertSessionHasErrors('payment');
            $this->assertSame('pending', $payment->fresh()->status);
            $this->assertSame('pending', $appointment->fresh()->status);
        }
        $this->assertDatabaseCount('appointment_sessions', 0);
    }

    /**
     * @return array{0:User,1:User,2:Appointment}
     */
    private function makePendingAppointment(): array
    {
        $patient = User::factory()->create([
            'role' => 'PATIENT',
        ]);

        $psychologist = User::factory()->create([
            'role' => 'PSYCHOLOGIST',
        ]);

        PsychologistProfile::create([
            'user_id' => $psychologist->id,
            'first_name' => 'Nora',
            'last_name' => 'Smith',
            'languages' => ['fr'],
            'phone' => '+21612345678',
            'date_of_birth' => '1988-04-02',
            'cv' => 'psychologists/test-cv.pdf',
            'country' => 'Tunisia',
            'city' => 'Tunis',
            'bio' => 'Test psychologist biography.',
            'price_per_session' => 120,
            'is_approved' => true,
        ]);

        $appointment = Appointment::create([
            'patient_id' => $patient->id,
            'psychologist_id' => $psychologist->id,
            'booking_for' => 'self',
            'scheduled_start' => now()->addDays(2)->startOfHour(),
            'scheduled_end' => now()->addDays(2)->startOfHour()->addHour(),
            'status' => 'pending',
            'price' => 120,
            'currency' => 'TND',
        ]);

        return [$patient, $psychologist, $appointment];
    }
}
