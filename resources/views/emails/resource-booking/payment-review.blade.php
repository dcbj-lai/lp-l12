<x-facilities.email :title="$title">
<p style="white-space:pre-line">{{ $messageText }}</p>
@if(!$reservationId)<p><a href="{{ $actionUrl }}" style="display:inline-block;background:#18181b;color:white;padding:12px 18px;border-radius:6px">{{ $actionLabel }}</a></p>@endif
@include('emails.resource-booking.requester-actions')

</x-facilities.email>
