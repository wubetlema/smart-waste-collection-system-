@extends('emails.layout')

@section('title', 'Report ' . $reference . ' ' . ucfirst($newStatus))

@section('content')
  @if($newStatus === 'resolved')
    <h2 style="margin:0 0 16px;font-size:22px;color:#1a7f4b;">Your report has been resolved</h2>
  @elseif($newStatus === 'rejected')
    <h2 style="margin:0 0 16px;font-size:22px;color:#c0392b;">Your report could not be actioned</h2>
  @else
    <h2 style="margin:0 0 16px;font-size:22px;color:#1a7f4b;">Your report has been updated</h2>
  @endif

  <p style="margin:0 0 12px;font-size:15px;line-height:1.6;">
    Hello {{ $report->citizen->full_name }},
  </p>

  <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">
    Your waste report <strong>{{ $reference }}</strong> has been updated.
  </p>

  <table width="100%" cellpadding="0" cellspacing="0"
         style="background:#f9f9f9;border:1px solid #e0e0e0;border-radius:6px;margin:0 0 24px;">
    <tr>
      <td style="padding:16px 20px;">
        <table cellpadding="4" cellspacing="0" width="100%">
          <tr>
            <td style="font-size:13px;color:#888;width:140px;vertical-align:top;">Reference</td>
            <td style="font-size:14px;font-weight:bold;">{{ $reference }}</td>
          </tr>
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Issue type</td>
            <td style="font-size:14px;">{{ ucwords(str_replace('_', ' ', $report->issue_type)) }}</td>
          </tr>
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Status</td>
            <td style="font-size:14px;">
              @if($newStatus === 'resolved')
                <span style="color:#1a7f4b;font-weight:bold;">Resolved ✓</span>
              @elseif($newStatus === 'rejected')
                <span style="color:#c0392b;font-weight:bold;">Not actioned</span>
              @else
                {{ ucfirst($newStatus) }}
              @endif
            </td>
          </tr>
          @if($notes)
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;padding-top:8px;">Notes</td>
            <td style="font-size:14px;padding-top:8px;">{{ $notes }}</td>
          </tr>
          @endif
        </table>
      </td>
    </tr>
  </table>

  @if($newStatus === 'resolved')
  <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">
    Thank you for helping keep Kombolcha clean. Your report has been reviewed and
    the issue has been addressed by our team.
  </p>
  @elseif($newStatus === 'rejected')
  <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">
    Our team reviewed your report but was unable to action it at this time.
    The reason is noted above. You are welcome to submit a new report if the
    issue persists or if you have additional information.
  </p>
  @endif

  <p style="margin:0;font-size:13px;color:#888;line-height:1.6;">
    You can view all your reports by signing in to SmartWaste Kombolcha.
  </p>
@endsection
