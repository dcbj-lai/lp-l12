<h2>Reservation revised — For Approval</h2>
<p>{{ $reservation->title }} · Reservation #{{ $reservation->id }}</p>
<p>Your revised reservation requires approval again. Revisions are subject to availability and are not guaranteed. Any previous approval no longer applies.</p>
<p><strong>Event schedule:</strong> {{ $reservation->start_datetime->format('M j, Y g:i A') }}–{{ $reservation->end_datetime->format('M j, Y g:i A') }}<br><strong>Rooms:</strong> {{ $reservation->room_names }}</p>
<p><strong>Name:</strong> {{ $reservation->requester_name }}<br><strong>Email:</strong> {{ $reservation->requester_email }}<br><strong>Number of pax:</strong> {{ $reservation->number_of_pax }}<br><strong>Setup arrangement:</strong> {{ $reservation->setup_arrangement }}<br><strong>Contact number:</strong> {{ $reservation->contact_number }}<br><strong>Equipment:</strong> {{ $reservation->equipment->map(fn($item) => $item->name.' × '.$item->pivot->quantity)->join(', ') ?: 'None' }}<br><strong>Disposables and consumables:</strong> {{ $reservation->consumables ?: 'None' }}<br><strong>Notes:</strong> {{ $reservation->notes ?: 'None' }}</p>
<p><strong>Reason:</strong> {{ $revision->reason }}</p>
<table cellpadding="8" cellspacing="0" border="1"><thead><tr><th>Changed detail</th><th>Previous</th><th>Revised</th></tr></thead><tbody>
@foreach($revision->changes() as $label => $change)<tr><th>{{ $label }}</th><td>{{ $change[0] }}</td><td><strong>{{ $change[1] }}</strong></td></tr>@endforeach
</tbody></table>
<p>Existing SOAs and payment records are retained. Facilities will review any billing adjustments separately.</p>
@include('emails.resource-booking.requester-actions')
<p>For questions or concerns, contact <a href="mailto:events.facilities@life.edu.ph">events.facilities@life.edu.ph</a>.</p>
