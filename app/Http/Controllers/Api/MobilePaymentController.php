<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MobilePayment;
use App\Services\ClicToPayClient;
use App\Services\SupabaseMobileBridge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

class MobilePaymentController extends Controller
{
    private function bridgeAuthorized(Request $request): bool
    {
        $expected = (string) config('services.mobile_bridge.secret');
        $provided = (string) $request->header('X-AEnhance-Bridge-Secret', '');

        return $expected !== ''
            && $provided !== ''
            && hash_equals($expected, $provided);
    }

    public function start(
        Request $request,
        SupabaseMobileBridge $supabase,
        ClicToPayClient $client
    ): JsonResponse {
        if (! $this->bridgeAuthorized($request)) {
            return response()->json([
                'error' => 'unauthorized',
            ], 401);
        }

        $validated = $request->validate([
            'appointment_id' => ['required', 'integer', 'min:1'],
            'patient_id' => ['required', 'uuid'],
            'language' => ['nullable', 'in:en,fr,ar'],
        ]);

        $appointmentId = (int) $validated['appointment_id'];
        $patientId = strtolower((string) $validated['patient_id']);
        $language = (string) ($validated['language'] ?? 'en');

        try {
            $appointment = $supabase->getPayableAppointment(
                $appointmentId,
                $patientId
            );

            $price = $supabase->getPsychologistPrice(
                (string) $appointment['psychologist_id']
            );
        } catch (Throwable $e) {
            return response()->json([
                'error' => $e->getMessage(),
            ], 422);
        }

        /*
         * Idempotency:
         * if a valid pending ClicToPay transaction already exists,
         * return the existing payment URL instead of creating
         * another gateway order.
         */
        $existing = MobilePayment::query()
            ->where('supabase_appointment_id', $appointmentId)
            ->where('supabase_patient_id', $patientId)
            ->latest('id')
            ->first();

        if ($existing) {
            if ($existing->status === 'paid') {
                return response()->json([
                    'status' => 'paid',
                    'appointment_id' => $appointmentId,
                ]);
            }

            if (
                $existing->status === 'pending'
                && $existing->gateway_order_id
                && $existing->payment_url
            ) {
                return response()->json([
                    'status' => 'pending',
                    'appointment_id' => $appointmentId,
                    'payment_id' => $existing->id,
                    'payment_url' => $existing->payment_url,
                ]);
            }

            /*
             * A previous gateway registration may have reached
             * ClicToPay while our server lost the response.
             * Do not create a second charge automatically.
             */
            if ($existing->status === 'registration_unknown') {
                return response()->json([
                    'error' => 'payment_registration_requires_reconciliation',
                ], 409);
            }
        }

        if (! $client->isConfigured()) {
            return response()->json([
                'error' => 'clictopay_not_configured',
            ], 503);
        }

        $currency = 'TND';

        $payment = MobilePayment::create([
            'supabase_appointment_id' => $appointmentId,
            'supabase_patient_id' => $patientId,
            'amount' => $price,
            'currency' => $currency,
            'status' => 'pending',
            'provider' => 'clictopay',
            'callback_token' => bin2hex(random_bytes(32)),
        ]);

        $returnUrl = route(
            'mobile.clictopay.return',
            ['token' => $payment->callback_token],
            true
        );

        $failUrl = route(
            'mobile.clictopay.fail',
            ['token' => $payment->callback_token],
            true
        );

        $orderNumber = 'MOB-'
            . $payment->id
            . '-'
            . $appointmentId
            . '-'
            . now()->format('YmdHis');

        try {
            $result = $client->register([
                'orderNumber' => $orderNumber,
                'amount' => $client->amountToMinorUnits(
                    $price,
                    $currency
                ),
                'currency' => $client->currencyToIso4217Numeric(
                    $currency
                ),
                'returnUrl' => $returnUrl,
                'failUrl' => $failUrl,
                'language' => $language,
                'description' => 'Mobile appointment ' . $appointmentId,
                'pageView' => 'DESKTOP',
            ]);
        } catch (Throwable $e) {
            /*
             * Network ambiguity:
             * ClicToPay may have received the request even if
             * our application did not receive its response.
             * Never automatically retry a potentially created charge.
             */
            $payment->update([
                'status' => 'registration_unknown',
                'failure_reason' => 'Gateway registration response unavailable.',
            ]);

            Log::error('Mobile ClickToPay registration exception', [
                'mobile_payment_id' => $payment->id,
                'appointment_id' => $appointmentId,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'error' => 'payment_registration_unknown',
            ], 502);
        }

        $errorCode = $result['errorCode'] ?? null;
        $formUrl = $result['formUrl'] ?? null;
        $gatewayOrderId = $result['orderId'] ?? null;

        if (
            ! $formUrl
            || (
                $errorCode !== null
                && (string) $errorCode !== '0'
            )
        ) {
            $reason = (string) (
                $result['errorMessage']
                ?? 'Payment registration failed.'
            );

            $payment->update([
                'status' => 'failed',
                'failure_reason' => $reason,
            ]);

            try {
                $supabase->failAppointment($appointmentId);
            } catch (Throwable $e) {
                Log::error('Could not release Supabase appointment', [
                    'appointment_id' => $appointmentId,
                    'error' => $e->getMessage(),
                ]);
            }

            return response()->json([
                'error' => 'payment_registration_failed',
            ], 502);
        }

        /*
         * Keep the same compatibility workaround already used
         * by the web platform for ClicToPay mobile template URLs.
         */
        $normalizedFormUrl = (string) $formUrl;

        if (
            preg_match(
                '/mobile_payment(?:_([a-z]{2}))?\.html/i',
                $normalizedFormUrl,
                $matches
            )
            && empty($matches[1])
        ) {
            $parts = explode('?', $normalizedFormUrl, 2);

            $path = preg_replace(
                '/\.html$/i',
                '_' . $language . '.html',
                $parts[0]
            );

            $normalizedFormUrl = $path
                . (isset($parts[1]) ? '?' . $parts[1] : '');
        }

        $payment->update([
            'gateway_order_id' => $gatewayOrderId ?: null,
            'payment_url' => $normalizedFormUrl,
        ]);

        return response()->json([
            'status' => 'pending',
            'appointment_id' => $appointmentId,
            'payment_id' => $payment->id,
            'payment_url' => $normalizedFormUrl,
            'hold_expires_at' => $appointment['payment_hold_expires_at'] ?? null,
        ]);
    }

