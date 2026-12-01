@if($reservation->latestRequesterRevision)
    @php $requesterRevision = $reservation->latestRequesterRevision; @endphp
    <details class="rounded-md border p-3 text-sm">
        <summary class="cursor-pointer font-medium">Requester revision{{ $reservation->status === 'pending' ? ' · Awaiting approval' : '' }} · {{ $requesterRevision->created_at->format('M j, Y g:i A') }}</summary>
        <p class="mt-2 whitespace-pre-line">Reason: {{ $requesterRevision->reason }}</p>
        @if($reservation->status === 'pending')<p class="mt-2">This booking requires approval again. Previous approval no longer applies. Existing SOAs and payment records are retained.</p>@endif
        <div class="mt-2 overflow-x-auto"><table class="w-full text-left"><thead><tr><th class="p-2">Detail</th><th class="p-2">Previous</th><th class="p-2">Revised</th></tr></thead><tbody>
        @foreach($requesterRevision->changes() as $label => $change)<tr class="border-t"><th class="p-2 align-top">{{ $label }}</th><td class="p-2 align-top whitespace-pre-line">{{ $change[0] }}</td><td class="p-2 align-top whitespace-pre-line font-medium">{{ $change[1] }}</td></tr>@endforeach
        </tbody></table></div>
    </details>
@endif
