@extends('emails.layout')

@section('title', $changeTitle)

@section('content')
  <h2 style="margin:0 0 16px;font-size:22px;color:#1a7f4b;">{{ $changeTitle }}</h2>

  <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">
    {{ $changeMessage }}
  </p>

  <table width="100%" cellpadding="0" cellspacing="0"
         style="background:#f9f9f9;border:1px solid #e0e0e0;border-radius:6px;margin:0 0 24px;">
    <tr>
      <td style="padding:16px 20px;">
        <table cellpadding="4" cellspacing="0" width="100%">
          <tr>
            <td style="font-size:13px;color:#888;width:120px;vertical-align:top;">Zone</td>
            <td style="font-size:14px;font-weight:bold;">{{ $zoneName }}</td>
          </tr>
          @if($schedule->day_of_week)
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Day</td>
            <td style="font-size:14px;">{{ ucfirst($schedule->day_of_week) }}</td>
          </tr>
          @endif
          @if($schedule->pickup_time)
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Time</td>
            <td style="font-size:14px;">{{ substr($schedule->pickup_time, 0, 5) }}</td>
          </tr>
          @endif
          @if($schedule->route?->name)
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Route</td>
            <td style="font-size:14px;">{{ $schedule->route->name }}</td>
          </tr>
          @endif
        </table>
      </td>
    </tr>
  </table>

  <p style="margin:0;font-size:13px;color:#888;line-height:1.6;">
    Sign in to SmartWaste Kombolcha to view the full schedule for your zone.
  </p>
@endsection
