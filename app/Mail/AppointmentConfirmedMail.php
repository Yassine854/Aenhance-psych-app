<?php

namespace App\Mail;

use App\Models\Appointment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class AppointmentConfirmedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Appointment $appointment,
        public User $recipient,
        public User $counterpart
    ) {
        $this->locale($recipient->locale ?? 'fr');
    }

    public function build(): self
    {
        $start = $this->appointment->scheduled_start ? Carbon::parse($this->appointment->scheduled_start) : null;
        $end = $this->appointment->scheduled_end ? Carbon::parse($this->appointment->scheduled_end) : null;
        $attendeeName = $this->attendeeName();
        $bookingContext = $this->bookingContext();

        return $this
            ->subject(__('mail.appointments.confirmed.subject', ['id' => $this->appointment->id]))
            ->view('emails.appointments.confirmed')
            ->with([
                'appointment' => $this->appointment,
                'recipient' => $this->recipient,
                'counterpart' => $this->counterpart,
                'start' => $start,
                'end' => $end,
                'attendeeName' => $attendeeName,
                'bookingContext' => $bookingContext,
            ])
            ->attachData(
                $this->buildCalendarInvite(),
                'appointment-'.$this->appointment->id.'.ics',
                ['mime' => 'text/calendar; charset=UTF-8; method=REQUEST']
            );
    }

    private function buildCalendarInvite(): string
    {
        $appName = (string) config('app.name', 'Psych App');
        $appUrl = (string) config('app.url', 'http://localhost');
        $timezone = (string) config('app.timezone', 'UTC');
        $fromName = $this->escapeIcsText((string) config('mail.from.name', $appName));
        $fromAddress = (string) config('mail.from.address', 'no-reply@example.com');

        $start = $this->appointment->scheduled_start
            ? Carbon::parse($this->appointment->scheduled_start, $timezone)->utc()
            : Carbon::now('UTC');

        $end = $this->appointment->scheduled_end
            ? Carbon::parse($this->appointment->scheduled_end, $timezone)->utc()
            : $start->copy()->addHour();

        $uid = 'appointment-'.$this->appointment->id.'@'.parse_url($appUrl, PHP_URL_HOST);
        $dtStamp = Carbon::now('UTC')->format('Ymd\\THis\\Z');
        $dtStart = $start->format('Ymd\\THis\\Z');
        $dtEnd = $end->format('Ymd\\THis\\Z');

        $summary = $this->escapeIcsText(__('mail.appointments.confirmed.title'));
        $description = $this->escapeIcsText(
            __('mail.appointments.confirmed.calendar_description', [
                'id' => $this->appointment->id,
                'name' => $this->counterpart->name,
                'attendee' => $this->attendeeName(),
            ]).($this->bookingContext() ? ' '.$this->bookingContext() : '')
        );
        $location = $this->escapeIcsText(__('mail.appointments.online', ['url' => $appUrl]));
        $recipientName = $this->escapeIcsText((string) $this->recipient->name);
        $recipientEmail = trim((string) ($this->recipient->email ?? ''));

        return implode("\r\n", [
            'BEGIN:VCALENDAR',
            'PRODID:-//'.$appName.'//Appointments//EN',
            'VERSION:2.0',
            'CALSCALE:GREGORIAN',
            'METHOD:REQUEST',
            'BEGIN:VEVENT',
            'UID:'.$uid,
            'DTSTAMP:'.$dtStamp,
            'DTSTART:'.$dtStart,
            'DTEND:'.$dtEnd,
            'SUMMARY:'.$summary,
            'DESCRIPTION:'.$description,
            'LOCATION:'.$location,
            'URL:'.$this->escapeIcsText($appUrl),
            'STATUS:CONFIRMED',
            'TRANSP:OPAQUE',
            'ORGANIZER;CN='.$fromName.':mailto:'.$fromAddress,
            $recipientEmail !== '' ? ('ATTENDEE;CN='.$recipientName.';ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:'.$recipientEmail) : '',
            'SEQUENCE:0',
            'BEGIN:VALARM',
            'ACTION:DISPLAY',
            'DESCRIPTION:'.$this->escapeIcsText(__('mail.appointments.confirmed.calendar_reminder')),
            'TRIGGER:-PT30M',
            'END:VALARM',
            'END:VEVENT',
            'END:VCALENDAR',
            '',
        ]);
    }

    private function escapeIcsText(string $value): string
    {
        return str_replace(
            ["\\", ";", ",", "\r\n", "\r", "\n"],
            ["\\\\", "\\;", "\\,", "\\n", "\\n", "\\n"],
            $value
        );
    }

    private function attendeeName(): string
    {
        $beneficiary = $this->appointment->beneficiary;
        if ((string) ($this->appointment->booking_for ?: 'self') === 'other' && $beneficiary) {
            $name = trim(($beneficiary->first_name ?? '').' '.($beneficiary->last_name ?? ''));
            if ($name !== '') {
                return $name;
            }
        }

        return (string) ($this->appointment->patient?->name ?: __('mail.appointments.patient'));
    }

    private function bookingContext(): ?string
    {
        $beneficiary = $this->appointment->beneficiary;
        if ((string) ($this->appointment->booking_for ?: 'self') !== 'other' || ! $beneficiary) {
            return null;
        }

        $patientName = (string) ($this->appointment->patient?->name ?: __('mail.appointments.patient'));
        $relationship = trim((string) ($beneficiary->relationship_to_patient ?? ''));

        return $relationship !== ''
            ? __('mail.appointments.booked_for_relation', ['name' => $patientName, 'relationship' => $relationship])
            : __('mail.appointments.booked_for_other', ['name' => $patientName]);
    }
}
