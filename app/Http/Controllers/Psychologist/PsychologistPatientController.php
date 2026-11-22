<?php

namespace App\Http\Controllers\Psychologist;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use App\Support\ConsultationRecipient;
use App\Models\PatientProfile;

class PsychologistPatientController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! method_exists($user, 'isPsychologist') || ! $user->isPsychologist()) {
            return redirect()->route('dashboard');
        }

        $searchField = strtolower(trim((string) $request->input('search_field', 'patient')));
        $searchQuery = trim((string) $request->input('search_query', ''));
        $searchDate = trim((string) $request->input('search_date', ''));

        if (! in_array($searchField, ['patient', 'date'], true)) {
            $searchField = 'patient';
        }

        $consultations = DB::table('appointments')
            ->join('users as patients', 'appointments.patient_id', '=', 'patients.id')
            ->leftJoin('patient_profiles', 'patients.id', '=', 'patient_profiles.user_id')
            ->leftJoin('appointment_beneficiaries as beneficiary', 'beneficiary.appointment_id', '=', 'appointments.id')
            ->where('appointments.psychologist_id', $user->id)
            ->where(fn ($q) => $q->where('appointments.booking_for', 'self')->orWhereNull('appointments.booking_for')->orWhereNotNull('beneficiary.id'))
            ->select('appointments.id as appointment_id', 'patients.id as patient_id', 'patients.name as account_name')
            ->selectRaw("CASE WHEN appointments.booking_for = 'other' THEN 'other' ELSE 'self' END as booking_for")
            ->selectRaw("CASE WHEN appointments.booking_for = 'other' THEN beneficiary.first_name ELSE patient_profiles.first_name END as first_name")
            ->selectRaw("CASE WHEN appointments.booking_for = 'other' THEN beneficiary.last_name ELSE patient_profiles.last_name END as last_name")
            ->selectRaw("CASE WHEN appointments.booking_for = 'other' THEN beneficiary.date_of_birth ELSE patient_profiles.date_of_birth END as date_of_birth")
            ->selectRaw("CASE WHEN appointments.booking_for = 'other' THEN NULL ELSE patient_profiles.profile_image_url END as profile_image_url");

        $patientsQuery = DB::query()->fromSub($consultations, 'recipients')
            ->leftJoin('appointment_sessions', 'appointment_sessions.appointment_id', '=', 'recipients.appointment_id')
            ->when($searchField === 'date' && $searchDate !== '', function ($q) use ($searchDate) {
                $q->havingRaw('DATE(MAX(appointment_sessions.started_at)) = ?', [$searchDate]);
            })
            ->when($searchField === 'patient' && $searchQuery !== '', function ($q) use ($searchQuery) {
                foreach (preg_split('/\s+/u', $searchQuery, -1, PREG_SPLIT_NO_EMPTY) as $word) {
                    $q->where(function ($name) use ($word) {
                        $name->where('recipients.first_name', 'like', '%'.$word.'%')
                            ->orWhere('recipients.last_name', 'like', '%'.$word.'%')
                            ->orWhere(function ($fallback) use ($word) {
                                $fallback->whereNull('recipients.first_name')->whereNull('recipients.last_name')
                                    ->where('recipients.account_name', 'like', '%'.$word.'%');
                            });
                    });
                }
            })
            ->select(
                'recipients.patient_id', 'recipients.account_name', 'recipients.booking_for',
                'recipients.profile_image_url', 'recipients.date_of_birth',
                DB::raw('MIN(recipients.first_name) as first_name'),
                DB::raw('MIN(recipients.last_name) as last_name'),
                DB::raw('MIN(recipients.appointment_id) as recipient_appointment_id'),
                DB::raw('MAX(appointment_sessions.started_at) as last_session_started_at')
            )
            ->groupBy(
                'recipients.patient_id', 'recipients.account_name', 'recipients.booking_for',
                'recipients.profile_image_url', 'recipients.date_of_birth'
            )
            ->groupByRaw('LOWER(TRIM(recipients.first_name)), LOWER(TRIM(recipients.last_name))')
            ->orderBy('first_name')->orderBy('last_name')
            ->orderByDesc('last_session_started_at');

        /** @var LengthAwarePaginator $patients */
        $patients = $patientsQuery
            ->paginate(15)
            ->appends($request->query());

        $mappedItems = collect($patients->items())->map(function ($r) use ($user) {
            $recipient = ['booking_for' => $r->booking_for, 'first_name' => $r->first_name ?? '', 'last_name' => $r->last_name ?? '', 'date_of_birth' => $r->date_of_birth];
            $duration = DB::table('appointment_sessions')
                ->whereIn('appointment_id', ConsultationRecipient::appointments($user->id, $r->patient_id, $recipient))
                ->orderByDesc('started_at')->orderByDesc('id')->value('duration_minutes');
            return [
                'id' => $r->patient_id,
                'recipient_key' => ConsultationRecipient::key($r->booking_for, $r->first_name, $r->last_name, $r->date_of_birth),
                'recipient_appointment_id' => (int) $r->recipient_appointment_id,
                'booking_for' => $r->booking_for,
                'first_name' => trim($r->first_name ?? ''), 'last_name' => trim($r->last_name ?? ''),
                'name' => trim(($r->first_name ?? '').' '.($r->last_name ?? '')) ?: $r->account_name,
                'profile_image_url' => (new PatientProfile(['profile_image_url' => $r->profile_image_url]))->profile_image_url,
                'date_of_birth' => $r->date_of_birth ?? null,
                'age' => $r->date_of_birth ? Carbon::parse($r->date_of_birth)->age : null,
                'last_session_started_at' => $r->last_session_started_at,
                'last_session_duration' => $duration !== null ? (int) $duration : null,
            ];
        })->values()->all();

        $payload = new LengthAwarePaginator(
            $mappedItems,
            $patients->total(),
            $patients->perPage(),
            $patients->currentPage(),
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        return Inertia::render('Psychologist/Patients/Index', [
            'patients' => $payload,
            'filters' => [
                'search_field' => $searchField,
                'search_query' => $searchQuery,
                'search_date' => $searchDate,
            ],
        ]);
    }

    // Return notes for a patient (filtered by optional start_date/end_date)
    public function notes(Request $request, $patientId)
    {
        $recipient = ConsultationRecipient::resolve($request, (int) $patientId);
        $user = $request->user();

        $start = $request->input('start_date');
        $end = $request->input('end_date');

        $q = DB::table('appointment_session_notes')
            ->where('patient_id', $patientId)
            ->where('psychologist_id', $user->id)
            ->whereIn('appointment_session_id', DB::table('appointment_sessions')
                ->whereIn('appointment_id', ConsultationRecipient::appointments($user->id, (int) $patientId, $recipient))->select('id'));

        if ($start) {
            $q->whereDate('session_date', '>=', $start);
        }
        if ($end) {
            $q->whereDate('session_date', '<=', $end);
        }

        $notes = $q->orderByDesc('session_date')->get();

        return response()->json($notes);
    }
}
