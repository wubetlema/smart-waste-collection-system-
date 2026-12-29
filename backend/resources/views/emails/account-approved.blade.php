@extends('emails.layout')

@section('title', 'Account Approved')

@section('content')
  <h2 style="margin:0 0 16px;font-size:22px;color:#1a7f4b;">Your account has been approved</h2>

  <p style="margin:0 0 12px;font-size:15px;line-height:1.6;">
    Hello {{ $user->full_name }},
  </p>

  <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">
    Your SmartWaste Kombolcha citizen account has been reviewed and approved by an
    administrator. You can now sign in and start using the platform.
  </p>

  <table cellpadding="0" cellspacing="0" style="margin:0 0 24px;">
    <tr>
      <td style="background:#1a7f4b;border-radius:4px;padding:12px 28px;">
        <a href="{{ rtrim(config('app.url'), '/') }}/frontend/pages/login.html"
           style="color:#ffffff;font-size:15px;font-weight:bold;text-decoration:none;">
          Sign in to SmartWaste
        </a>
      </td>
    </tr>
  </table>

  <p style="margin:0;font-size:13px;color:#888;line-height:1.6;">
    If you did not register for this service, you can safely ignore this message.
  </p>
@endsection
