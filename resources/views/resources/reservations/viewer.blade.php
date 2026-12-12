<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Facilities reservations · LP</title>@vite(['resources/css/app.css'])</head>
<body class="bg-zinc-50 text-zinc-800">
<main class="mx-auto max-w-5xl p-6 space-y-5">
    <header class="flex items-center justify-between gap-4">
        <div><h1 class="text-2xl font-semibold">Facilities reservations</h1><p class="text-sm text-zinc-500">Facilities Viewer · {{ auth()->user()->name }}</p></div>
        <form method="POST" action="{{ route('logout') }}">@csrf<button class="rounded-lg border bg-white px-4 py-2">Log out</button></form>
    </header>
    <nav aria-label="Reservation status" class="inline-flex rounded-lg border bg-zinc-100 p-1">
        @foreach(['pending' => 'For Approval', 'approved' => 'Approved'] as $tabStatus => $label)
            <a href="{{ route('resources.reservations.index', ['status' => $tabStatus, 'sort' => $direction, 'search' => $search]) }}" @if($status === $tabStatus) aria-current="page" @endif class="rounded-md px-4 py-2 font-medium {{ $status === $tabStatus ? 'bg-white shadow-sm' : '' }}">{{ $label }}</a>
        @endforeach
    </nav>
    <form method="GET" class="flex flex-wrap items-center gap-2">
        <input type="hidden" name="status" value="{{ $status }}">
        <label for="reservation-search" class="sr-only">Search reservations</label>
        <input id="reservation-search" type="search" name="search" value="{{ $search }}" maxlength="200" placeholder="Event, date, name, email, room, or #number" class="min-w-0 rounded-md border p-2">
        <button type="submit" class="rounded-md border bg-white px-3 py-2">Search</button>
        @if ($search !== '')<a class="text-sm text-blue-700 underline" href="{{ route('resources.reservations.index', ['status' => $status, 'sort' => $direction]) }}">Clear search</a>@endif
        <label for="sort">Sort by event date</label>
        <select id="sort" name="sort" onchange="this.form.requestSubmit()" class="rounded-md border p-2">
            <option value="asc" @selected($direction === 'asc')>Earliest first</option>
            <option value="desc" @selected($direction === 'desc')>Latest first</option>
        </select>
    </form>
    @forelse($reservations as $reservation)
        <x-facilities.reservation-card :title="$reservation->title" :recurring="(bool) $reservation->recurrence_series_id"
            :metadata="$reservation->start_datetime->format('M j'.(now()->year !== $reservation->start_datetime->year ? ', Y' : '').' · g:i A').'–'.($reservation->start_datetime->isSameDay($reservation->end_datetime) ? $reservation->end_datetime->format('g:i A') : $reservation->end_datetime->format('M j · g:i A')).' · '.$reservation->room_names">
            <x-slot:badges><span class="rounded-md px-2 py-1 text-xs {{ $status === 'approved' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' }}">{{ $status === 'approved' ? 'Approved' : 'For Approval' }}</span></x-slot:badges>
            <p class="text-sm text-zinc-500">{{ $reservation->start_datetime->format('M j, Y g:i A') }}–{{ $reservation->end_datetime->format('M j, Y g:i A') }} · {{ $reservation->room_names }}</p>
            <div><span class="rounded-md px-2 py-1 text-sm {{ $status === 'approved' ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800' }}">{{ $status === 'approved' ? 'Approved' : 'For Approval' }}</span>@if($reservation->recurrence_series_id)<span class="ml-2 text-sm">Recurring event · {{ $reservation->recurrence_position }} of {{ $reservation->recurrence_total }} · {{ $reservation->recurrence_label }}</span>@endif</div>
            <p>{{ $reservation->number_of_pax }} pax · {{ $reservation->setup_arrangement }} setup</p>
            <div class="min-w-0 break-words">
                <p class="text-xs text-zinc-500">Requested by</p>
                <p>{{ $reservation->requester_name ?: 'Name not provided' }}</p>
                <p>{{ $reservation->requester_email }}</p>
            </div>
            @include('resources.reservations.upload-status', ['booking' => $reservation])
            @if($reservation->equipment->isNotEmpty())<p>Equipment: {{ $reservation->equipment->map(fn ($item) => $item->name . ' × ' . $item->pivot->quantity)->join(', ') }}</p>@endif
            @if($reservation->notes)<p class="whitespace-pre-line">Notes: {{ $reservation->notes }}</p>@endif
            <x-facilities.floor-plan-button :reservation="$reservation" />
            @if($reservation->recurrence_series_id)
                <x-facilities.reservation-card title="View recurring dates" metadata="">
                    <div class="mt-3 space-y-3">
                        @foreach($seriesDates->get($reservation->recurrence_series_id, collect()) as $date)
                            <section class="rounded-md border p-3 space-y-1">
                                <p class="font-medium">{{ $date->start_datetime->format('M j, Y g:i A') }}–{{ $date->end_datetime->format('M j, Y g:i A') }}</p>
                                <p>{{ $date->status === 'approved' ? 'Approved' : 'For Approval' }} · {{ $date->room_names }}</p>
                                <p>{{ $date->number_of_pax }} pax · {{ $date->setup_arrangement }} setup</p>
                                <div class="min-w-0 break-words">
                                    <p class="text-xs text-zinc-500">Requested by</p>
                                    <p>{{ $date->requester_name ?: 'Name not provided' }}</p>
                                    <p>{{ $date->requester_email }}</p>
                                </div>
                                @include('resources.reservations.upload-status', ['booking' => $date])
                                @if($date->equipment->isNotEmpty())<p>Equipment: {{ $date->equipment->map(fn ($item) => $item->name . ' × ' . $item->pivot->quantity)->join(', ') }}</p>@endif
                                @if($date->notes)<p class="whitespace-pre-line">Notes: {{ $date->notes }}</p>@endif
                                <x-facilities.floor-plan-button :reservation="$date" />
                            </section>
                        @endforeach
                    </div>
                </x-facilities.reservation-card>
            @endif
        </x-facilities.reservation-card>
    @empty<p>No {{ $status === 'approved' ? 'approved reservations' : 'reservations for approval' }}.</p>@endforelse
    {{ $reservations->links() }}
    <x-facilities.document-preview />
</main>
</body></html>
