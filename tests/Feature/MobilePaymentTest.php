<?php

namespace Tests\Feature;

use App\Models\MobilePayment;
use App\Services\ClicToPayClient;
use App\Services\SupabaseMobileBridge;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\TestCase;

class MobilePaymentTest extends TestCase
{
    use RefreshDatabase;

    private const PATIENT_ID = 'd60ff55e-ee0a-4b4f-b5b6-11f563b32d09';

    public function test_repeated_start_reuses_the_registered_order(): void
    {
        $bridge = $this->mock(SupabaseMobileBridge::class);
        $bridge->shouldReceive('getPayableAppointment')->with(42, self::PATIENT_ID)->twice()->andReturn([
            'psychologist_id' => 'psychologist',
        ]);
        $bridge->shouldReceive('getPsychologistPrice')->with('psychologist')->once()->andReturn('120.500');

        $client = $this->partialMock(ClicToPayClient::class);
        $client->shouldReceive('isConfigured')->once()->andReturnTrue();
        $client->shouldReceive('register')->once()->andReturnUsing(function (array $params) {
            $payment = MobilePayment::sole();
            $this->assertSame('registering', $payment->status);
            $this->assertSame($payment->merchant_order_number, $params['orderNumber']);
            $this->assertSame(120500, $params['amount']);

            return ['orderId' => 'gateway-order', 'formUrl' => 'https://example.test/payment'];
        });

        $paymentId = $this->startPayment()->assertOk()->assertJsonPath('status', 'pending')->json('payment_id');
        $this->startPayment()->assertOk()->assertJsonPath('payment_id', $paymentId);
        $this->assertDatabaseCount('mobile_payments', 1);
    }

    public function test_start_losing_the_registration_race_cannot_call_the_gateway(): void
    {
        $bridge = $this->mock(SupabaseMobileBridge::class);
        $bridge->shouldReceive('getPayableAppointment')->once()->andReturn(['psychologist_id' => 'psychologist']);
        $bridge->shouldReceive('getPsychologistPrice')->once()->andReturnUsing(function () {
            // The other request claims the appointment after this request reads it.
            $this->payment(['status' => 'registering', 'gateway_order_id' => null]);

            return '120.500';
        });
        $client = $this->partialMock(ClicToPayClient::class);
        $client->shouldReceive('isConfigured')->once()->andReturnTrue();
        $client->shouldNotReceive('register');

        $this->startPayment()->assertConflict()->assertJsonPath('error', 'payment_registration_in_progress');
        $this->assertDatabaseCount('mobile_payments', 1);
    }

    public function test_incomplete_registration_stays_reserved_for_reconciliation(): void
    {
        $bridge = $this->mock(SupabaseMobileBridge::class);
        $bridge->shouldReceive('getPayableAppointment')->once()->andReturn(['psychologist_id' => 'psychologist']);
        $bridge->shouldReceive('getPsychologistPrice')->once()->andReturn('120.500');
        $bridge->shouldNotReceive('failAppointment');
        $client = $this->partialMock(ClicToPayClient::class);
        $client->shouldReceive('isConfigured')->once()->andReturnTrue();
        $client->shouldReceive('register')->once()->andReturn(['formUrl' => 'https://example.test/payment']);

        $this->startPayment()->assertStatus(502);
        $this->startPayment()->assertConflict()->assertJsonPath('error', 'payment_registration_requires_reconciliation');
        $this->assertSame('registration_unknown', MobilePayment::sole()->status);
    }

    public function test_gateway_duplicate_reference_does_not_release_the_appointment(): void
    {
        $bridge = $this->mock(SupabaseMobileBridge::class);
        $bridge->shouldReceive('getPayableAppointment')->once()->andReturn(['psychologist_id' => 'psychologist']);
        $bridge->shouldReceive('getPsychologistPrice')->once()->andReturn('120.500');
        $bridge->shouldNotReceive('failAppointment');
        $client = $this->partialMock(ClicToPayClient::class);
        $client->shouldReceive('isConfigured')->once()->andReturnTrue();
        $client->shouldReceive('register')->once()->andReturn(['errorCode' => '1']);

        $this->startPayment()->assertStatus(502)->assertJsonPath('error', 'payment_registration_unknown');
        $this->assertSame('registration_unknown', MobilePayment::sole()->status);
    }

    public function test_callback_rejects_wrong_order_reference_amount_and_currency(): void
    {
        $payment = $this->payment(['status' => 'registration_unknown', 'gateway_order_id' => null]);
        $bridge = $this->mock(SupabaseMobileBridge::class);
        $bridge->shouldNotReceive('confirmAppointment');
        $bridge->shouldNotReceive('failAppointment');
        $client = $this->partialMock(ClicToPayClient::class);
        $client->shouldReceive('getOrderStatusExtended')->with('gateway-order')->times(3)->andReturn(
            ['orderNumber' => 'another-order'] + $this->gatewayStatus(),
            ['amount' => 120499] + $this->gatewayStatus(),
            ['currency' => '978'] + $this->gatewayStatus(),
        );

        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->gatewayCallback($payment)->assertBadRequest();
        }

