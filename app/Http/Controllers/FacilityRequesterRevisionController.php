<?php

namespace App\Http\Controllers;

use App\Models\{Resource, ResourceReservation};
use App\Services\{FacilityRequesterCancellationService, FacilityRequesterRevisionService};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class FacilityRequesterRevisionController extends Controller
{
    public function edit(string $token, FacilityRequesterCancellationService $links, FacilityRequesterRevisionService $revisions)
    {
        $link = $links->resolve($token);
        $booking = ResourceReservation::withTrashed()->with(['rooms', 'resource', 'equipment', 'latestCancellationRequest'])->findOrFail($link->reservation_id);
        if (!$revisions->canEdit($booking)) return redirect()->route('facilities.requester.show', $token)->with('revision_unavailable', true);
        $rooms = Resource::where('type', 'room')->where('capacity', '>', 0)->get()
            ->sort(fn ($a, $b) => ($a->floorSortKey() <=> $b->floorSortKey()) ?: strcmp($a->name, $b->name))->values();
        $equipment = Resource::where('type', 'equipment')->where('total_quantity', '>', 0)->orderBy('name')->get();
        return response()->view('public.resources.edit-booking', ['booking' => $booking, 'token' => $token,
            'rooms' => $rooms, 'equipment' => $equipment, 'snapshot' => $revisions->snapshot($booking), 'version' => $revisions->version($booking)])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function update(Request $request, string $token, FacilityRequesterCancellationService $links, FacilityRequesterRevisionService $revisions)
    {
        $link = $links->resolve($token);
        $booking = ResourceReservation::withTrashed()->findOrFail($link->reservation_id);
        abort_unless($revisions->canEdit($booking), 403, 'Revisions are no longer available for this reservation.');
        $data = $request->validate([
            'version' => 'required|string|size:64', 'confirm_revision' => 'accepted', 'revision_reason' => 'required|string|max:2000',
            'requester_name' => 'required|string|max:255', 'title' => 'required|string|max:255',
            'event_date' => 'required|date_format:Y-m-d', 'start_time' => 'required|date_format:H:i', 'end_time' => 'required|date_format:H:i|after:start_time',
            'number_of_pax' => 'required|integer|min:1', 'setup_arrangement' => 'required|in:Workshop,Theater,Classroom,Boardroom,External (c/o organizer)',
            'contact_number' => 'required|string|max:50', 'notes' => 'nullable|string|max:500', 'consumables' => 'nullable|string|max:2000',
            'room_ids' => 'required|array|min:1|max:50', 'room_ids.*' => 'required|integer|distinct|exists:resources,id',
            'equipment_quantities' => 'nullable|array|max:100', 'equipment_quantities.*' => 'required|integer|min:1',
            'floor_plan' => ($booking->floor_plan_path ? 'nullable' : 'required').'|file|max:10240|mimes:pdf,jpg,jpeg,png',
            'gate_pass' => 'nullable|file|max:10240|mimes:pdf,doc,docx,jpg,jpeg,png',
        ], ['room_ids.required' => 'Room selection is required.', 'confirm_revision.accepted' => 'Please acknowledge that this revision needs approval again.']);
        $payload = array_replace($revisions->snapshot($booking), array_intersect_key($data, array_flip([
            'requester_name', 'title', 'number_of_pax', 'setup_arrangement', 'contact_number', 'notes', 'consumables',
        ])));
        $payload['start_datetime'] = $data['event_date'].' '.$data['start_time'].':00';
        $payload['end_datetime'] = $data['event_date'].' '.$data['end_time'].':00';
        $payload['room_ids'] = array_map('intval', $data['room_ids']);
        sort($payload['room_ids']);
        $payload['equipment_quantities'] = array_map('intval', $data['equipment_quantities'] ?? []);
        ksort($payload['equipment_quantities']);
        $stored = [];
        try {
            foreach (['floor_plan', 'gate_pass'] as $field) {
                if ($request->hasFile($field)) {
                    $file = $request->file($field);
                    $path = $file->storeAs('reservations', Str::uuid().'.'.$file->extension(), config('filesystems.facility_upload_disk'));
                    if (!$path) throw new \RuntimeException('Attachment upload failed. Your reservation is unchanged.');
                    $stored[] = $path;
                    $payload[$field.'_path'] = $path;
                }
            }
            $revisions->revise($link, $payload, $data['version'], trim($data['revision_reason']));
        } catch (\Throwable $e) {
            foreach ($stored as $path) Storage::disk(config('filesystems.facility_upload_disk'))->delete($path);
            if ($e instanceof \Illuminate\Validation\ValidationException && isset($e->errors()['version'])) {
                return redirect()->route('facilities.requester.edit', $token)->withErrors($e->errors());
            }
            if ($e instanceof \Illuminate\Validation\ValidationException || $e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) throw $e;
            report($e);
            return back()->withInput($request->except(['floor_plan', 'gate_pass']))->withErrors(['revision' => 'Your revision could not be submitted. Please retry or contact Facilities.']);
        }
        return redirect()->route('facilities.requester.show', $token)->with('revision_submitted', true)->header('Cache-Control', 'private, no-store');
    }
}
