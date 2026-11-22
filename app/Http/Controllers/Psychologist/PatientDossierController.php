<?php

namespace App\Http\Controllers\Psychologist;

use App\Http\Controllers\Controller;
use App\Models\PatientDossier;
use App\Support\PatientRecordTranslation;
use App\Support\ConsultationRecipient;
use App\Support\DossierContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PatientDossierController extends Controller
{
    private function recipient(Request $request, int $patient): array
    {
        return ConsultationRecipient::resolve($request, $patient);
    }

    private function lockDossier(Request $request, int $patient, array $recipient): ?PatientDossier
    {
        // Serialize all record mutations, including first creation.
        DB::table('users')->where('id', $request->user()->id)->lockForUpdate()->first();

        return PatientDossier::where('psychologist_id', $request->user()->id)->where('patient_id', $patient)
            ->where('recipient_key', $recipient['key'])->lockForUpdate()->first();
    }

    public function show(Request $request, int $patient)
    {
        $recipient = $this->recipient($request, $patient);
        $dossier = PatientDossier::where('psychologist_id', $request->user()->id)->where('patient_id', $patient)->where('recipient_key', $recipient['key'])->first();
        $recipientSessions = DB::table('appointment_sessions')
            ->whereIn('appointment_id', ConsultationRecipient::appointments($request->user()->id, $patient, $recipient));
        $sessions = (clone $recipientSessions)->orderByDesc('started_at')->limit(100)->get(['id', 'started_at', 'duration_minutes']);
        $completedSessions = $recipientSessions->whereNotNull('ended_at')
            ->where(fn ($query) => $query->where('duration_minutes', '>', 0)
                ->orWhere(fn ($joined) => $joined->whereNotNull('patient_joined_at')->whereNotNull('psychologist_joined_at')))
            ->orderBy('started_at')->orderBy('id')
            ->get(['id', 'appointment_id', 'started_at', 'duration_minutes']);
        $appointmentSession = $request->filled('recipient_appointment_id')
            ? $completedSessions->firstWhere('appointment_id', $recipient['recipient_appointment_id'])
            : null;
        return response()->json([
            'dossier' => $dossier,
            'metadata' => ['age' => $recipient['date_of_birth'] ? \Carbon\Carbon::parse($recipient['date_of_birth'])->age : null,
                'name' => $recipient['name'], 'first_name' => $recipient['first_name'], 'last_name' => $recipient['last_name'],
                'gender' => $recipient['gender'], 'psychologist' => $request->user()->name, 'sessions' => $sessions,
                'appointment_session' => $appointmentSession, 'completed_sessions' => $completedSessions],
            'history' => $dossier ? DB::table('patient_dossier_revisions')->where('patient_dossier_id', $dossier->id)
                ->orderByDesc('version')->get(['id', 'version', 'status', 'author_id', 'amendment_reason', 'created_at']) : [],
        ])->header('Cache-Control', 'no-store, private');
    }

    public function save(Request $request, int $patient)
    {
        $recipient = $this->recipient($request, $patient);
        $requestedLocale = $request->input('locale', 'en');
        $locale = in_array($requestedLocale, ['en', 'fr', 'ar'], true) ? $requestedLocale : 'en';
        $message = static fn (string $key, array $parameters = []) => PatientRecordTranslation::message($locale, $key, $parameters);
        $data = $request->validate([
            'content' => 'required|array', 'content.sections' => 'required|array',
            'content.followups' => 'present|array', 'version' => 'required|integer|min:0',
            'status' => 'required|in:saved,signed', 'amendment_reason' => 'nullable|string|max:2000',
            'update_current' => 'sometimes|boolean',
        ], array_fill_keys(['required', 'array', 'present', 'max', 'integer', 'min', 'in', 'string', 'boolean'], $message('invalidRequest')));
        if (strlen(json_encode($data['content'])) > 1000000) {
            throw ValidationException::withMessages(['content' => $message('recordTooLarge')]);
        }
        $linkedSessions = [];
        foreach ($data['content']['followups'] as $entry) {
            if (! is_array($entry)) throw ValidationException::withMessages(['content' => $message('invalidFollowup')]);
            if (isset($entry['appointment_session_id'])) {
                $id = $entry['appointment_session_id'];
                if (! is_int($id) || $id < 1 || isset($linkedSessions[$id])) {
                    throw ValidationException::withMessages(['content' => $message('invalidFollowup')]);
                }
                $linkedSessions[$id] = true;
            }
        }
        if ($linkedSessions && DB::table('appointment_sessions')->whereIn('id', array_keys($linkedSessions))
            ->whereIn('appointment_id', ConsultationRecipient::appointments($request->user()->id, $patient, $recipient))
            ->count() !== count($linkedSessions)) {
            throw ValidationException::withMessages(['content' => $message('invalidFollowup')]);
        }
        DossierContent::validate($data['content'], $data['status'] === 'signed', $locale);
        if ($data['status'] === 'signed') {
            $sections = $data['content']['sections'];
            foreach (range(1, 12) as $part) {
                if (empty($sections[$part])) throw ValidationException::withMessages(['content' => $message('reviewPart', ['part' => $part])]);
            }
            $risk = $sections[8] ?? [];
            foreach (['suicidal_ideation', 'self_harm', 'harm_others', 'vulnerability', 'safety_actions'] as $key) {
                $answer = $risk[$key] ?? null;
                if (! $answer || in_array('Not assessed', (array) $answer, true)) {
                    throw ValidationException::withMessages(['content' => $message('completeSafety')]);
                }
            }
            if (empty($risk['risk_notes'])) throw ValidationException::withMessages(['content' => $message('documentSafety')]);
            foreach ($data['content']['followups'] as $entry) {
                if (empty($entry['session_notes']) || empty($entry['session_date'])) {
                    throw ValidationException::withMessages(['content' => $message('completeFollowup')]);
                }
            }
        }
        DB::transaction(function () use ($request, $patient, $data, $message, $recipient) {
            $dossier = $this->lockDossier($request, $patient, $recipient);
            abort_if((int) ($dossier?->version ?? 0) !== (int) $data['version'], 409, $message('conflictError'));
            if ($dossier && ($data['status'] === 'saved' || $dossier->status === 'signed')
                && DossierContent::matches($dossier->content, $data['content'])) {
                return;
            }
            if ($dossier?->signed_at && ! trim($data['amendment_reason'] ?? '')) {
                throw ValidationException::withMessages(['amendment_reason' => $message('amendmentRequired')]);
            }
            $revisionId = null;
            if ($dossier?->status === 'saved' && $data['status'] === 'saved' && ($data['update_current'] ?? false)) {
                $revisionId = DB::table('patient_dossier_revisions')->where('patient_dossier_id', $dossier->id)
                    ->when($dossier->current_revision_id === null,
                        fn ($revisions) => $revisions->where('version', $dossier->version),
                        fn ($revisions) => $revisions->where('id', $dossier->current_revision_id))
                    ->where('status', 'saved')->value('id');
            }

            $dossier ??= new PatientDossier(['psychologist_id' => $request->user()->id, 'patient_id' => $patient, 'recipient_key' => $recipient['key'], 'clinical_id' => (string) Str::uuid()]);
            $dossier->fill(['content' => $data['content'], 'version' => $data['version'] + 1, 'status' => $data['status'], 'current_revision_id' => $revisionId]);
            if ($data['status'] === 'signed') $dossier->signed_at = now();
            $dossier->save();
            $encryptedContent = Crypt::encryptString(json_encode($data['content'], JSON_THROW_ON_ERROR));
            if ($revisionId !== null) {
                DB::table('patient_dossier_revisions')->where('id', $revisionId)->update([
                    'content' => $encryptedContent,
                    'amendment_reason' => $data['amendment_reason'] ?? null,
                ]);
                return;
            }

            DB::table('patient_dossier_revisions')->insert([
                'patient_dossier_id' => $dossier->id, 'author_id' => $request->user()->id, 'version' => $dossier->version,
                'content' => $encryptedContent,
                'status' => $dossier->status, 'amendment_reason' => $data['amendment_reason'] ?? null, 'created_at' => now(),
            ]);
        });
        return $this->show($request, $patient);
    }

    public function revision(Request $request, int $patient, int $revision)
    {
        $recipient = $this->recipient($request, $patient);
        $dossier = PatientDossier::where('psychologist_id', $request->user()->id)->where('patient_id', $patient)->where('recipient_key', $recipient['key'])->firstOrFail();
        $record = DB::table('patient_dossier_revisions')->where('patient_dossier_id', $dossier->id)->where('id', $revision)->first();
        abort_unless($record, 404);
        return response()->json(['content' => json_decode(Crypt::decryptString($record->content), true), 'version' => $record->version])
            ->header('Cache-Control', 'no-store, private');
    }

    public function activateRevision(Request $request, int $patient, int $revision)
    {
        $recipient = $this->recipient($request, $patient);
        $locale = in_array($request->input('locale'), ['en', 'fr', 'ar'], true) ? $request->input('locale') : 'en';
        $message = static fn (string $key) => PatientRecordTranslation::message($locale, $key);
        $data = $request->validate([
            'version' => 'required|integer|min:1',
            'amendment_reason' => 'nullable|string|max:2000',
        ], array_fill_keys(['required', 'integer', 'min', 'string', 'max'], $message('invalidRequest')));

        DB::transaction(function () use ($request, $patient, $revision, $recipient, $data, $message) {
            $dossier = $this->lockDossier($request, $patient, $recipient);
            abort_unless($dossier, 404);
            $record = DB::table('patient_dossier_revisions')->where('patient_dossier_id', $dossier->id)->where('id', $revision)->first();
            abort_unless($record, 404);
            abort_if((int) $dossier->version !== (int) $data['version'], 409, $message('conflictError'));

            if ($dossier->isCurrentRevision($record)) {
                return;
            }
            if ($dossier->signed_at && ! trim($data['amendment_reason'] ?? '')) {
                throw ValidationException::withMessages(['amendment_reason' => $message('amendmentRequired')]);
            }

            $dossier->fill([
                'content' => json_decode(Crypt::decryptString($record->content), true, 512, JSON_THROW_ON_ERROR),
                'status' => $record->status,
                'current_revision_id' => $record->id,
                // Advance the concurrency token even though the selected snapshot already exists.
                'version' => $dossier->version + 1,
            ])->save();

            DB::table('patient_dossier_revision_activations')->insert([
                'patient_dossier_id' => $dossier->id,
                'author_id' => $request->user()->id,
                'revision_version' => $record->version,
                'amendment_reason' => $data['amendment_reason'] ?? null,
                'created_at' => now(),
            ]);
        });

        return $this->show($request, $patient);
    }

    public function deleteRevision(Request $request, int $patient, int $revision)
    {
        $recipient = $this->recipient($request, $patient);
        $locale = in_array($request->input('locale'), ['en', 'fr', 'ar'], true) ? $request->input('locale') : 'en';

        $history = DB::transaction(function () use ($request, $patient, $revision, $recipient, $locale) {
            $dossier = $this->lockDossier($request, $patient, $recipient);
            abort_unless($dossier, 404);
            $record = DB::table('patient_dossier_revisions')->where('patient_dossier_id', $dossier->id)
                ->where('id', $revision)->first();
            abort_unless($record, 404);
            if ($dossier->isCurrentRevision($record)) {
                throw ValidationException::withMessages(['revision' => PatientRecordTranslation::message($locale, 'cannotDeleteCurrent')]);
            }
            DB::table('patient_dossier_revisions')->where('patient_dossier_id', $dossier->id)->where('id', $revision)->delete();

            return DB::table('patient_dossier_revisions')->where('patient_dossier_id', $dossier->id)
                ->orderByDesc('version')->get(['id', 'version', 'status', 'author_id', 'amendment_reason', 'created_at']);
        });

        return response()->json(['history' => $history])->header('Cache-Control', 'no-store, private');
    }
}
