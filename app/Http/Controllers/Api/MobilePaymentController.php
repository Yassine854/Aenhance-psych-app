<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MobilePayment;
use App\Services\ClicToPayClient;
use App\Services\MobilePaymentSync;
use App\Services\SupabaseMobileBridge;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class MobilePaymentController extends Controller
{
    public function __construct(
        private SupabaseMobileBridge $supabase,
        private MobilePaymentSync $paymentSync
    ) {
    }

    public function start(
        Request $request,
        ClicToPayClient $client
    ): JsonResponse {
        $secret = (string) config('services.mobile_bridge.secret');
        if ($secret === '' || ! hash_equals($secret, (string) $request->header('X-AEnhance-Bridge-Secret', ''))) {
            return response()->json(['error' => 'unauthorized'], 401);
        }

        $validated = $request->validate([
            'appointment_id' => ['required', 'integer', 'min:1'],
            'patient_id' => ['required', 'uuid'],
            'language' => ['nullable', 'in:en,fr,ar'],
        ]);

        $appointmentId = (int) $validated['appointment_id'];
        $patientId = strtolower($validated['patient_id']);
        $language = $validated['language'] ?? 'en';

        $existing = MobilePayment::query()
            ->where('supabase_appointment_id', $appointmentId)
            ->limit(2)
            ->get();

        if ($existing->count() > 1) {
            return response()->json(['error' => 'payment_registration_requires_reconciliation'], 409);
        }
        if ($existing->isNotEmpty()) {
            return $this->existingPaymentResponse($existing->first(), $patientId);
        }

        try {
            $appointment = $this->supabase->getPayableAppointment($appointmentId, $patientId);
            $price = $this->supabase->getPsychologistPrice((string) $appointment['psychologist_id']);
        } catch (Throwable $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        if (! $client->isConfigured()) {
            return response()->json(['error' => 'clictopay_not_configured'], 503);
        }

        try {
            // Claim the appointment before making a request that can create a gateway order.
            $payment = MobilePayment::create([
                'supabase_appointment_id' => $appointmentId,
                'registration_appointment_id' => $appointmentId,
                'supabase_patient_id' => $patientId,
                'amount' => $price,
                'currency' => 'TND',
                'status' => 'registering',
                'provider' => 'clictopay',
                'merchant_order_number' => 'MOB-'.bin2hex(random_bytes(12)),
                'callback_token' => bin2hex(random_bytes(32)),
            ]);
        } catch (UniqueConstraintViolationException $e) {
            $winner = MobilePayment::query()->where('registration_appointment_id', $appointmentId)->first();
            if (! $winner) {
                throw $e;
            }

            return $this->existingPaymentResponse($winner, $patientId);
        }

        $callback = ['token' => $payment->callback_token];
        try {
            $result = $client->register([
                'orderNumber' => $payment->merchant_order_number,
                'amount' => $client->amountToMinorUnits($payment->amount, $payment->currency),
                'currency' => $client->currencyToIso4217Numeric($payment->currency),
                'returnUrl' => route('mobile.clictopay.return', $callback),
                'failUrl' => route('mobile.clictopay.fail', $callback),
                'language' => $language,
                'description' => 'Mobile appointment '.$appointmentId,
                'pageView' => 'DESKTOP',
            ]);
        } catch (Throwable $e) {
            Log::error('Mobile ClicToPay registration exception', [
                'mobile_payment_id' => $payment->id,
                'exception' => $e::class,
            ]);

            return $this->markRegistrationUnknown($payment);
        }

        $errorCode = $result['errorCode'] ?? $result['ErrorCode'] ?? null;
        $orderId = $result['orderId'] ?? null;
        $formUrl = $result['formUrl'] ?? null;
        // A duplicate reference or gateway system error can leave an order registered.
        $gatewayRejected = in_array($errorCode, [3, '3', 4, '4', 5, '5'], true);
        $gatewayAccepted = in_array($errorCode, [null, 0, '0'], true);

        if ($gatewayRejected && empty($orderId) && empty($formUrl)) {
            if (! $this->finishRegistration($payment, [
                'status' => 'failed_sync_pending',
                'failure_reason' => 'Gateway rejected payment registration.',
            ])) {
                return $this->existingPaymentResponse($payment->refresh(), $patientId);
            }

            $this->paymentSync->sync($payment);

            return response()->json(['error' => 'payment_registration_failed'], 502);
        }

        if (! $gatewayAccepted || ! is_string($orderId) || trim($orderId) === ''
            || ! is_string($formUrl) || trim($formUrl) === '') {
            return $this->markRegistrationUnknown($payment);
        }

        // Keep compatibility with gateway mobile templates that omit the language.
        [$path, $query] = array_pad(explode('?', $formUrl, 2), 2, null);
        $path = preg_replace('/mobile_payment\.html$/i', 'mobile_payment_'.$language.'.html', $path);
        $formUrl = $path.($query === null ? '' : '?'.$query);

        if (! $this->finishRegistration($payment, [
            'status' => 'pending',
            'gateway_order_id' => $orderId,
            'payment_url' => $formUrl,
        ])) {
            return $this->existingPaymentResponse($payment->refresh(), $patientId);
        }

        $payment->refresh();
        if ($payment->status !== 'pending') {
            return $this->existingPaymentResponse($payment, $patientId);
        }

        return $this->pendingPaymentResponse($payment, [
            'hold_expires_at' => $appointment['payment_hold_expires_at'] ?? null,
        ]);
    }

    private function finishRegistration(MobilePayment $payment, array $attributes): bool
    {
        return MobilePayment::query()->whereKey($payment->id)
            ->where('status', 'registering')
            ->update($attributes) === 1;
    }

    private function markRegistrationUnknown(MobilePayment $payment): JsonResponse
    {
        if ($this->finishRegistration($payment, [
            'status' => 'registration_unknown',
            'failure_reason' => 'Gateway registration response unavailable or incomplete.',
        ])) {
            return response()->json(['error' => 'payment_registration_unknown'], 502);
        }

        return $this->existingPaymentResponse($payment->refresh(), $payment->supabase_patient_id);
    }

    private function existingPaymentResponse(
        MobilePayment $payment,
        string $patientId
    ): JsonResponse {
        if (strtolower($payment->supabase_patient_id) !== $patientId) {
            return response()->json(['error' => 'appointment_not_owned_by_patient'], 422);
        }

        $payment = $this->paymentSync->sync($payment);

        if ($payment->status === 'pending' && $payment->gateway_order_id && $payment->payment_url) {
            try {
                $appointment = $this->supabase->getPayableAppointment((int) $payment->supabase_appointment_id, $patientId);
            } catch (Throwable $e) {
                return response()->json(['error' => $e->getMessage()], 422);
            }

            return $this->pendingPaymentResponse($payment, [
                'hold_expires_at' => $appointment['payment_hold_expires_at'] ?? null,
            ]);
        }

        return match ($payment->status) {
            'paid', 'paid_sync_pending' => response()->json([
                'status' => $payment->status,
                'appointment_id' => $payment->supabase_appointment_id,
            ], $payment->status === 'paid' ? 200 : 202),
            'registering' => response()->json(['error' => 'payment_registration_in_progress'], 409),
            'failed', 'failed_sync_pending' => response()->json(['error' => 'payment_failed'], 409),
            default => response()->json(['error' => 'payment_registration_requires_reconciliation'], 409),
        };
    }

    private function pendingPaymentResponse(MobilePayment $payment, array $extra = []): JsonResponse
    {
        return response()->json([
            'status' => 'pending',
            'appointment_id' => $payment->supabase_appointment_id,
            'payment_id' => $payment->id,
            'payment_url' => $payment->payment_url,
        ] + $extra);
    }

    public function successfulReturn(
        Request $request,
        string $token,
        ClicToPayClient $client
    ) {
        return $this->verifyGatewayAndFinalize($request, $token, $client);
    }

    public function failedReturn(
        Request $request,
        string $token,
        ClicToPayClient $client
    ) {
        return $this->verifyGatewayAndFinalize($request, $token, $client);
    }

    private function verifyGatewayAndFinalize(
        Request $request,
        string $token,
        ClicToPayClient $client
    ) {
        $payment = MobilePayment::query()->where('callback_token', $token)->first();
        if (! $payment) {
            return $this->htmlResult('Payment reference not found.', false, 404);
        }

        $incomingOrderId = $request->query('mdOrder') ?? $request->query('orderId');
        if ($incomingOrderId !== null && (! is_string($incomingOrderId) || trim($incomingOrderId) === '')) {
            return $this->htmlResult('Payment reference mismatch.', false, 400);
        }

        $orderId = $incomingOrderId ?? $payment->gateway_order_id;
        if (! $this->matchesGatewayOrderId($payment, $orderId)) {
            return $this->htmlResult('Payment reference mismatch.', false, 400);
        }

        if (in_array($payment->status, ['paid', 'paid_sync_pending', 'failed', 'failed_sync_pending'], true)) {
            return $this->paymentResult($this->paymentSync->sync($payment));
        }

        if (! $orderId) {
            return $this->htmlResult('Payment could not be verified.', false, 400);
        }

        try {
            $status = $client->getOrderStatusExtended($orderId);
        } catch (Throwable $e) {
            Log::error('Mobile ClicToPay verification error', [
                'mobile_payment_id' => $payment->id,
                'exception' => $e::class,
            ]);

            return $this->htmlResult('Payment verification is temporarily unavailable.', false, 503);
        }

        $errorCode = $status['errorCode'] ?? $status['ErrorCode'] ?? null;
        if ($errorCode !== null && $errorCode !== 0 && $errorCode !== '0') {
            return $this->htmlResult('Payment verification is temporarily unavailable.', false, 503);
        }

        $orderNumber = $status['orderNumber'] ?? $status['OrderNumber'] ?? null;
        $amount = $status['amount'] ?? $status['Amount'] ?? null;
        $currency = $status['currency'] ?? $status['Currency'] ?? null;
        if (($payment->merchant_order_number !== null && $orderNumber !== $payment->merchant_order_number)
            || ! $this->isUnsignedInteger($amount)
            || (string) $amount !== (string) $client->amountToMinorUnits($payment->amount, $payment->currency)
            || ! $this->isUnsignedInteger($currency)
            || (string) $currency !== $client->currencyToIso4217Numeric($payment->currency)) {
            return $this->htmlResult('Payment details do not match.', false, 400);
        }

        $orderStatus = $status['orderStatus'] ?? $status['OrderStatus'] ?? null;
        $actionCode = $status['actionCode'] ?? $status['ActionCode'] ?? null;
        $paid = in_array($orderStatus, [2, '2'], true) && in_array($actionCode, [0, '0'], true);
        $failed = in_array($orderStatus, [3, '3', 4, '4', 6, '6'], true);

        if (! $paid && ! $failed) {
            return $this->paymentResult($payment->refresh());
        }

        $payment = DB::transaction(function () use ($payment, $orderId, $paid) {
            $current = MobilePayment::query()->lockForUpdate()->findOrFail($payment->id);
            if (! $this->matchesGatewayOrderId($current, $orderId)) {
                return null;
            }

            if (in_array($current->status, ['registering', 'registration_unknown', 'pending'], true)) {
                $current->update([
                    'status' => $paid ? 'paid_sync_pending' : 'failed_sync_pending',
                    'gateway_order_id' => $orderId,
                    'paid_at' => $paid ? now() : null,
                    'failure_reason' => $paid ? null : 'Gateway reported a terminal payment failure.',
                ]);
            }

            return $current;
        });

        if (! $payment) {
            return $this->htmlResult('Payment reference mismatch.', false, 400);
        }

        return $this->paymentResult($this->paymentSync->sync($payment));
    }

    private function isUnsignedInteger(mixed $value): bool
    {
        return (is_int($value) || is_string($value)) && ctype_digit((string) $value);
    }

    private function matchesGatewayOrderId(MobilePayment $payment, ?string $orderId): bool
    {
        if ($payment->gateway_order_id) {
            return $orderId === $payment->gateway_order_id;
        }

        // Older rows can only be verified if registration already stored the gateway ID.
        return $orderId === null || $payment->merchant_order_number !== null;
    }

    private function paymentResult(MobilePayment $payment)
    {
        return match ($payment->status) {
            'paid' => $this->htmlResult('Payment successful. Your appointment is confirmed.', true),
            'paid_sync_pending' => $this->htmlResult('Payment received. Appointment confirmation is being synchronized.', true, 202),
            'failed', 'failed_sync_pending' => $this->htmlResult('Payment was not completed.', false),
            default => $this->htmlResult('Payment is awaiting verification.', false, 202),
        };
    }

    private function htmlResult(
        string $message,
        bool $success,
        int $status = 200
    ) {
        $title = $success
            ? 'AEnhance - Payment'
            : 'AEnhance - Payment issue';

        $safeTitle = htmlspecialchars(
            $title,
            ENT_QUOTES,
            'UTF-8'
        );

        $safeMessage = htmlspecialchars(
            $message,
            ENT_QUOTES,
            'UTF-8'
        );

        $html = <<<HTML
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{$safeTitle}</title>
</head>
<body>
    <main style="font-family:Arial,sans-serif;max-width:600px;margin:60px auto;padding:24px;text-align:center">
        <h1>{$safeTitle}</h1>
        <p>{$safeMessage}</p>
        <p>You may now return to the AEnhance application.</p>
    </main>
</body>
</html>
HTML;

        return response(
            $html,
            $status,
            [
                'Content-Type' => 'text/html; charset=UTF-8',
                'Cache-Control' => 'no-store',
                'Referrer-Policy' => 'no-referrer',
            ]
        );
    }
}
