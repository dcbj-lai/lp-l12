<?php

namespace App\Services;

use App\Models\{FacilityRequesterRevision, FacilityReservationAccessLink, Resource, ResourceReservation};
use Illuminate\Support\Facades\{DB, Mail};
use Illuminate\Validation\ValidationException;

class FacilityRequesterRevisionService
{
    public function canEdit(ResourceReservation $booking): bool
    {
        return !$booking->trashed() && !$booking->manually_archived_at
            && in_array($booking->status, ['pending', 'approved'], true)
            && $booking->start_datetime->gt(now()->addHours(72))
            && $booking->latestCancellationRequest?->status !== 'review';
    }

    public function snapshot(ResourceReservation $booking): array
    {
        $data = $booking->only(['requester_name', 'title', 'number_of_pax', 'setup_arrangement', 'contact_number', 'notes', 'consumables', 'floor_plan_path', 'gate_pass_path']);
        $data['start_datetime'] = $booking->start_datetime->format('Y-m-d H:i:s');
        $data['end_datetime'] = $booking->end_datetime->format('Y-m-d H:i:s');
        $data['room_ids'] = collect($booking->roomIds())->map(fn ($id) => (int) $id)->sort()->values()->all();
        $data['equipment_quantities'] = $booking->equipment()->orderBy('resources.id')->pluck('resource_reservation_items.quantity', 'resources.id')->map(fn ($qty) => (int) $qty)->all();
        return $data;
    }

    public function version(ResourceReservation $booking): string
    {
        return hash_hmac('sha256', json_encode([$this->snapshot($booking), $booking->status, $booking->updated_at?->format('Y-m-d H:i:s.u')]), config('app.key'));
    }

    public function revise(FacilityReservationAccessLink $link, array $data, string $version, string $reason): FacilityRequesterRevision
    {
        $revision = DB::transaction(function () use ($link, $data, $version, $reason) {
            $initial = ResourceReservation::withTrashed()->findOrFail($link->reservation_id);
            $ids = array_unique(array_merge($initial->roomIds(), array_keys($initial->equipment()->pluck('resource_reservation_items.quantity', 'resources.id')->all()), $data['room_ids'], array_keys($data['equipment_quantities'])));
            Resource::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $booking = ResourceReservation::withTrashed()->whereKey($link->reservation_id)->lockForUpdate()->firstOrFail();
            abort_unless($link->expires_at->isFuture() && hash_equals($link->recipient_hash, hash('sha256', mb_strtolower(trim((string) $booking->requester_email)))), 404);
            if (!$this->canEdit($booking)) throw ValidationException::withMessages(['revision' => 'Revisions are unavailable within 3 days of the event, or for a cancelled, rejected, archived, or deleted booking. Contact events.facilities@life.edu.ph.']);
            if (!hash_equals($this->version($booking), $version)) throw ValidationException::withMessages(['version' => 'This reservation has changed. Review the refreshed details before submitting again.']);
            if (\Carbon\Carbon::parse($data['start_datetime'], 'Asia/Manila')->lte(now()->addHours(72))) {
                throw ValidationException::withMessages(['event_date' => 'The revised event must start more than 3 days from now.']);
            }
            $before = $this->snapshot($booking);
            $probe = new FacilityRequesterRevision(['before' => $before, 'after' => $data]);
            if (!$probe->changes()) throw ValidationException::withMessages(['revision' => 'No details changed. Your reservation has not been resubmitted.']);
            $resources = app(ResourceReservationService::class);
            try { $resources->validateRequestResources($data['room_ids'], $data['equipment_quantities']); }
            catch (\InvalidArgumentException $e) { throw ValidationException::withMessages(['resources' => $e->getMessage()]); }
            $priorStatus = $booking->status;
            $priorApproval = $booking->only(['approved_by', 'approved_at', 'approval_note', 'google_event_id']);
            if ($booking->google_event_id && !$resources->deleteGoogleCalendarEvent($booking)) {
                throw ValidationException::withMessages(['revision' => 'The calendar could not be updated. Your reservation is unchanged; please retry or contact Facilities.']);
            }
            $booking->status = 'pending';
            $booking->approved_by = null;
            $booking->approved_at = null;
            $booking->approval_note = null;
            $booking->google_event_id = null;
            $booking->save();
            $updated = $resources->update($booking, $data);
            return FacilityRequesterRevision::create(['reservation_id' => $booking->id, 'access_link_id' => $link->id,
                'before' => $before + ['status' => $priorStatus, 'approval' => $priorApproval], 'after' => $this->snapshot($updated) + ['status' => 'pending'], 'reason' => $reason]);
        });
        $booking = ResourceReservation::findOrFail($revision->reservation_id);
        foreach (array_unique(array_filter([$booking->requester_email, config('mail.resource_admin')])) as $recipient) {
            if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) continue;
            try { Mail::to($recipient)->queue(new \App\Mail\FacilityReservationRevised($booking, $revision)); }
            catch (\Throwable $e) { report($e); }
        }
        return $revision;
    }
}
