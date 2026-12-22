<?php

namespace Tests\Feature;

use App\Services\ClicToPayClient;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ClickToPayLoggingTest extends TestCase
{
    public function test_code_five_logs_only_a_safe_reason(): void
    {
        config(['services.clictopay.base_url' => 'https://gateway.example',
            'services.clictopay.username' => 'merchant', 'services.clictopay.password' => 'private']);
        Log::spy();
        $cases = [
            'Accès refusé' => 'access_denied',
            'Access denied' => 'access_denied',
            'User must change password' => 'password_change_required',
            'Mauvaise valeur du paramètre langue' => 'invalid_language',
            '[jsonParams] Invalide' => 'invalid_json_params',
            'private' => 'unrecognized',
        ];
        $sequence = Http::fakeSequence();
        $client = new ClicToPayClient();
        foreach ($cases as $message => $reason) {
            $sequence->push(['errorCode' => '5', 'errorMessage' => $message]);
            $order = 'APT-'.array_search($message, array_keys($cases), true);
            $client->register(['orderNumber' => $order]);
            Log::shouldHaveReceived('info')->with('ClickToPay register HTTP result', [
                'order_number' => $order,
                'gateway_host' => 'gateway.example',
                'http_status' => 200,
                'gateway_error_code' => '5',
                'gateway_error_reason' => $reason,
            ])->once();
        }
    }
}
