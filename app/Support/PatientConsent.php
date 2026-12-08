<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class PatientConsent
{
    public const CONSENT_VERSION = '2.2';
    public const PRIVACY_VERSION = '1.0';

    public static function history(int $userId): Collection
    {
        $changes = DB::table('patient_consent_events')->where('user_id', $userId)
            ->latest('id')->get(['action', 'consent_version', 'privacy_version', 'language', 'source', 'recorded_at']);

        $registration = DB::table('registration_consents')->where('user_id', $userId)
            ->first(['consent_version', 'privacy_version', 'language', 'source', 'accepted_at as recorded_at']);

        if ($registration) {
            $registration->action = 'accepted';
            $changes->push($registration);
        }

        return $changes;
    }

    public static function withdrawn(int $userId): bool
    {
        return DB::table('patient_consent_events')->where('user_id', $userId)
            ->latest('id')->value('action') === 'withdrawn';
    }
}