    public function successfulReturn(
        Request $request,
        string $token,
        SupabaseMobileBridge $supabase,
        ClicToPayClient $client
    ) {
        return $this->verifyGatewayAndFinalize(
            $request,
            $token,
            $supabase,
            $client
        );
    }

    public function failedReturn(
        Request $request,
        string $token,
        SupabaseMobileBridge $supabase,
        ClicToPayClient $client
    ) {
        /*
         * Do not trust the fact that the browser reached failUrl.
         * Verify the gateway state first.
         */
        return $this->verifyGatewayAndFinalize(
            $request,
            $token,
            $supabase,
            $client
        );
    }

    private function verifyGatewayAndFinalize(
        Request $request,
        string $token,
        SupabaseMobileBridge $supabase,
        ClicToPayClient $client
    ) {
        $payment = MobilePayment::query()
            ->where('callback_token', $token)
            ->first();

        if (! $payment) {
            return $this->htmlResult(
                'Payment reference not found.',
                false,
                404
            );
        }

        if ($payment->status === 'paid') {
            return $this->htmlResult(
                'Payment successful. Your appointment is confirmed.',
                true
            );
        }

        $incomingOrderId = (string) (
            $request->query('mdOrder')
            ?: $request->query('orderId')
            ?: ''
        );

        $orderId = $incomingOrderId !== ''
            ? $incomingOrderId
            : (string) ($payment->gateway_order_id ?? '');

        if ($orderId === '') {
            return $this->htmlResult(
                'Payment could not be verified.',
                false,
                400
            );
        }

        if (
            $payment->gateway_order_id
            && ! hash_equals(
                (string) $payment->gateway_order_id,
                $orderId
            )
        ) {
            Log::warning('Mobile ClickToPay order mismatch', [
                'mobile_payment_id' => $payment->id,
            ]);

            return $this->htmlResult(
                'Payment reference mismatch.',
                false,
                400
            );
        }

        try {
            $status = $client->getOrderStatusExtended($orderId);
        } catch (Throwable $e) {
            Log::error('Mobile ClickToPay verification error', [
                'mobile_payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            return $this->htmlResult(
                'Payment verification is temporarily unavailable. '
                . 'Your payment has not been discarded.',
                false,
                503
            );
        }

        $orderStatus = $status['orderStatus']
            ?? $status['OrderStatus']
            ?? null;

        $actionCode = $status['actionCode']
            ?? $status['ActionCode']
            ?? null;

        $errorCode = $status['errorCode']
            ?? $status['ErrorCode']
            ?? null;

        $paid =
            (string) $orderStatus === '2'
            && (string) $actionCode === '0'
            && (
                $errorCode === null
                || (string) $errorCode === '0'
            );

        if (! $paid) {
            $reason = (string) (
                $status['errorMessage']
                ?? $status['ErrorMessage']
                ?? $status['actionCodeDescription']
                ?? $status['ActionCodeDescription']
                ?? 'Payment was not approved.'
            );

            $payment->update([
                'status' => 'failed',
                'failure_reason' => $reason,
            ]);

            try {
                $supabase->failAppointment(
                    (int) $payment->supabase_appointment_id
                );
            } catch (Throwable $e) {
                Log::error('Supabase release after payment failure failed', [
                    'mobile_payment_id' => $payment->id,
                    'error' => $e->getMessage(),
                ]);
            }

            return $this->htmlResult(
                'Payment was not completed.',
                false
            );
        }

        /*
         * ClicToPay is authoritative for the financial result.
         * Supabase must now be synchronized.
         */
        try {
            $supabase->confirmAppointment(
                (int) $payment->supabase_appointment_id
            );
        } catch (Throwable $e) {
            $payment->update([
                'status' => 'paid_sync_pending',
                'gateway_order_id' => $orderId,
                'paid_at' => now(),
                'failure_reason' => 'Payment paid; Supabase confirmation pending.',
            ]);

            Log::critical(
                'ClickToPay paid but Supabase appointment sync failed',
                [
                    'mobile_payment_id' => $payment->id,
                    'appointment_id' => $payment->supabase_appointment_id,
                    'error' => $e->getMessage(),
                ]
            );

            return $this->htmlResult(
                'Payment received. Appointment confirmation is being synchronized.',
                true,
                202
            );
        }

        $payment->update([
            'status' => 'paid',
            'gateway_order_id' => $orderId,
            'paid_at' => now(),
            'failure_reason' => null,
        ]);

        return $this->htmlResult(
            'Payment successful. Your appointment is confirmed.',
            true
        );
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
            ['Content-Type' => 'text/html; charset=UTF-8']
        );
    }
}