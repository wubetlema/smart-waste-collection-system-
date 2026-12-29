<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>@yield('title', 'SmartWaste Kombolcha')</title>
</head>
<body style="margin:0;padding:0;background:#f4f7f6;font-family:Arial,Helvetica,sans-serif;color:#333;">
  <table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f7f6;padding:32px 0;">
    <tr>
      <td align="center">
        <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;background:#ffffff;border-radius:8px;overflow:hidden;box-shadow:0 2px 8px rgba(0,0,0,.08);">

          {{-- Header --}}
          <tr>
            <td style="background:#1a7f4b;padding:28px 32px;">
              <p style="margin:0;font-size:20px;font-weight:bold;color:#ffffff;letter-spacing:.5px;">
                ♻ SmartWaste Kombolcha
              </p>
            </td>
          </tr>

          {{-- Body --}}
          <tr>
            <td style="padding:32px;">
              @yield('content')
            </td>
          </tr>

          {{-- Footer --}}
          <tr>
            <td style="background:#f4f7f6;padding:20px 32px;border-top:1px solid #e0e0e0;">
              <p style="margin:0;font-size:12px;color:#888;line-height:1.6;">
                This message was sent by SmartWaste Kombolcha. Please do not reply to this email.<br>
                If you have questions, contact your administrator.
              </p>
            </td>
          </tr>

        </table>
      </td>
    </tr>
  </table>
</body>
</html>
