<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\PatientConsent;
use Carbon\Carbon;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PatientConsentController extends Controller
{
    public function account(Request $request): Response
    {
        return $this->renderAccount($request);
    }

    public function show(Request $request): Response
    {
        $history = PatientConsent::history($request->user()->id)->map(function ($entry) {
            $entry->recorded_at = Carbon::parse($entry->recorded_at)->toISOString();

            return $entry;
        });

        return $this->renderAccount($request, [
            'history' => $history,
            'consentVersion' => PatientConsent::CONSENT_VERSION,
            'privacyVersion' => PatientConsent::PRIVACY_VERSION,
            'bookingBlocked' => $history->first()?->action === 'withdrawn' && session('consent_required', false),
        ]);
    }

    private function renderAccount(Request $request, ?array $consent = null): Response
    {
        $user = $request->user();

        return Inertia::render('Patient/Account', [
            'canLogin' => true,
            'canRegister' => true,
            'authUser' => $user,
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'consent' => $consent,
        ]);
    }

    public function accept(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'consent_accepted' => ['required', 'accepted'],
            'consent_language' => ['required', 'in:fr,en,ar'],
            'consent_version' => ['required', Rule::in([PatientConsent::CONSENT_VERSION])],
            'privacy_version' => ['required', Rule::in([PatientConsent::PRIVACY_VERSION])],
        ]);

        $this->record($request->user(), 'accepted', $validated['consent_language']);

        return to_route('patient.consent');
    }

    public function withdraw(Request $request): RedirectResponse
    {
        $request->validate(['confirm_withdrawal' => ['required', 'accepted']]);
        $this->record($request->user(), 'withdrawn');

        return to_route('patient.consent');
    }

    private function record(User $user, string $action, ?string $language = null): void
    {
        DB::transaction(function () use ($user, $action, $language) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $latest = PatientConsent::history($user->id)->first();

            if ($action === 'withdrawn' && $latest?->action !== 'accepted') {
                return;
            }

            if ($action === 'accepted' && $latest?->action === 'accepted'
                && $latest->consent_version === PatientConsent::CONSENT_VERSION
                && $latest->privacy_version === PatientConsent::PRIVACY_VERSION) {
                return;
            }

            DB::table('patient_consent_events')->insert([
                'user_id' => $user->id,
                'action' => $action,
                'consent_version' => $action === 'withdrawn' ? $latest->consent_version : PatientConsent::CONSENT_VERSION,
                'privacy_version' => $action === 'withdrawn' ? $latest->privacy_version : PatientConsent::PRIVACY_VERSION,
                'language' => $language ?? $latest->language,
                'source' => 'web',
                'recorded_at' => now(),
            ]);
        });
    }
}
