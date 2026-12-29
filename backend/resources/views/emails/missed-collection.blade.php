@extends('emails.layout')

@section('title', 'Missed collection – ' . ($task->bin->bin_code ?? 'bin'))

@section('content')
  <h2 style="margin:0 0 16px;font-size:22px;color:#e67e22;">Missed collection reported</h2>

  <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">
    A scheduled collection was marked as missed. The details are below.
  </p>

  <table width="100%" cellpadding="0" cellspacing="0"
         style="background:#f9f9f9;border:1px solid #e0e0e0;border-radius:6px;margin:0 0 24px;">
    <tr>
      <td style="padding:16px 20px;">
        <table cellpadding="4" cellspacing="0" width="100%">
          <tr>
            <td style="font-size:13px;color:#888;width:160px;vertical-align:top;">Bin</td>
            <td style="font-size:14px;font-weight:bold;">
              {{ $task->bin->bin_code ?? '—' }}
              @if($task->bin?->location_description)
                – {{ $task->bin->location_description }}
              @endif
            </td>
          </tr>
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Scheduled date</td>
            <td style="font-size:14px;">{{ $task->scheduled_date->toFormattedDateString() }}</td>
          </tr>
          @if($task->scheduled_time)
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Scheduled time</td>
            <td style="font-size:14px;">{{ substr($task->scheduled_time, 0, 5) }}</td>
          </tr>
          @endif
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Route</td>
            <td style="font-size:14px;">{{ $task->route->name ?? '—' }}</td>
          </tr>
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Collector</td>
            <td style="font-size:14px;">{{ $task->collector->full_name ?? '—' }}</td>
          </tr>
          @if($task->notes)
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;padding-top:8px;">Notes</td>
            <td style="font-size:14px;padding-top:8px;">{{ $task->notes }}</td>
          </tr>
          @endif
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;padding-top:8px;">Current fill level</td>
            <td style="font-size:14px;padding-top:8px;">
              @if($task->bin)
                {{ $task->bin->fill_level }}%
                @if($task->bin->fill_level >= 85)
                  <span style="color:#c0392b;font-weight:bold;">(full)</span>
                @endif
              @else
                —
              @endif
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>

  <p style="margin:0;font-size:13px;color:#888;line-height:1.6;">
    Sign in to the SmartWaste admin dashboard to reschedule this collection.
  </p>
@endsection
