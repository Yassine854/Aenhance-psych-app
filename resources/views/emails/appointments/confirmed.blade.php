<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('mail.appointments.confirmed.title') }}</title>
</head>
<body style="margin:0;background:#f3f6fb;font-family:Inter,Segoe UI,Roboto,Arial,sans-serif;color:#0f172a;">
@php
    $localStart = $start ? $start->copy()->timezone(config('app.timezone')) : null;
    $localEnd = $end ? $end->copy()->timezone(config('app.timezone')) : null;
    $month = $localStart ? $localStart->locale(app()->getLocale())->translatedFormat('M') : '--';
    $day = $localStart ? $localStart->format('d') : '--';
    $dow = $localStart ? $localStart->locale(app()->getLocale())->translatedFormat('l') : '--';
    $timeRange = $localStart && $localEnd
        ? $localStart->format('H:i').' - '.$localEnd->format('H:i').' ('.config('app.timezone').')'
        : '--';

    $utcStart = $start ? $start->copy()->utc()->format('Ymd\\THis\\Z') : '';
    $utcEnd = $end ? $end->copy()->utc()->format('Ymd\\THis\\Z') : '';
    $title = rawurlencode(__('mail.appointments.confirmed.subject', ['id' => $appointment->id]));
    $details = rawurlencode(__('mail.appointments.confirmed.calendar_link_description', [
        'name' => $counterpart->name ?? __('mail.appointments.counterpart'),
        'attendee' => $attendeeName,
        'app' => config('app.name'),
    ]));
    $location = rawurlencode(config('app.url'));
    $googleCalendarUrl = $utcStart && $utcEnd
        ? 'https://calendar.google.com/calendar/render?action=TEMPLATE&text='.$title.'&dates='.$utcStart.'/'.$utcEnd.'&details='.$details.'&location='.$location
        : null;
    $outlookCalendarUrl = $utcStart && $utcEnd
        ? 'https://outlook.live.com/calendar/0/deeplink/compose?subject='.$title.'&startdt='.$utcStart.'&enddt='.$utcEnd.'&body='.$details.'&location='.$location
        : null;
@endphp

    <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="padding:24px 12px;">
        <tr>
            <td align="center">
                <table role="presentation" cellpadding="0" cellspacing="0" width="640" style="max-width:640px;background:#ffffff;border-radius:18px;overflow:hidden;box-shadow:0 18px 45px rgba(15,23,42,0.10);">
                    <tr>
                        <td style="padding:28px 28px 22px;background:linear-gradient(135deg,#5997ac 0%,#af5166 100%);color:#ffffff;">
                            <div style="font-size:12px;letter-spacing:0.12em;opacity:.9;text-transform:uppercase;font-weight:700;">{{ config('app.name') }}</div>
                            <h1 style="margin:8px 0 0;font-size:27px;line-height:1.2;font-weight:800;">{{ __('mail.appointments.confirmed.title') }}</h1>
                            <p style="margin:10px 0 0;font-size:15px;opacity:.95;">{{ __('mail.appointments.confirmed.subtitle') }}</p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:26px 28px 10px;">
                            <p style="margin:0 0 16px;font-size:15px;color:#334155;">{{ __('mail.appointments.confirmed.greeting', ['name' => $recipient->name, 'id' => $appointment->id]) }}</p>

                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border:1px solid #e2e8f0;border-radius:14px;overflow:hidden;background:#f8fafc;">
                                <tr>
                                    <td width="108" valign="top" style="padding:16px 12px;background:#ffffff;border-right:1px solid #e2e8f0;text-align:center;">
                                        <div style="font-size:11px;font-weight:800;letter-spacing:.12em;color:#64748b;">{{ $month }}</div>
                                        <div style="font-size:34px;line-height:1.1;font-weight:900;color:#0f172a;">{{ $day }}</div>
                                        <div style="font-size:12px;color:#64748b;">{{ $dow }}</div>
                                    </td>
                                    <td valign="top" style="padding:16px 18px;">
                                        <div style="font-size:13px;color:#64748b;margin-bottom:4px;">{{ __('mail.appointments.time') }}</div>
                                        <div style="font-size:16px;font-weight:700;color:#0f172a;margin-bottom:12px;">{{ $timeRange }}</div>

                                        <div style="font-size:13px;color:#64748b;margin-bottom:4px;">{{ __('mail.appointments.with') }}</div>
                                        <div style="font-size:16px;font-weight:700;color:#0f172a;margin-bottom:12px;">{{ $counterpart->name ?? __('mail.appointments.counterpart') }}</div>

                                        <div style="font-size:13px;color:#64748b;margin-bottom:4px;">{{ __('mail.appointments.attendee') }}</div>
                                        <div style="font-size:16px;font-weight:700;color:#0f172a;margin-bottom:12px;">{{ $attendeeName }}</div>

                                        @if(!empty($bookingContext))
                                            <div style="font-size:13px;color:#64748b;margin-bottom:4px;">{{ __('mail.appointments.booking_details') }}</div>
                                            <div style="font-size:15px;font-weight:600;color:#0f172a;">{{ $bookingContext }}</div>
                                        @else
                                            <div style="font-size:13px;color:#64748b;margin-bottom:4px;">{{ __('mail.appointments.booking_details') }}</div>
                                            <div style="font-size:15px;font-weight:600;color:#0f172a;">{{ __('mail.appointments.booked_for_self') }}</div>
                                        @endif
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:16px 28px 10px;">
                            <p style="margin:0 0 10px;font-size:14px;color:#334155;">{{ __('mail.appointments.confirmed.calendar_attachment') }}</p>
                            @if($googleCalendarUrl || $outlookCalendarUrl)
                                <table role="presentation" cellpadding="0" cellspacing="0" style="margin-top:12px;">
                                    <tr>
                                        @if($googleCalendarUrl)
                                            <td style="padding-right:8px;padding-bottom:8px;">
                                                <a href="{{ $googleCalendarUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:10px 14px;border-radius:10px;background:#0f172a;color:#ffffff;text-decoration:none;font-size:13px;font-weight:700;">{{ __('mail.appointments.confirmed.google') }}</a>
                                            </td>
                                        @endif
                                        @if($outlookCalendarUrl)
                                            <td style="padding-bottom:8px;">
                                                <a href="{{ $outlookCalendarUrl }}" target="_blank" rel="noopener" style="display:inline-block;padding:10px 14px;border-radius:10px;background:#ffffff;color:#0f172a;text-decoration:none;font-size:13px;font-weight:700;border:1px solid #cbd5e1;">{{ __('mail.appointments.confirmed.outlook') }}</a>
                                            </td>
                                        @endif
                                    </tr>
                                </table>
                            @endif
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:18px 28px 26px;">
                            <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="border-top:1px solid #e2e8f0;padding-top:14px;">
                                <tr>
                                    <td style="font-size:12px;color:#64748b;line-height:1.6;">
                                        {{ __('mail.appointments.confirmed.footer') }}
                                        <br>
                                        {{ config('app.name') }}
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
