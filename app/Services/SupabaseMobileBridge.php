<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class SupabaseMobileBridge
{
    private string $url;
    private string $key;

    public function __construct()
    {
        $this->url = rtrim((string) config('services.supabase.url'), '/');
        $this->key = trim((string) config('services.supabase.secret_key'));
    }

    private function client(): PendingRequest
    {
        if ($this->url === '' || $this->key === '') {
            throw new RuntimeException('Supabase server configuration is missing.');
        }

        $request = Http::acceptJson()
            ->asJson()
            ->timeout(15)
            ->connectTimeout(5)
            ->withHeaders([
                'apikey' => $this->key,
            ]);

        // Compatibility with legacy service_role JWT keys.
        if (str_starts_with($this->key, 'eyJ')) {
            $request = $request->withToken($this->key);
        }

        return $request;
    }

    public function getPayableAppointment(
        int $appointmentId,
        string $patientId
    ): array {
        $response = $this->client()->get(
            $this->url . '/rest/v1/appointments',
            [
                'id' => 'eq.' . $appointmentId,
                'select' => 'id,patient_id,psychologist_id,status,payment_hold_expires_at,start_at',
                'limit' => 1,
            ]
        );

        if (! $response->successful()) {
            throw new RuntimeException(
                'Could not read appointment from Supabase.'
            );
        }

        $appointment = $response->json()[0] ?? null;

        if (! is_array($appointment)) {
            throw new RuntimeException('appointment_not_found');
        }

        if (
            strtolower((string) ($appointment['patient_id'] ?? ''))
            !== strtolower($patientId)
        ) {
            throw new RuntimeException('appointment_not_owned_by_patient');
        }

        if (($appointment['status'] ?? null) !== 'pending_payment') {
            throw new RuntimeException('appointment_not_pending_payment');
        }

        if (empty($appointment['psychologist_id'])) {
            throw new RuntimeException('appointment_psychologist_missing');
        }

        if (! empty($appointment['payment_hold_expires_at'])) {
            $expiresAt = strtotime(
                (string) $appointment['payment_hold_expires_at']
            );

            if ($expiresAt !== false && $expiresAt <= time()) {
                throw new RuntimeException('payment_hold_expired');
            }
        }

        return $appointment;
    }

    public function getPsychologistPrice(string $psychologistProfileId): string
    {
        $response = $this->client()->get(
            $this->url . '/rest/v1/psychologists',
            [
                'profile_id' => 'eq.' . $psychologistProfileId,
                'select' => 'profile_id,price',
                'limit' => 1,
            ]
        );

        if (! $response->successful()) {
            throw new RuntimeException(
                'Could not read psychologist pricing from Supabase.'
            );
        }

        $psychologist = $response->json()[0] ?? null;

        if (! is_array($psychologist)) {
            throw new RuntimeException('psychologist_not_found');
        }

        $price = $psychologist['price'] ?? null;

        if (
            $price === null ||
            ! is_numeric($price) ||
            (float) $price <= 0
        ) {
            throw new RuntimeException('invalid_psychologist_price');
        }

        return (string) $price;
    }

    public function confirmAppointment(int $appointmentId): void
    {
        $response = $this->client()->post(
            $this->url . '/rest/v1/rpc/confirm_appointment_payment',
            [
                'p_appointment_id' => $appointmentId,
            ]
        );

        if (! $response->successful()) {
            throw new RuntimeException(
                'Supabase could not confirm appointment: '
                . $response->body()
            );
        }
    }

    public function failAppointment(int $appointmentId): void
    {
        $response = $this->client()->post(
            $this->url . '/rest/v1/rpc/fail_appointment_payment',
            [
                'p_appointment_id' => $appointmentId,
            ]
        );

        if (! $response->successful()) {
            throw new RuntimeException(
                'Supabase could not release appointment: '
                . $response->body()
            );
        }
    }
}
