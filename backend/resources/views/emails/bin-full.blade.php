@extends('emails.layout')

@section('title', 'Bin ' . $bin->bin_code . ' is full')

@section('content')
  <h2 style="margin:0 0 16px;font-size:22px;color:#c0392b;">
    Waste bin is full
  </h2>

  <p style="margin:0 0 20px;font-size:15px;line-height:1.6;">
    Bin <strong>{{ $bin->bin_code }}</strong> has reached
    <strong>{{ $bin->fill_level }}%</strong> capacity and requires collection.
  </p>

  <table width="100%" cellpadding="0" cellspacing="0"
         style="background:#f9f9f9;border:1px solid #e0e0e0;border-radius:6px;margin:0 0 24px;">
    <tr>
      <td style="padding:16px 20px;">
        <table cellpadding="4" cellspacing="0" width="100%">
          <tr>
            <td style="font-size:13px;color:#888;width:160px;vertical-align:top;">Bin code</td>
            <td style="font-size:14px;font-weight:bold;">{{ $bin->bin_code }}</td>
          </tr>
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Location</td>
            <td style="font-size:14px;">{{ $bin->location_description }}</td>
          </tr>
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Zone</td>
            <td style="font-size:14px;">{{ $bin->zone->name ?? '—' }}</td>
          </tr>
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Waste type</td>
            <td style="font-size:14px;">{{ ucfirst($bin->waste_type) }}</td>
          </tr>
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Fill level</td>
            <td style="font-size:14px;">
              <span style="color:#c0392b;font-weight:bold;">{{ $bin->fill_level }}%</span>
            </td>
          </tr>
          @if($bin->last_collected_at)
          <tr>
            <td style="font-size:13px;color:#888;vertical-align:top;">Last collected</td>
            <td style="font-size:14px;">{{ $bin->last_collected_at->toFormattedDateString() }}</td>
          </tr>
          @endif
        </table>
      </td>
    </tr>
  </table>

  <p style="margin:0;font-size:13px;color:#888;line-height:1.6;">
    Sign in to the SmartWaste admin dashboard to assign or view collection tasks for this bin.
  </p>
@endsection
