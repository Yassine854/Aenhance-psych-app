<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConsultationRecipient
{
    public static function key(string $bookingFor, ?string $firstName, ?string $lastName, ?string $birthDate): string
    {
        if ($bookingFor !== 'other') return 'self';

        return hash('sha256', json_encode([
            mb_strtolower(trim($firstName ?? '')),
            mb_strtolower(trim($lastName ?? '')),
            $birthDate,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public static function appointments(int $psychologist, int $account, array $recipient): Builder
    {
        $query = DB::table('appointments as a')
            ->leftJoin('appointment_beneficiaries as b', 'b.appointment_id', '=', 'a.id')
            ->where('a.psychologist_id', $psychologist)->where('a.patient_id', $account);

        if ($recipient['booking_for'] === 'other') {
            $query->where('a.booking_for', 'other')
                ->whereRaw('LOWER(TRIM(b.first_name)) = ?', [mb_strtolower(trim($recipient['first_name']))])
                ->whereRaw('LOWER(TRIM(b.last_name)) = ?', [mb_strtolower(trim($recipient['last_name']))]);
            $recipient['date_of_birth'] === null
                ? $query->whereNull('b.date_of_birth')
                : $query->where('b.date_of_birth', $recipient['date_of_birth']);
        } else {
            $query->where(fn ($q) => $q->where('a.booking_for', 'self')->orWhereNull('a.booking_for'));
        }

        return $query->select('a.id');
    }

    public static function resolve(Request $request, int $account): array
    {
        abort_unless($request->user()?->isPsychologist(), 403);
        $request->validate(['recipient_appointment_id' => 'nullable|integer|min:1']);
        $appointment = DB::table('appointments')->where('psychologist_id', $request->user()->id)->where('patient_id', $account)
            ->when($request->filled('recipient_appointment_id'), fn ($q) => $q->where('id', $request->input('recipient_appointment_id')))
            ->when(! $request->filled('recipient_appointment_id'), fn ($q) => $q->where(fn ($self) => $self->where('booking_for', 'self')->orWhereNull('booking_for')))
            ->first();
        abort_unless($appointment, 403);

        $other = $appointment->booking_for === 'other';
        $profile = $other
            ? DB::table('appointment_beneficiaries')->where('appointment_id', $appointment->id)->first()
            : DB::table('patient_profiles')->where('user_id', $account)->first();
        abort_if($other && ! $profile, 404);
        $accountName = DB::table('users')->where('id', $account)->value('name');
        $recipient = [
            'booking_for' => $other ? 'other' : 'self',
            'first_name' => trim($profile->first_name ?? ''),
            'last_name' => trim($profile->last_name ?? ''),
            'date_of_birth' => $profile->date_of_birth ?? null,
            'gender' => $profile->gender ?? null,
            'recipient_appointment_id' => $appointment->id,
        ];
        $recipient['name'] = trim($recipient['first_name'].' '.$recipient['last_name']) ?: $accountName;
        $recipient['key'] = self::key($recipient['booking_for'], $recipient['first_name'], $recipient['last_name'], $recipient['date_of_birth']);

        return $recipient;
    }
}