        $this->assertSame('registration_unknown', $payment->refresh()->status);
        $this->assertNull($payment->gateway_order_id);
    }

    public function test_legacy_payment_requires_a_stored_gateway_order(): void
    {
        $payment = $this->payment([
            'registration_appointment_id' => null,
            'merchant_order_number' => null,
            'gateway_order_id' => null,
        ]);
        $bridge = $this->mock(SupabaseMobileBridge::class);
        $bridge->shouldReceive('confirmAppointment')->with(42)->once();
        $client = $this->partialMock(ClicToPayClient::class);
        $client->shouldReceive('getOrderStatusExtended')->once()->with('gateway-order')->andReturn($this->gatewayStatus());

        $this->gatewayCallback($payment)->assertBadRequest();
        $payment->update(['gateway_order_id' => 'gateway-order']);
        $this->gatewayCallback($payment)->assertOk();
        $this->assertSame('paid', $payment->refresh()->status);
    }

    public function test_only_verified_decline_releases_the_appointment(): void
    {
        $payment = $this->payment();
        $bridge = $this->mock(SupabaseMobileBridge::class);
        $bridge->shouldNotReceive('confirmAppointment');
        $bridge->shouldReceive('failAppointment')->with(42)->once();
        $client = $this->partialMock(ClicToPayClient::class);
        $client->shouldReceive('getOrderStatusExtended')->with('gateway-order')->times(3)->andReturn(
            ['orderStatus' => 0] + $this->gatewayStatus(),
            ['orderStatus' => 6, 'errorCode' => 1] + $this->gatewayStatus(),
            ['orderStatus' => 6, 'actionCode' => 5] + $this->gatewayStatus(),
        );

        $this->gatewayCallback($payment, 'fail')->assertAccepted();
        $this->assertSame('pending', $payment->refresh()->status);
        $this->gatewayCallback($payment, 'fail')->assertStatus(503);
        $this->assertSame('pending', $payment->refresh()->status);
        $this->gatewayCallback($payment, 'fail')->assertOk();
        $this->assertSame('failed', $payment->refresh()->status);
        $this->gatewayCallback($payment)->assertOk();
    }

    public function test_paid_order_recovers_from_failed_supabase_sync_without_reregistering(): void
    {
        $payment = $this->payment(['status' => 'registration_unknown', 'gateway_order_id' => null]);
        $bridge = $this->mock(SupabaseMobileBridge::class);
        $bridge->shouldNotReceive('failAppointment');
        $bridge->shouldReceive('confirmAppointment')->with(42)->twice()->andThrow(new RuntimeException('Unavailable'));
        $bridge->shouldReceive('confirmAppointment')->with(42)->once()->andReturnNull();
        $client = $this->partialMock(ClicToPayClient::class);
        $client->shouldReceive('getOrderStatusExtended')->once()->with('gateway-order')->andReturn($this->gatewayStatus());
        $client->shouldNotReceive('register');

        $this->gatewayCallback($payment)->assertAccepted();
        $this->assertSame('paid_sync_pending', $payment->refresh()->status);
        $this->assertSame('gateway-order', $payment->gateway_order_id);
        $this->assertNotNull($payment->paid_at);

        $this->startPayment()->assertAccepted()->assertJsonPath('status', 'paid_sync_pending');
        $this->artisan('mobile-payments:sync')->assertSuccessful();

        $this->assertSame('paid', $payment->refresh()->status);
        $this->startPayment()->assertOk()->assertJsonPath('status', 'paid');
        $this->gatewayCallback($payment)->assertOk();
    }

    private function startPayment(): TestResponse
    {
        config(['services.mobile_bridge.secret' => 'test-bridge-secret']);

        return $this->postJson(route('mobile.payments.start'), [
            'appointment_id' => 42,
            'patient_id' => self::PATIENT_ID,
        ], ['X-AEnhance-Bridge-Secret' => 'test-bridge-secret']);
    }

    private function gatewayCallback(MobilePayment $payment, string $endpoint = 'return'): TestResponse
    {
        return $this->get(route('mobile.clictopay.'.$endpoint, [
            'token' => $payment->callback_token,
            'orderId' => 'gateway-order',
        ]));
    }

    private function payment(array $attributes = []): MobilePayment
    {
        return MobilePayment::create($attributes + [
            'supabase_appointment_id' => 42,
            'registration_appointment_id' => 42,
            'supabase_patient_id' => self::PATIENT_ID,
            'amount' => '120.500',
            'currency' => 'TND',
            'status' => 'pending',
            'provider' => 'clictopay',
            'merchant_order_number' => 'MOB-verified',
            'gateway_order_id' => 'gateway-order',
            'callback_token' => str_repeat('a', 64),
        ]);
    }

    private function gatewayStatus(): array
    {
        return [
            'orderNumber' => 'MOB-verified',
            'amount' => 120500,
            'currency' => 788,
            'orderStatus' => 2,
            'actionCode' => 0,
            'errorCode' => 0,
        ];
    }
}
