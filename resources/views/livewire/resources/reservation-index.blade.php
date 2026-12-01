<div class="space-y-5" x-data x-on:wheel.capture="if ($event.target.matches('input[type=number]')) $event.target.blur()">
    @php
        $isFacilityAdmin = auth()->user()->hasRole('facility.admin');
        $unsentEditCounts = $isFacilityAdmin ? $this->unsentEditCounts : [];
    @endphp
    @if ($isFacilityAdmin)<livewire:resources.create-soa />@endif
    @error('archiveAction')<p role="alert" class="rounded-md bg-red-50 p-3 text-sm text-red-700">{{ $message }}</p>@enderror

    <div class="inline-flex max-w-full flex-wrap rounded-lg border border-zinc-200 bg-zinc-100 p-1 dark:border-zinc-700 dark:bg-zinc-800" role="tablist" aria-label="Reservation status">
        @foreach (['all' => 'All', 'pending' => 'For Approval', 'approved' => 'Approved', 'archive' => 'Done', 'rejected' => 'Rejected', 'deleted' => 'Deleted'] as $status => $label)
            <button type="button" role="tab" aria-selected="{{ $statusFilter === $status ? 'true' : 'false' }}" wire:click="$set('statusFilter', '{{ $status }}')"
                class="rounded-md px-4 py-2 text-sm font-medium {{ $statusFilter === $status ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-700 dark:text-white' : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white' }}">{{ $label }}</button>
        @endforeach
    </div>

    @if ($statusFilter === 'approved')
        <div><div class="inline-flex max-w-full flex-wrap rounded-lg border border-zinc-200 bg-zinc-100 p-1 dark:border-zinc-700 dark:bg-zinc-800" role="tablist" aria-label="Approved billing status">
            @foreach (['all' => 'All', 'unbilled' => 'Unbilled', 'billed' => 'Billed', 'paid' => 'Paid'] as $billing => $billingLabel)
                <button type="button" role="tab" aria-selected="{{ $approvedFilter === $billing ? 'true' : 'false' }}" wire:click="$set('approvedFilter', '{{ $billing }}')" class="rounded-md px-4 py-2 text-sm font-medium {{ $approvedFilter === $billing ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-700 dark:text-white' : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white' }}">{{ $billingLabel }}</button>
            @endforeach
        </div></div>
    @endif

    @if ($statusFilter === 'archive')
        <div>
            <div class="inline-flex max-w-full flex-wrap rounded-lg border border-zinc-200 bg-zinc-100 p-1 dark:border-zinc-700 dark:bg-zinc-800" role="tablist" aria-label="Done payment status">
                @foreach (['all' => 'All', 'paid' => 'Paid', 'no_payment' => 'Complimentary'] as $paymentStatus => $paymentLabel)
                    <button type="button" role="tab" aria-selected="{{ $doneFilter === $paymentStatus ? 'true' : 'false' }}" wire:click="$set('doneFilter', '{{ $paymentStatus }}')"
                        title="{{ $paymentStatus === 'no_payment' ? 'No payment required' : $paymentLabel }}"
                        class="rounded-md px-4 py-2 text-sm font-medium {{ $doneFilter === $paymentStatus ? 'bg-white text-zinc-900 shadow-sm dark:bg-zinc-700 dark:text-white' : 'text-zinc-600 hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white' }}">{{ $paymentLabel }}</button>
                @endforeach
            </div>
        </div>
    @endif

    <flux:modal name="requester-cancellation-review" wire:model="showCancellationReview">
        <div class="space-y-4 p-4">
            <h2 class="text-lg font-semibold">Review requester cancellation</h2>
            @if ($cancellationReviewId)
                @php
                    $review = \App\Models\FacilityReservationCancellation::find($cancellationReviewId);
                    $reviewBooking = $review ? \App\Models\ResourceReservation::withTrashed()->find($review->reservation_id) : null;
                @endphp
                <p>{{ $reviewBooking?->title }} · {{ $reviewBooking?->start_datetime?->format('M j, Y g:i A') }}</p>
                <p class="whitespace-pre-line">Reason: {{ $review?->reason ?: 'Not provided' }}</p>
            @endif
            <p>Confirm only after reviewing SOA, payment, and any refund arrangements with the organizer. Cancellation releases allocations and removes the calendar event. Billing files and payment evidence remain in the deleted reservation; no refund or billing adjustment is issued automatically.</p>
            <div class="flex flex-wrap justify-end gap-2">
                <flux:button wire:click="$set('showCancellationReview', false)">Close</flux:button>
                <flux:button wire:click="resolveCancellationReview(false)" wire:loading.attr="disabled">Decline request</flux:button>
                <flux:button variant="danger" wire:click="resolveCancellationReview(true)" wire:loading.attr="disabled">Confirm cancellation</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="bulk-payment-reminders" wire:model="showBulkReminderModal"><div class="space-y-4 p-4">
        <h2 class="font-semibold">Send payment reminders</h2>
        <p>Send reminders to {{ count($bulkReminderIds) }} eligible unpaid billed reservations. Paid reservations, unsent SOAs, missing email addresses, queued emails, and reminders already sent today are excluded.</p>
        <div class="flex justify-end gap-2"><flux:button wire:click="cancelBulkReminders">Cancel</flux:button><flux:button variant="primary" wire:click="sendBulkReminders" wire:loading.attr="disabled" wire:target="sendBulkReminders" :disabled="count($bulkReminderIds) === 0">Send reminders</flux:button></div>
    </div></flux:modal>

    <div class="flex flex-wrap items-end gap-2 text-sm">
        <div class="w-full sm:mr-2 sm:w-80">
            <label for="reservation-search" class="mb-1 block font-medium">Search reservations</label>
            <input id="reservation-search" type="search" wire:model.live.debounce.400ms="search" maxlength="200"
                placeholder="Event, date, name, email, room, or #number" class="w-full rounded-md border bg-white px-3 py-2 dark:bg-zinc-800">
        </div>
        @if (trim($search) !== '')
            <button type="button" wire:click="$set('search', '')" class="rounded-md border px-3 py-2">Clear search</button>
        @endif
    </div>
    <div class="flex flex-wrap items-center gap-2 text-sm">
        <label for="reservation-records" class="font-medium">Records</label>
        <select id="reservation-records" wire:model.live="archiveFilter" class="rounded-md border bg-white px-3 py-2 dark:bg-zinc-800">
            <option value="active">Active</option>
            <option value="archived">Archived</option>
            <option value="all">All</option>
        </select>
        @if ($statusFilter === 'pending')
            <label for="request-date-sort" class="font-medium">Sort by request date</label>
            <select id="request-date-sort" wire:model.live="requestDateSort" class="rounded-md border bg-white px-3 py-2 dark:bg-zinc-800">
                <option value="desc">Newest first</option>
                <option value="asc">Oldest first</option>
            </select>
        @else
            <label for="event-date-sort" class="font-medium">Sort by event date</label>
            <select id="event-date-sort" wire:model.live="eventDateSort" class="rounded-md border bg-white px-3 py-2 dark:bg-zinc-800">
                <option value="asc">Earliest first</option>
                <option value="desc">Latest first</option>
            </select>
        @endif
        @if ($statusFilter === 'approved' && $approvedFilter === 'billed' && $isFacilityAdmin)
            <div class="ml-auto"><flux:button size="sm" wire:click="selectBulkReminders">Send payment reminders</flux:button></div>
        @endif
    </div>

    @forelse ($this->bookingGroups as $month => $monthlyReservations)
        <section wire:key="reservation-month-{{ $statusFilter }}-{{ $month }}" class="space-y-3">
            <h2 class="text-lg font-semibold">{{ $month }}</h2>
            @foreach ($monthlyReservations->groupBy(fn ($group) => $group['display_date']->format('Y-m-d')) as $date => $dailyReservations)
                <div wire:key="reservation-date-{{ $statusFilter }}-{{ $date }}" class="space-y-2">
                    <h3 class="text-sm font-medium text-zinc-500">{{ $statusFilter === 'pending' ? 'Requested ' : '' }}{{ \Carbon\Carbon::parse($date)->format('l, F j') }}</h3>
                    @foreach ($dailyReservations as $group)
                        @php $res = $group['representative']; @endphp
                        @if ($group['is_series'])
                            <x-facilities.reservation-card wire:key="series-{{ $group['series_id'] }}" :title="$res->title" :recurring="true"
                                :metadata="$res->start_datetime->format('M j'.(now()->year !== $res->start_datetime->year ? ', Y' : '').' · g:i A').'–'.($res->start_datetime->isSameDay($res->end_datetime) ? $res->end_datetime->format('g:i A') : $res->end_datetime->format('M j · g:i A')).' · '.$res->room_names.($group['matched_count'] > 1 ? ' · +'.($group['matched_count'] - 1).' '.\Illuminate\Support\Str::plural('date', $group['matched_count'] - 1) : '')">
                                <x-slot:badges>
                                    @if ($statusFilter === 'deleted')
                                        <flux:badge color="zinc">Deleted</flux:badge>
                                    @else
                                    @if($group['conflict_count'])<flux:badge color="red">Conflict</flux:badge>@endif
                                    @foreach (['pending' => 'For Approval', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $summaryStatus => $summaryLabel)
                                        @if($group['status_counts']->get($summaryStatus, 0))<flux:badge color="{{ $summaryStatus === 'approved' ? 'green' : ($summaryStatus === 'rejected' ? 'red' : 'yellow') }}">{{ $summaryLabel }}{{ $statusFilter === 'all' ? ': '.$group['status_counts']->get($summaryStatus) : '' }}</flux:badge>@endif
                                    @endforeach
                                    @endif
                                </x-slot:badges>
                                <div>
                                    <div class="font-semibold">{{ $res->title }} <span class="text-xs font-normal text-zinc-500">· Recurring event</span></div>
                                    <div class="text-xs text-zinc-500">{{ $res->recurrence_label ?: 'Recurring reservation' }} · {{ $res->room_names }} · @if($res->requester_name){{ $res->requester_name }} · @endif{{ $res->requester_email }}</div>
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <flux:badge color="zinc">{{ $res->recurrence_total ?: $group['matched_count'] }} dates</flux:badge>
                                        @if ($group['conflict_count']) <flux:badge color="red">Conflict with approved booking: {{ $group['conflict_count'] }} {{ \Illuminate\Support\Str::plural('date', $group['conflict_count']) }}</flux:badge> @endif
                                        @if ($statusFilter === 'all')
                                            @foreach (['pending' => 'For Approval', 'approved' => 'Approved', 'rejected' => 'Rejected'] as $status => $label)
                                                @if ($group['status_counts']->get($status, 0)) <flux:badge color="{{ $status === 'approved' ? 'green' : ($status === 'rejected' ? 'red' : 'yellow') }}">{{ $label }}: {{ $group['status_counts']->get($status) }}</flux:badge> @endif
                                            @endforeach
                                        @else
                                            <flux:badge color="{{ $statusFilter === 'approved' ? 'green' : ($statusFilter === 'rejected' ? 'red' : 'yellow') }}">{{ $statusFilter === 'pending' ? 'For Approval' : ucfirst($statusFilter) }}: {{ $group['matched_count'] }}</flux:badge>
                                        @endif
                                    </div>
                                </div>
                                <div class="text-sm text-zinc-600 dark:text-zinc-300">
                                    {{ $group['has_upcoming'] ? 'Next event' : 'Last event' }}: {{ $res->start_datetime->format('M j, Y g:i A') }}–{{ $res->end_datetime->format('g:i A') }}
                                </div>
                                @if ($group['conflict_count']) <div class="text-xs text-red-700 dark:text-red-300">Conflicting resources: {{ implode(', ', $group['conflict_names']) }}. Open the series to see affected dates.</div> @endif
                                <flux:button size="sm" wire:click="showRecurringSeries('{{ $group['series_id'] }}')">View recurring events</flux:button>
                            </x-facilities.reservation-card>
                        @else
                        <x-facilities.reservation-card id="res-{{ $res->id }}" wire:key="reservation-{{ $res->id }}" :title="$res->title" :recurring="(bool) $res->recurrence_series_id"
                            :metadata="$res->start_datetime->format('M j'.(now()->year !== $res->start_datetime->year ? ', Y' : '').' · g:i A').'–'.($res->start_datetime->isSameDay($res->end_datetime) ? $res->end_datetime->format('g:i A') : $res->end_datetime->format('M j · g:i A')).' · '.$res->room_names">
                            <x-slot:badges>
                                @if($res->manually_archived_at)<flux:badge color="zinc">Archived</flux:badge>@endif
                                <flux:badge color="{{ $statusFilter === 'deleted' ? 'zinc' : ($res->status === 'approved' ? 'green' : ($res->status === 'rejected' ? 'red' : 'yellow')) }}">{{ $res->trashed() ? 'Deleted' : ($res->is_archived ? 'Done' : (['pending' => 'For Approval', 'approved' => 'Approved', 'rejected' => 'Rejected'][$res->status] ?? $res->status)) }}</flux:badge>
                                @if($res->status === 'approved')<flux:badge color="{{ $res->billing_status === 'paid' ? 'green' : 'zinc' }}">{{ $res->is_archived && !$res->payment_required ? 'Complimentary' : ($res->is_awaiting_billing ? 'Unbilled' : ucfirst($res->billing_status)) }}</flux:badge>@endif
                                @if($group['conflict_count'])<flux:badge color="red">Conflict</flux:badge>@endif
                                @if($res->pending_payment_count)<flux:badge color="amber" title="Payment verification pending">Review</flux:badge>@endif
                                @if($res->billing_status === 'billed' && $res->payment_due_at?->isBefore(today()))<flux:badge color="red">Overdue</flux:badge>@endif
                            </x-slot:badges>
                            @if (!$res->trashed() && $isFacilityAdmin && !$res->manually_archived_at && !$res->soa_path)
                                <div class="absolute right-4 top-4">
                                        <flux:button size="sm" variant="danger" icon="trash" wire:click="selectForDelete({{ $res->id }})" aria-label="Delete reservation #{{ $res->id }}" title="Delete reservation #{{ $res->id }}"></flux:button>
                                </div>
                            @endif
                            <div @if (!$res->trashed() && $isFacilityAdmin && !$res->manually_archived_at && !$res->soa_path) style="padding-right: 3rem;" @endif>
                                <p class="text-xs text-zinc-500">Reservation #{{ $res->id }}</p>
                                <dl class="mt-3 grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                                    <div><dt class="text-xs text-zinc-500">Event schedule</dt><dd>{{ $res->start_datetime->format('M j, Y g:i A') }}–{{ $res->end_datetime->format('M j, Y g:i A') }}</dd></div>
                                    <div><dt class="text-xs text-zinc-500">Rooms</dt><dd>{{ $res->room_names }}</dd></div>
                                    <div><dt class="text-xs text-zinc-500">Requested by</dt><dd>{{ $res->requester_name ?: 'Not provided' }}<br>{{ $res->requester_email }}</dd></div>
                                    <div><dt class="text-xs text-zinc-500">Guests &amp; setup</dt><dd>{{ $res->number_of_pax ?? '—' }} pax · {{ $res->setup_arrangement ?: 'Not provided' }}</dd></div>
                                </dl>
                                <div class="mt-2 flex flex-wrap items-center gap-2">
                                    <flux:badge color="{{ $res->status === 'approved' ? 'green' : ($res->status === 'rejected' ? 'red' : 'yellow') }}">{{ ['pending' => 'For Approval', 'approved' => 'Approved', 'rejected' => 'Rejected'][$res->status] ?? $res->status }}</flux:badge>
                                    @if ($res->is_archived) <flux:badge color="zinc">Done · {{ $res->billing_status === 'paid' ? 'Paid' : 'No payment required' }}</flux:badge> @endif
                                    @if ($group['conflict_count']) <flux:badge color="red">Conflict with approved booking</flux:badge> @endif
                                    @if (!$res->is_archived)<flux:badge color="{{ $res->billing_status === 'paid' ? 'green' : 'zinc' }}">{{ $res->is_awaiting_billing ? 'Unbilled' : ucfirst($res->billing_status) }}</flux:badge>@endif
                                    @if ($res->status === 'approved' && !$res->is_archived && $res->soa_email_pending)<flux:badge color="amber">SOA pending</flux:badge>@endif
                                    @if ($res->status === 'approved' && !$res->is_archived && $res->finished_confirmed_at && $res->end_datetime->lte(now()) && !$res->soa_locked)<flux:badge color="amber">Finished · {{ $res->billing_filter === 'billed' ? 'Awaiting payment' : 'Awaiting SOA' }}</flux:badge>@endif
                                    @if ($res->billing_status === 'billed' && $res->payment_due_at && $res->payment_due_at->isBefore(today())) <flux:badge color="red">Overdue</flux:badge> @endif
                                </div>
                            </div>
                            @if ($group['conflict_count']) <div class="flex flex-wrap items-center gap-2 rounded-md border border-red-200 bg-red-50 p-2 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200"><span>Conflicting resources: {{ implode(', ', $group['conflict_names']) }}. Resolve before approval.</span><flux:button size="sm" wire:click="showConflictManager({{ $res->id }})">Manage conflict</flux:button></div> @endif
                            <div class="text-sm text-zinc-600 dark:text-zinc-300">
                                @if ($res->contact_number) <p>Contact number: {{ $res->contact_number }}</p> @endif
                                @if ($res->recurrence_series_id)
                                    <div class="mt-1 rounded-md bg-blue-50 px-2 py-1 text-xs text-blue-800 dark:bg-blue-950 dark:text-blue-200">
                                        Recurring event{{ $res->recurrence_position && $res->recurrence_total ? ' · ' . $res->recurrence_position . ' of ' . $res->recurrence_total : '' }}
                                        @if ($res->recurrence_label) · {{ $res->recurrence_label }} @endif
                                    </div>
                                @endif
                                @if ($res->equipment->isNotEmpty()) <div>Equipment: {{ $res->equipment->map(fn ($item) => $item->name . ' × ' . $item->pivot->quantity)->join(', ') }}</div> @endif
                                @if ($res->consumables) <div>Consumables: {{ $res->consumables }}</div> @endif
                                @if ($res->notes) <div class="whitespace-pre-line">Notes: {{ $res->notes }}</div> @endif
                            </div>
                            @if ($res->status === 'rejected' && $res->approval_note)
                                <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800">Rejection reason: {{ $res->approval_note }}</div>
                            @endif
                            <x-facilities.floor-plan-button :reservation="$res" />
                            <div class="flex flex-wrap gap-3 text-sm">
                                @foreach (['gate_pass_path' => 'Gate pass', 'attachment_path' => 'Attachment'] as $field => $label)
                                    @if ($res->{$field}) <a class="text-blue-700 underline" href="{{ Storage::disk(config('filesystems.facility_upload_disk'))->url($res->{$field}) }}" target="_blank" rel="noopener">{{ $label }}</a> @endif
                                @endforeach
                                @include('livewire.resources.soa-file', ['reservation' => $res])
                                @include('livewire.resources.payment-proofs', ['reservation' => $res])
                            </div>
                            @include('livewire.resources.requester-cancellation', ['reservation' => $res])
                            @include('livewire.resources.requester-revision', ['reservation' => $res])
                            @if ($res->completion_notes)<p class="text-sm whitespace-pre-line">Completion notes: {{ $res->completion_notes }}</p>@endif
                            @if ($res->paid_at) <div class="text-xs text-zinc-500">Paid {{ $res->paid_at->format('M j, Y') }}</div> @endif
                            <div class="flex flex-wrap gap-2">
                                @if ($res->recurrence_series_id) <flux:button size="sm" wire:click="showRecurringSeries('{{ $res->recurrence_series_id }}')">View recurring events</flux:button> @endif
                                @if ($isFacilityAdmin)
                                    @if($res->manually_archived_at)
                                        <flux:button size="sm" wire:click="unarchiveReservation({{ $res->id }})">Restore from archive</flux:button>
                                        <flux:button size="sm" variant="danger" wire:click="selectForPermanentDelete({{ $res->id }})">Permanently delete</flux:button>
                                    @elseif($res->trashed() || $res->status !== 'approved' || $res->is_archived)
                                        <flux:button size="sm" wire:click="archiveReservation({{ $res->id }})" wire:loading.attr="disabled">Archive</flux:button>
                                    @endif
                                @endif
                                @if ($res->manually_archived_at)
                                @elseif ($res->trashed())
                                    @if ($isFacilityAdmin) <flux:button size="sm" wire:click="restoreReservation({{ $res->id }})">Restore for approval</flux:button> @endif
                                @else
                                @if ($res->status !== 'approved')
                                    @if ($group['conflict_count'])
                                        <flux:button size="sm" variant="primary" disabled title="Resolve the conflict before approval">Approve</flux:button>
                                    @else
                                        <flux:modal.trigger name="approve-reservation"><flux:button size="sm" variant="primary" wire:click="selectForDecision({{ $res->id }})">Approve</flux:button></flux:modal.trigger>
                                    @endif
                                @endif
                                @if ($res->status !== 'rejected')
                                    <flux:modal.trigger name="reject-reservation"><flux:button size="sm" variant="danger" wire:click="selectForDecision({{ $res->id }})">Reject</flux:button></flux:modal.trigger>
                                @endif
                                @if ($isFacilityAdmin)
                                    @if ($res->status === 'approved' && !$res->is_archived && !$res->finished_confirmed_at && $res->end_datetime->lte(now()))
                                        <flux:button size="sm" wire:click="selectForFinish({{ $res->id }})">Confirm finished</flux:button>
                                    @endif
                                    <flux:button wire:key="edit-action-{{ $res->id }}" size="sm" variant="primary" color="yellow" wire:click="selectForEdit({{ $res->id }})" wire:loading.attr="disabled">Edit</flux:button>
                                    @if (($unsentEditCounts[$res->id] ?? 0) > 0) <flux:button size="sm" wire:click="emailReservationChanges({{ $res->id }})" wire:loading.attr="disabled" wire:target="emailReservationChanges({{ $res->id }})">Email changes to requester</flux:button> @endif
                                    @if ($res->status === 'approved')
                                        @include('livewire.resources.soa-actions', ['reservation' => $res])
                                    @endif
                                    @if ($res->status === 'approved' && $res->soa_path) <flux:button size="sm" wire:click="selectForPayment({{ $res->id }})" wire:loading.attr="disabled">Submit proof for verification</flux:button> @endif
                                @endif
                                @endif
                            </div>
                        </x-facilities.reservation-card>
                        @endif
                    @endforeach
                </div>
            @endforeach
        </section>
    @empty
        <p class="text-sm text-zinc-500">No reservations found.</p>
    @endforelse

    <flux:modal name="permanently-delete-reservation" wire:model="showArchiveDeleteModal">
        <div class="space-y-4 p-4">
            <h2 class="text-lg font-semibold">Permanently delete {{ $archiveDeleteTitle }}?</h2>
            <p>Reservation #{{ $archiveDeleteId }} and its payment, billing, and edit history will be permanently removed. Unshared attachments will also be removed. This cannot be undone. Other dates in a recurring series will remain.</p>
            <label class="block">Type DELETE to confirm
                <input wire:model="archiveDeleteConfirmation" class="mt-2 w-full rounded-md border px-3 py-2" autocomplete="off">
            </label>
            @error('archiveDeleteConfirmation')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            @error('archiveAction')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            <div class="flex justify-end gap-2">
                <flux:button wire:click="cancelPermanentDelete">Cancel</flux:button>
                <flux:button variant="danger" wire:click="confirmPermanentDelete" wire:loading.attr="disabled">Permanently delete this reservation</flux:button>
            </div>
        </div>
    </flux:modal>
    <x-facilities.document-preview />
    <flux:modal name="recurring-series" class="md:w-[760px]">
        <div class="space-y-4 p-4">
            @php $seriesReservations = $this->selectedSeriesReservations; @endphp
            <div>
                <h2 class="text-lg font-semibold">{{ $seriesReservations->first()?->title ?? 'Recurring events' }}</h2>
                <p class="text-sm text-zinc-500">{{ $seriesReservations->first()?->recurrence_label }} · {{ $seriesReservations->count() }} event dates</p>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($isFacilityAdmin && $seriesReservations->filter(fn ($item) => !$item->trashed())->isNotEmpty())
                    <flux:button size="sm" variant="danger" icon="trash" wire:click="selectSeriesForDelete">Delete all dates</flux:button>
                @endif
                @if ($seriesReservations->where('status', 'pending')->filter(fn ($item) => !$item->trashed())->isNotEmpty())
                    <flux:modal.trigger name="approve-series"><flux:button size="sm" variant="primary">Approve all pending dates</flux:button></flux:modal.trigger>
                @endif
                @if ($isFacilityAdmin && $seriesReservations->filter(fn ($item) => $item->trashed())->isNotEmpty())
                    <flux:modal.trigger name="restore-series"><flux:button size="sm">Restore all deleted dates</flux:button></flux:modal.trigger>
                @endif
            </div>
            <div class="max-h-[65vh] space-y-3 overflow-y-auto pr-1">
                @foreach ($seriesReservations as $occurrence)
                    @php $occurrenceConflicts = $this->conflictsFor($occurrence); @endphp
                    <div wire:key="series-occurrence-{{ $occurrence->id }}" class="relative rounded-md border border-zinc-200 p-3 space-y-2 dark:border-zinc-700">
                        @if (!$occurrence->trashed() && $isFacilityAdmin && !$occurrence->manually_archived_at && !$occurrence->soa_path)
                            <div class="absolute right-4 top-4">
                                    <flux:button size="sm" variant="danger" icon="trash" wire:click="selectForDelete({{ $occurrence->id }})" aria-label="Delete reservation #{{ $occurrence->id }}" title="Delete reservation #{{ $occurrence->id }}"></flux:button>
                            </div>
                        @endif
                        <div @if (!$occurrence->trashed() && $isFacilityAdmin && !$occurrence->manually_archived_at && !$occurrence->soa_path) style="padding-right: 3rem;" @endif>
                            <div class="font-medium">{{ $occurrence->start_datetime->format('D, M j, Y') }} · {{ $occurrence->start_datetime->format('g:i A') }}–{{ $occurrence->end_datetime->format('g:i A') }}</div>
                            <div class="text-xs text-zinc-500">#{{ $occurrence->id }} · {{ $occurrence->recurrence_position }} of {{ $occurrence->recurrence_total }} · {{ $occurrence->room_names }}</div>
                            @if($occurrence->requester_name)<div class="text-xs text-zinc-500">Requester: {{ $occurrence->requester_name }}</div>@endif
                            <div class="mt-2 flex flex-wrap items-center gap-2">
                                <flux:badge color="{{ $occurrence->trashed() ? 'zinc' : ($occurrence->status === 'approved' ? 'green' : ($occurrence->status === 'rejected' ? 'red' : 'yellow')) }}">{{ $occurrence->trashed() ? 'Deleted' : (['pending' => 'For Approval', 'approved' => 'Approved', 'rejected' => 'Rejected'][$occurrence->status] ?? $occurrence->status) }}</flux:badge>
                                @if ($occurrenceConflicts) <flux:badge color="red">Conflict with approved booking</flux:badge> @endif
                            </div>
                        </div>
                        @if ($occurrenceConflicts) <div class="flex flex-wrap items-center gap-2 text-xs text-red-700 dark:text-red-300"><span>Conflicting resources: {{ implode(', ', $occurrenceConflicts) }}. Resolve before approval.</span><flux:button size="sm" wire:click="showConflictManager({{ $occurrence->id }})">Manage conflict</flux:button></div> @endif
                        @if ($occurrence->equipment->isNotEmpty()) <div class="text-xs">Equipment: {{ $occurrence->equipment->map(fn ($item) => $item->name . ' × ' . $item->pivot->quantity)->join(', ') }}</div> @endif
                        @if ($occurrence->notes) <div class="text-xs whitespace-pre-line">Notes: {{ $occurrence->notes }}</div> @endif
                        @if ($occurrence->status === 'rejected' && $occurrence->approval_note) <div class="text-xs text-red-700">Rejection reason: {{ $occurrence->approval_note }}</div> @endif
                        <x-facilities.floor-plan-button :reservation="$occurrence" />
                        <div class="flex flex-wrap items-center gap-3 text-xs">
                            @foreach (['gate_pass_path' => 'Gate pass'] as $field => $label)
                                @if ($occurrence->{$field}) <a class="text-blue-700 underline" href="{{ Storage::disk(config('filesystems.facility_upload_disk'))->url($occurrence->{$field}) }}" target="_blank" rel="noopener">{{ $label }}</a> @endif
                            @endforeach
                                @include('livewire.resources.soa-file', ['reservation' => $occurrence])
                                @include('livewire.resources.payment-proofs', ['reservation' => $occurrence])
                        </div>
                        @include('livewire.resources.requester-cancellation', ['reservation' => $occurrence])
                        @include('livewire.resources.requester-revision', ['reservation' => $occurrence])
                        <div class="flex flex-wrap gap-2">
                            @if($isFacilityAdmin && !$occurrence->manually_archived_at && ($occurrence->trashed() || $occurrence->status !== 'approved' || $occurrence->is_archived))
                                <flux:button size="sm" wire:click="archiveReservation({{ $occurrence->id }})">Archive</flux:button>
                            @endif
                            @if($occurrence->manually_archived_at)
                                <flux:badge color="zinc">Archived</flux:badge>
                            @elseif ($occurrence->trashed())
                                @if ($isFacilityAdmin) <flux:button size="sm" wire:click="restoreReservation({{ $occurrence->id }})">Restore for approval</flux:button> @endif
                            @else
                                @if ($occurrence->status !== 'approved')
                                    @if ($occurrenceConflicts)
                                        <flux:button size="sm" variant="primary" disabled title="Resolve the conflict before approval">Approve</flux:button>
                                    @else
                                        <flux:modal.trigger name="approve-reservation"><flux:button size="sm" variant="primary" wire:click="selectForDecision({{ $occurrence->id }})">Approve</flux:button></flux:modal.trigger>
                                    @endif
                                @endif
                                @if ($occurrence->status !== 'rejected') <flux:modal.trigger name="reject-reservation"><flux:button size="sm" variant="danger" wire:click="selectForDecision({{ $occurrence->id }})">Reject</flux:button></flux:modal.trigger> @endif
                                @if ($isFacilityAdmin)
                                    <flux:button wire:key="edit-occurrence-action-{{ $occurrence->id }}" size="sm" variant="primary" color="yellow" wire:click="selectForEdit({{ $occurrence->id }})" wire:loading.attr="disabled">Edit</flux:button>
                                    @if (($unsentEditCounts[$occurrence->id] ?? 0) > 0) <flux:button size="sm" wire:click="emailReservationChanges({{ $occurrence->id }})">Email changes to requester</flux:button> @endif
                                    @if ($occurrence->status === 'approved')
                                        @if (!$occurrence->is_archived && !$occurrence->finished_confirmed_at && $occurrence->end_datetime->lte(now()))
                                            <flux:button size="sm" wire:click="selectForFinish({{ $occurrence->id }})">Confirm finished</flux:button>
                                        @endif
                                        @include('livewire.resources.soa-actions', ['reservation' => $occurrence])
                                        @if ($occurrence->soa_path)
                                            <flux:button size="sm" wire:click="selectForPayment({{ $occurrence->id }})" wire:loading.attr="disabled">Submit proof for verification</flux:button>
                                        @endif
                                    @endif
                                @endif
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="flex justify-end"><flux:modal.close><flux:button>Close</flux:button></flux:modal.close></div>
        </div>
    </flux:modal>

    <flux:modal name="finish-reservation" size="sm"><div class="space-y-4 p-4">
        <h2 class="font-semibold">Confirm finished event #{{ $finishId }}</h2>
        <p>Record completion. Events requiring payment remain under Approved → Unbilled or Billed until paid.</p>
        <flux:textarea wire:model="finishNotes" label="Completion notes" maxlength="2000" />
        @php $finishBooking = $this->finishReservation; $canWaive = $finishBooking && !$finishBooking->soa_path && !$finishBooking->soa_sent_at && !$finishBooking->soa_locked && !$finishBooking->payment_proof_path && $finishBooking->billing_status === 'unbilled' && !$finishBooking->paymentProofs()->exists(); @endphp
        <label class="flex items-center gap-2"><input type="checkbox" wire:model="finishNoPayment" @disabled(!$canWaive)> No payment required?</label>
        @if (!$canWaive)<p class="text-sm text-zinc-500">Existing billing/payment records must be reviewed before waiving payment.</p>@endif
        <div class="flex justify-end gap-2"><flux:modal.close><flux:button>Cancel</flux:button></flux:modal.close><flux:button variant="primary" wire:click="confirmFinishedEvent" wire:loading.attr="disabled">Confirm finished event</flux:button></div>
    </div></flux:modal>
    <flux:modal name="delete-series" wire:key="delete-series-modal" wire:model="showDeleteSeriesModal" class="md:w-[600px]">
        <div class="space-y-4 p-4">
            @php $deletionDates = $this->seriesDeletionReservations; $deletableDates = $deletionDates->filter(fn ($item) => !$item->soa_path); @endphp
            <h2 class="font-semibold">Delete recurring dates?</h2>
            <p>{{ $deletionDates->first()?->title }}</p>
            <p class="text-sm">{{ $deletableDates->count() }} dates will be deleted. {{ $deletionDates->count() - $deletableDates->count() }} dates with an uploaded SOA will be kept. Deleted dates can be restored from the Deleted tab.</p>
            <ul class="max-h-[40vh] overflow-y-auto space-y-2 text-sm">
                @foreach ($deletionDates as $date)
                    <li>{{ $date->start_datetime->format('M j, Y g:i A') }} · #{{ $date->id }} — {{ $date->soa_path ? 'Protected: SOA uploaded' : 'Will be deleted' }}</li>
                @endforeach
            </ul>
            <div class="flex justify-end gap-2">
                <flux:button wire:click="cancelSeriesDelete">Cancel</flux:button>
                <flux:button variant="danger" wire:click="confirmSeriesDelete" wire:loading.attr="disabled" wire:target="confirmSeriesDelete" :disabled="$deletableDates->isEmpty()">Delete eligible dates</flux:button>
            </div>
        </div>
    </flux:modal>
    <flux:modal name="approve-series" size="sm"><div class="space-y-4 p-4">
        <h2 class="font-semibold">Approve pending recurring dates?</h2>
        <p class="text-sm">Each pending date will be checked for room and equipment conflicts. Conflicting dates will remain for approval.</p>
        <div class="flex justify-end gap-2"><flux:modal.close><flux:button>Cancel</flux:button></flux:modal.close><flux:button variant="primary" wire:click="approvePendingSeries" wire:loading.attr="disabled" wire:target="approvePendingSeries">Approve eligible dates</flux:button></div>
    </div></flux:modal>
    <flux:modal name="restore-series" size="sm"><div class="space-y-4 p-4">
        <h2 class="font-semibold">Restore deleted recurring dates?</h2>
        <p class="text-sm">Deleted dates in this series will return to For Approval. Existing active dates will remain unchanged.</p>
        <div class="flex justify-end gap-2"><flux:modal.close><flux:button>Cancel</flux:button></flux:modal.close><flux:button variant="primary" wire:click="restoreDeletedSeries" wire:loading.attr="disabled" wire:target="restoreDeletedSeries">Restore deleted dates</flux:button></div>
    </div></flux:modal>

    <flux:modal name="conflict-manager" class="md:w-[680px]">
        <div class="space-y-4 p-4">
            @php $conflictRequest = $this->conflictRequest; @endphp
            <div>
                <h2 class="text-lg font-semibold">Manage conflict for {{ $conflictRequest?->title }}</h2>
                @if ($conflictRequest)
                    <p class="text-sm text-zinc-600 dark:text-zinc-300">{{ $conflictRequest->start_datetime->format('M j, Y g:i A') }}–{{ $conflictRequest->end_datetime->format('g:i A') }} · Request #{{ $conflictRequest->id }}</p>
                @endif
            </div>
            <p class="text-sm">Move or reject an approved booking, or edit this request. Approval becomes available once the conflict is resolved.</p>
            <div class="max-h-[55vh] space-y-3 overflow-y-auto">
                @forelse ($this->blockingBookings as $booking)
                    <div wire:key="blocking-booking-{{ $booking->id }}" class="space-y-2 rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
                        <div class="font-medium">Approved #{{ $booking->id }} · {{ $booking->title }}</div>
                        <div class="text-sm">{{ $booking->start_datetime->format('M j, Y g:i A') }}–{{ $booking->end_datetime->format('g:i A') }} · {{ $booking->room_names }}</div>
                        @if ($booking->equipment->isNotEmpty()) <div class="text-xs">Equipment: {{ $booking->equipment->map(fn ($item) => $item->name . ' × ' . $item->pivot->quantity)->join(', ') }}</div> @endif
                        <div class="flex flex-wrap gap-2">
                            @if ($isFacilityAdmin) <flux:button size="sm" variant="primary" color="yellow" wire:click="editConflictingBooking({{ $booking->id }})">Edit approved booking</flux:button> @endif
                            <flux:button size="sm" variant="danger" wire:click="rejectConflictingBooking({{ $booking->id }})">Reject approved booking</flux:button>
                        </div>
                    </div>
                @empty
                    <p class="text-sm text-green-700">No approved booking currently blocks this request.</p>
                @endforelse
            </div>
            <div class="flex flex-wrap justify-end gap-2">
                @if ($isFacilityAdmin && $conflictRequest?->status === 'pending') <flux:button variant="primary" color="yellow" wire:click="editConflictedRequest">Edit request</flux:button> @endif
                <flux:modal.close><flux:button>Close</flux:button></flux:modal.close>
            </div>
        </div>
    </flux:modal>

    <flux:modal name="approve-reservation" size="md"><div class="space-y-4 p-4"><h2 class="font-semibold">Approve reservation</h2>
        @if ($this->decisionConflicts)
            <div class="rounded-md border border-red-200 bg-red-50 p-3 text-sm text-red-800 dark:border-red-900 dark:bg-red-950 dark:text-red-200">Cannot approve while this conflicts with an approved booking: {{ implode(', ', $this->decisionConflicts) }}. Edit the request or resolve the existing booking first.</div>
        @endif
        <textarea wire:model="approvalNote" rows="3" class="w-full rounded-md border p-2" placeholder="Note (optional)"></textarea><div class="flex justify-end gap-2"><flux:modal.close><flux:button>Cancel</flux:button></flux:modal.close><flux:button variant="primary" wire:click="confirmApprove" wire:loading.attr="disabled" wire:target="confirmApprove" :disabled="(bool) $this->decisionConflicts"><span wire:loading.remove wire:target="confirmApprove">Confirm</span><span wire:loading wire:target="confirmApprove">Approving…</span></flux:button></div></div></flux:modal>
    <flux:modal name="reject-reservation" size="md"><div class="space-y-4 p-4"><h2 class="font-semibold">Reject reservation</h2><textarea wire:model="approvalNote" rows="3" class="w-full rounded-md border p-2" placeholder="Reason (required)"></textarea>@error('approvalNote') <span class="text-xs text-red-600">{{ $message }}</span> @enderror<div class="flex justify-end gap-2"><flux:modal.close><flux:button>Cancel</flux:button></flux:modal.close><flux:button variant="danger" wire:click="confirmReject">Confirm</flux:button></div></div></flux:modal>
    <flux:modal name="delete-reservation" size="sm" wire:key="delete-reservation-modal" wire:model="showDeleteModal"><div class="space-y-4 p-4"><h2 class="font-semibold">Delete reservation #{{ $deleteId }}</h2><p class="text-sm">This reservation will be removed from the active list and can be restored from the database.</p><div class="flex justify-end gap-2"><flux:button wire:click="cancelDelete">Cancel</flux:button><flux:button variant="danger" wire:click="confirmDelete" wire:loading.attr="disabled" wire:target="confirmDelete" :disabled="$deleteId === null">Delete this reservation</flux:button></div></div></flux:modal>
    <flux:modal name="remove-soa" size="sm" wire:key="remove-soa-modal" wire:model="showRemoveSoaModal"><div class="space-y-4 p-4"><h2 class="font-semibold">Remove SOA from reservation #{{ $removeSoaId }}</h2><p class="text-sm">This deletes the SOA file and clears billing and payment status and dates. The reservation will remain approved.</p><div class="flex justify-end gap-2"><flux:button wire:click="cancelSoaRemoval">Cancel</flux:button><flux:button variant="danger" wire:click="confirmSoaRemoval" wire:loading.attr="disabled" wire:target="confirmSoaRemoval" :disabled="$removeSoaId === null">Remove SOA</flux:button></div></div></flux:modal>
    <flux:modal name="edit-reservation" class="md:w-[600px]"><div class="space-y-3 p-4"><h2 class="font-semibold">Edit reservation #{{ $editId }}</h2>
        <flux:input wire:model="editTitle" label="Event name" />
        <flux:input wire:model="editRequesterName" label="Name" maxlength="255" />
        <fieldset class="space-y-2 rounded-md border p-3"><legend class="px-1 text-sm font-medium">Rooms</legend>
            @foreach ($this->rooms->groupBy(fn ($room) => $room->floorLabel()) as $floor => $floorRooms)
                <div class="text-xs font-semibold text-zinc-500">{{ $floor }}</div>
                @foreach($floorRooms as $room)<label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="editRoomIds" value="{{ $room->id }}">{{ $room->name }}</label>@endforeach
            @endforeach
            @error('editRoomIds')<p class="text-sm text-red-600">Select at least one room.</p>@enderror
        </fieldset>
        <div class="grid grid-cols-2 gap-2"><flux:input type="datetime-local" wire:model="editStart" label="Start" /><flux:input type="datetime-local" wire:model="editEnd" label="End" /></div>
        <div class="grid grid-cols-2 gap-2"><flux:input type="number" min="1" wire:model="editPax" label="Pax" /><flux:input wire:model="editContact" label="Contact" /></div>
        <flux:input wire:model="editSetup" label="Setup" /><flux:textarea wire:model="editNotes" label="Notes" /><flux:textarea wire:model="editConsumables" label="Consumables" />
        <flux:input type="file" wire:model="editFloorPlan" label="Replace floor plan (optional)" />
        <flux:input type="file" wire:model="editGatePass" label="Replace gate pass (optional)" />
        <div class="space-y-2"><h3 class="text-sm font-semibold">Equipment quantities</h3>
            @forelse ($editEquipment as $id => $quantity)
                @php $item = $this->equipment->firstWhere('id', (int) $id); @endphp
                @if ($item)
                    <div wire:key="edit-equipment-{{ $id }}" class="flex items-center gap-2 py-1"><label for="edit-equipment-{{ $id }}" class="flex-1 text-sm">{{ $item->name }}</label><input id="edit-equipment-{{ $id }}" type="number" min="0" wire:model="editEquipment.{{ $id }}" aria-label="Requested {{ $item->name }}" class="w-20 rounded-md border p-1 text-sm"><span class="text-sm text-zinc-500">/ {{ $item->total_quantity }}</span><button type="button" wire:click="removeEditEquipment({{ $id }})" aria-label="Remove {{ $item->name }}" title="Remove {{ $item->name }}" class="rounded px-2 text-lg font-semibold leading-none text-red-600 hover:bg-red-50 hover:text-red-800 dark:hover:bg-red-950">×</button></div>
                @endif
            @empty
                <p class="text-xs text-zinc-500">No equipment requested.</p>
            @endforelse
            <div class="flex items-end gap-2"><div class="flex-1"><flux:select wire:model="editEquipmentToAdd" label="Add equipment"><option value="">Select equipment</option>@foreach ($this->equipment as $item)@if (!array_key_exists($item->id, $editEquipment))<option value="{{ $item->id }}">{{ $item->name }}</option>@endif @endforeach</flux:select></div><flux:button wire:click="addEditEquipment">Add</flux:button></div>
        </div>
        <div class="flex justify-end gap-2"><flux:modal.close><flux:button>Cancel</flux:button></flux:modal.close><flux:button variant="primary" wire:click="saveEdit" wire:loading.attr="disabled" wire:target="saveEdit"><span wire:loading.remove wire:target="saveEdit">Save changes</span><span wire:loading wire:target="saveEdit">Saving…</span></flux:button></div>
    </div></flux:modal>
    <flux:modal name="billing-email" size="md" wire:model="showBillingEmailModal"><div class="space-y-4 p-4">
        @php $emailReservation = $this->billingEmailReservation; @endphp
        <h2 class="font-semibold">{{ $billingEmailAction === 'reminder' ? 'Send payment reminder' : 'Send SOA to requester' }}</h2>
        <p>{{ $emailReservation?->title }} · #{{ $billingEmailId }}</p>
        <p>To: {{ $emailReservation?->requester_email ?: 'No requester email address' }}</p>
        @if ($emailReservation && $billingEmailAction === 'soa' && \App\Support\FacilitySoaFilename::generatedDocument($emailReservation))
            <p class="text-sm">The generated SOA will be attached. If sent today, payment is due {{ app(\App\Services\FacilitySoaGenerator::class)->dueDate(today())->format('M j, Y') }}. Issue and due dates are finalized when the email is sent; payment is due 15 business days after that send date.</p>
        @else
            <p class="text-sm">The current SOA will be attached. Payment due: {{ $emailReservation?->payment_due_at?->format('M j, Y') }}.@if ($billingEmailAction !== 'reminder') This date is based on the latest SOA upload.@endif</p>
        @endif
        @if ($billingEmailAction === 'reminder') <p class="text-sm">{{ $emailReservation?->payment_due_at?->isBefore(today()) ? 'This email will indicate that payment is overdue.' : 'This email will state the payment due date.' }}</p> @endif
        <div class="flex justify-end gap-2"><flux:button wire:click="cancelBillingEmail">Cancel</flux:button><flux:button variant="primary" wire:click="sendBillingEmail" wire:loading.attr="disabled" wire:target="sendBillingEmail">Send email</flux:button></div>
    </div></flux:modal>
    <flux:modal name="billing-reservation" size="md"><div class="space-y-4 p-4">
        <h2 class="font-semibold">Statement of Account for #{{ $billingId }}</h2>
        @if ($billingFromDone && !$replacingPaidSoa)
            <p class="text-sm text-amber-700">Uploading an SOA removes the “No payment required” designation. This booking will move from Done to Approved → Unbilled until the SOA is emailed, then Approved → Billed until payment is recorded.</p>
        @endif
        <flux:input type="file" wire:model="soaFile" label="Upload SOA (PDF or Word)" accept=".pdf,.doc,.docx" />
        <div wire:loading wire:target="soaFile" class="text-xs text-zinc-500">Uploading SOA...</div>
        @if ($soaFile) <p class="text-xs text-green-700">Ready: {{ $soaFile->getClientOriginalName() }}</p> @endif
        @if ($replacingSoa) <flux:textarea wire:model="soaReplacementReason" label="Reason for replacing SOA" required maxlength="2000" /> @endif
        <p class="text-xs text-zinc-500">@if ($replacingPaidSoa) Recorded payment and existing proofs will be retained. The previous SOA and replacement reason are kept for the record. @else Saving does not send an email. Each upload or replacement resets the payment due date to 15 days from today. Use Send SOA to requester after upload. @endif</p>
        <div class="flex justify-end gap-2"><flux:modal.close><flux:button>Cancel</flux:button></flux:modal.close><flux:button variant="primary" wire:click="markBilled" wire:loading.attr="disabled" wire:target="soaFile,markBilled">Save SOA</flux:button></div>
    </div></flux:modal>
    <flux:modal name="payment-reservation" size="md"><div class="space-y-4 p-4">
        <h2 class="font-semibold">Submit proof for verification · #{{ $paymentId }}</h2>
        @php $paymentReservation = $this->paymentReservation; @endphp
        <p class="text-sm text-zinc-600 dark:text-zinc-300">Upload proof received from the requester. Finance must verify payment before this booking is marked Paid.</p>
        @if($paymentReservation?->pending_payment_count)
            <p class="text-sm text-amber-700 dark:text-amber-300">A submission is already awaiting Finance review. Use Payment review; Finance must review it or request a correction before another upload.</p>
        @elseif($paymentReservation?->soa_locked)
            <p class="text-sm text-amber-700 dark:text-amber-300">Submitting corrected proof reopens this payment as Billed and awaiting Finance verification. Previous payment records and files are retained.</p>
        @endif
        <flux:input wire:model="paymentReference" label="Payment reference" required maxlength="255" />
        <flux:textarea wire:model="paymentSubmissionNote" label="Submission note" required maxlength="2000" description="Explain how the proof was received or why it is being corrected." />
        @if ($paymentReservation?->paymentProofs->isNotEmpty())
            <h3 class="text-sm font-semibold">Recorded payment proofs</h3>
            @foreach ($paymentReservation->paymentProofs as $proof)
                <p class="text-sm"><a href="{{ route('resources.reservations.billing-file', ['reservation' => $proof->reservation_id, 'kind' => 'payment', 'proof' => $proof->id]) }}" target="_blank" rel="noopener" class="text-blue-700 underline">{{ $proof->original_name }}</a> · {{ $proof->paid_on?->format('M j, Y') }} @if($proof->superseded_at)<flux:badge size="sm" color="zinc">Previous</flux:badge>@endif</p>
            @endforeach
        @endif
        <flux:input type="date" wire:model="paymentDate" label="Date paid" />
        <flux:input type="file" wire:model="paymentProofs" label="Payment proofs (PDF or images)" accept=".pdf,.jpg,.jpeg,.png" multiple />
        <p class="text-xs text-zinc-500">Add up to 10 files, 10 MB each. Previously recorded files are retained.</p>
        <div wire:loading wire:target="paymentProofs" class="text-xs text-zinc-500">Uploading proofs...</div>
        @foreach ($paymentProofs as $proof) <p class="text-xs text-green-700">Ready: {{ $proof->getClientOriginalName() }}</p> @endforeach
        @error('paymentProof') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        @error('paymentProofs') <p class="text-sm text-red-600">{{ $message }}</p> @enderror
        @foreach ($errors->get('paymentProofs.*') as $messages) @foreach ($messages as $message) <p class="text-sm text-red-600">{{ $message }}</p> @endforeach @endforeach
        @foreach($paymentReservation?->paymentOverrides ?? [] as $override)
            <div class="rounded-md border p-3 text-sm"><strong>Historical payment override</strong> · {{ $override->created_at->format('M j, Y g:i A') }} · {{ $override->actor?->name ?? 'Former user' }}<p>{{ $override->reason }}</p></div>
        @endforeach
        <div class="flex justify-end gap-2"><flux:modal.close><flux:button>Cancel</flux:button></flux:modal.close><flux:button variant="primary" wire:click="submitPaymentProof" wire:loading.attr="disabled" wire:target="paymentProofs,submitPaymentProof" :disabled="(bool) $paymentReservation?->pending_payment_count">Submit proof for verification</flux:button></div>
    </div></flux:modal>
</div>
