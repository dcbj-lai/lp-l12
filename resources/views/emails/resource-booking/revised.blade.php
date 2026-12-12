<x-facilities.email title="Reservation revised — For Approval">
    <p style="margin:0 0 16px"><strong>{{ $reservation->title }}</strong><br><span style="color:#71717a">Reservation #{{ $reservation->id }}</span></p>
    <div style="padding:14px 16px;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;margin-bottom:24px"><strong style="color:#92400e">Approval required</strong><p style="margin:6px 0 0">Your revised reservation requires approval again. Revisions are subject to availability and are not guaranteed. Any previous approval no longer applies.</p></div>
    <h2 style="font-size:17px;margin:24px 0 12px">What changed</h2>
    <p style="margin:0 0 12px"><strong>Reason for revision:</strong><br>{{ $revision->reason }}</p>
    <table width="100%" cellpadding="10" cellspacing="0" style="border-collapse:collapse;table-layout:fixed;font-size:14px;margin-bottom:24px">
        @foreach($revision->changes() as $label => $change)
            <tr><th colspan="2" align="left" style="padding:12px 10px 6px;background:#fafafa;border-top:1px solid #e4e4e7">{{ $label }}</th></tr>
            <tr>
                <td width="50%" valign="top" style="border-bottom:1px solid #e4e4e7;overflow-wrap:anywhere;word-break:break-word;white-space:pre-line"><span style="font-size:12px;color:#71717a">Previous</span><br>{{ $change[0] }}</td>
                <td width="50%" valign="top" style="border-bottom:1px solid #e4e4e7;background:#fffbeb;overflow-wrap:anywhere;word-break:break-word;white-space:pre-line"><span style="font-size:12px;color:#92400e">Revised</span><br><strong>{{ $change[1] }}</strong></td>
            </tr>
        @endforeach
    </table>
    <h2 style="font-size:17px;margin:24px 0 12px">Reservation details</h2>
    @php($detailRows = [
        'Event schedule' => $reservation->start_datetime->format('M j, Y g:i A').'–'.$reservation->end_datetime->format('M j, Y g:i A'),
        'Rooms' => $reservation->room_names,
        'Name' => $reservation->requester_name,
        'Email' => $reservation->requester_email,
        'Number of pax' => $reservation->number_of_pax,
        'Setup arrangement' => $reservation->setup_arrangement,
        'Contact number' => $reservation->contact_number,
        'Equipment' => $reservation->equipment->map(fn($item) => $item->name.' × '.$item->pivot->quantity)->join(', ') ?: 'None',
        'Disposables and consumables' => $reservation->consumables ?: 'None',
        'Notes' => $reservation->notes ?: 'None',
    ])
    <table width="100%" cellpadding="10" cellspacing="0" style="border-collapse:collapse;table-layout:fixed;font-size:14px">
        @foreach($detailRows as $label => $value)<tr style="border-bottom:1px solid #e4e4e7"><th width="35%" align="left" valign="top" style="font-weight:600;color:#52525b;overflow-wrap:anywhere">{{ $label }}</th><td width="65%" valign="top" style="overflow-wrap:anywhere;word-break:break-word;white-space:pre-line">{{ $value }}</td></tr>@endforeach
    </table>
    <p style="padding:14px 16px;background:#f4f4f5;border-radius:8px;font-size:13px;color:#52525b">Existing SOAs and payment records are retained. Facilities will review any billing adjustments separately.</p>
    @include('emails.resource-booking.requester-actions')
</x-facilities.email>
