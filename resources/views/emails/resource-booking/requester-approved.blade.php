<!DOCTYPE html>
<html>

<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
</head>

<body style="margin:0;padding:0;background:#f4f4f5;font-family:Arial,Helvetica,sans-serif;">

    <table width="100%" cellpadding="0" cellspacing="0" style="padding:20px;">
        <tr>
            <td align="center">

                <table width="100%" cellpadding="0" cellspacing="0"
                    style="max-width:600px;background:#ffffff;border-radius:8px;border:1px solid #e4e4e7;overflow:hidden;">

                    <!-- Header -->
                    <tr>
                        <td style="background:#16a34a;color:white;padding:16px 20px;font-weight:bold;">
                            Booking Approved
                        </td>
                    </tr>

                    <!-- Content -->
                    <tr>
                        <td style="padding:20px;font-size:14px;color:#18181b;">

                            <p style="margin:0 0 12px;">
                                Your booking has been <strong>approved</strong>. Please see the details below.
                            </p>

                            <p><strong>Title:</strong><br>{{ $reservation->title }}</p>

                            <p>
                                <strong>Schedule:</strong><br>
                                {{ \Carbon\Carbon::parse($reservation->start_datetime)->format('M d, Y h:i A') }}
                                →
                                {{ \Carbon\Carbon::parse($reservation->end_datetime)->format('M d, Y h:i A') }}
                            </p>

                            @if ($reservation->resource)
                                <p><strong>Rooms:</strong><br>{{ $reservation->room_names }}</p>
                            @endif

                            @if ($reservation->equipment->count())
                                <p><strong>Equipment:</strong></p>
                                <ul>
                                    @foreach ($reservation->equipment as $item)
                                        <li>{{ $item->name }} × {{ $item->pivot->quantity }}</li>
                                    @endforeach
                                </ul>
                            @endif

                            @if ($reservation->notes)
                                <p><strong>Notes:</strong><br>{{ $reservation->notes }}</p>
                            @endif

                            @if (filled($reservation->approval_note))
                                <div style="margin:16px 0;padding:12px 16px;background:#f0fdf4;border-left:4px solid #16a34a;border-radius:4px;">
                                    <strong>Approval note:</strong><br>
                                    <div style="margin-top:6px;white-space:pre-line;">{{ $reservation->approval_note }}</div>
                                </div>
                            @endif

                            <p style="margin-top:16px;">
                                Status: <strong style="color:#16a34a;">APPROVED</strong>
                            </p>

                        </td>
                    </tr>

                    <tr><td style="padding:0 24px 16px">@include('emails.resource-booking.manage-link')</td></tr>
                    <!-- Footer -->
                    <tr>
                        <td
                            style="padding:12px;text-align:center;font-size:12px;color:#71717a;border-top:1px solid #e4e4e7;">
                            Life Portal • Resource Booking
                        </td>
                    </tr>

                </table>

            </td>
        </tr>
    </table>

</body>

</html>
