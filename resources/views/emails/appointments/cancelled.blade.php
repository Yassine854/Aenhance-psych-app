<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial; background:#fff; margin:0; padding:0; }
    .container { max-width:600px; margin:24px auto; border:1px solid #eee; border-radius:8px; overflow:hidden; }
    .header { background: linear-gradient(90deg,#ff6b6b,#ff3b3b); color:#fff; padding:18px 24px; }
    .title { font-size:18px; font-weight:700; margin:0 0 6px 0; }
    .subtitle { font-size:13px; opacity:0.95; margin:0; }
    .body { padding:20px 24px; color:#333; }
    .meta { background:#fff6f6; border:1px solid #ffd6d6; padding:12px; border-radius:6px; margin:12px 0; }
    .label { font-weight:600; color:#b00020; }
    .footer { padding:14px 24px; font-size:12px; color:#777; background:#fff; }
    a.button { display:inline-block; background:#ff3b3b; color:#fff; padding:10px 14px; border-radius:6px; text-decoration:none; margin-top:8px; }
  </style>
</head>
<body>
  <div class="container">
    <div class="header">
      <p class="title">{{ __('mail.appointments.cancelled.title') }}</p>
      <p class="subtitle">{{ __('mail.appointments.cancelled.subtitle') }}</p>
    </div>
    <div class="body">
      <p>{{ __('mail.appointments.cancelled.greeting', ['name' => $recipient->name]) }}</p>
      <p>{{ __('mail.appointments.cancelled.body', ['id' => $appointment->id, 'counterpart' => $counterpart->name]) }}</p>

      <div class="meta">
        <p><span class="label">{{ __('mail.appointments.attendee') }}</span> {{ $attendeeName }}</p>
        <p><span class="label">{{ __('mail.appointments.booking_details') }}</span> {{ $bookingContext ?: __('mail.appointments.booked_for_self') }}</p>
        <p><span class="label">{{ __('mail.appointments.time') }}</span>
        @if($start)
          {{ $start->locale(app()->getLocale())->translatedFormat('l, j M Y H:i') }} - {{ $end ? $end->format('H:i') : '' }}
        @else
          {{ __('mail.appointments.undecided') }}
        @endif
        </p>
        @if(!empty($appointment->cancellation_reason))
          <p><span class="label">{{ __('mail.appointments.cancelled.reason') }}</span> {{ $appointment->cancellation_reason }}</p>
        @endif
        <p><span class="label">{{ __('mail.appointments.cancelled.cancelled_by') }}</span> {{ match ($appointment->canceled_by) {
          'patient' => __('mail.appointments.role_patient'),
          'psychologist' => __('mail.appointments.role_psychologist'),
          'admin' => __('mail.appointments.role_admin'),
          default => __('mail.appointments.unknown'),
        } }}</p>
      </div>

      <p>{{ __('mail.appointments.cancelled.reschedule') }}</p>
      <p><a class="button" href="{{ config('app.url') }}">{{ __('mail.appointments.cancelled.open_app') }}</a></p>
    </div>
    <div class="footer">
      <p>{{ __('mail.appointments.cancelled.thanks') }}<br>{{ __('mail.appointments.cancelled.team', ['app' => config('app.name')]) }}</p>
    </div>
  </div>
</body>
</html>
