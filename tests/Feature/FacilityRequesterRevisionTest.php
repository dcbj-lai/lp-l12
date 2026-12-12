<?php

namespace Tests\Feature;

use App\Mail\FacilityReservationRevised;
use App\Models\{FacilityRequesterRevision, FacilityReservationAccessLink, Resource, ResourceReservation, User};
use App\Services\{FacilityRequesterCancellationService, FacilityRequesterRevisionService, ResourceReservationService};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Mail, Storage};
use Tests\TestCase;

class FacilityRequesterRevisionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private Resource $room;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(\Carbon\Carbon::parse('2026-12-01 10:00:00', 'Asia/Manila'));
        config(['filesystems.facility_upload_disk' => 'local', 'filesystems.facility_billing_disk' => 'local', 'mail.resource_admin' => 'facilities@example.test']);
        Storage::fake('local');
        Mail::fake();
        $this->owner = User::factory()->create();
        $this->room = Resource::create(['name'=>'Revision room', 'type'=>'room', 'capacity'=>20, 'created_by'=>$this->owner->id]);
    }

    private function booking(array $changes = []): ResourceReservation
    {
        Storage::disk('local')->put('reservations/original.pdf', 'original floor');
        $booking = ResourceReservation::create($changes + ['user_id'=>$this->owner->id, 'resource_id'=>$this->room->id,
            'requester_email'=>'requester@example.test', 'requester_name'=>'Requester Name', 'title'=>'Original event',
            'start_datetime'=>'2026-12-11 10:00:00', 'end_datetime'=>'2026-12-11 12:00:00', 'status'=>'approved',
            'approved_by'=>$this->owner->id, 'approved_at'=>now(), 'approval_note'=>'Original approval',
            'number_of_pax'=>10, 'setup_arrangement'=>'Theater', 'contact_number'=>'09170000000',
            'notes'=>'Original notes', 'floor_plan_path'=>'reservations/original.pdf']);
        $booking->rooms()->sync([$this->room->id]);
        return $booking;
    }

    private function url(ResourceReservation $booking): string
    {
        return app(FacilityRequesterCancellationService::class)->link($booking).'/edit';
    }

    private function payload(ResourceReservation $booking, array $changes = []): array
    {
        return array_replace(app(FacilityRequesterRevisionService::class)->snapshot($booking), [
            'version'=>app(FacilityRequesterRevisionService::class)->version($booking), 'event_date'=>$booking->start_datetime->format('Y-m-d'),
            'start_time'=>$booking->start_datetime->format('H:i'), 'end_time'=>$booking->end_datetime->format('H:i'),
            'revision_reason'=>'Organizer requested changes', 'confirm_revision'=>1, 'notes'=>'Revised instructions',
        ], $changes);
    }

    public function test_requester_revision_returns_approved_booking_to_pending_with_history_and_mail(): void
    {
        $booking = $this->booking(['google_event_id'=>'local-calendar']);
        $this->partialMock(ResourceReservationService::class)->shouldReceive('deleteGoogleCalendarEvent')->once()->andReturn(true);
        $url = $this->url($booking);
        $this->get($url)->assertOk()->assertSee('Revisions are not guaranteed.')->assertSee('Any previous approval and confirmed allocation will be released.');
        $this->post($url, $this->payload($booking, ['number_of_pax'=>17]))->assertSessionHasNoErrors()->assertRedirect();
        $current = $booking->fresh();
        $this->assertSame('pending', $current->status);
        $this->assertSame(17, $current->number_of_pax);
        $this->assertNull($current->approved_at);
        $this->assertNull($current->approved_by);
        $this->assertNull($current->google_event_id);
        $this->assertDatabaseCount('facility_requester_revisions', 1);
        $revision = FacilityRequesterRevision::firstOrFail();
        $this->assertSame('approved', $revision->before['status']);
        $this->assertSame(10, $revision->before['number_of_pax']);
        $this->assertSame('Original approval', $revision->before['approval']['approval_note']);
        $this->assertArrayHasKey('Number of pax', $revision->changes());
        Mail::assertQueued(FacilityReservationRevised::class, 2);
        $html = (new FacilityReservationRevised($current, $revision))->to($current->requester_email)->render();
        $this->assertStringContainsString('max-width:640px', $html);
        $this->assertStringContainsString('What changed', $html);
        $this->assertStringContainsString('Reservation details', $html);
        $this->assertStringContainsString('Revised instructions', $html);
    }

    public function test_cutoff_is_inclusive_at_exactly_72_hours_and_checked_on_post(): void
    {
        foreach ([now()->addHours(72)->subSecond(), now()->addHours(72)] as $start) {
            $booking = $this->booking(['start_datetime'=>$start, 'end_datetime'=>$start->copy()->addHour()]);
            $url = $this->url($booking);
            $this->get($url)->assertRedirect();
            $this->post($url, $this->payload($booking))->assertForbidden();
            $this->assertSame('approved', $booking->fresh()->status);
        }
        $booking = $this->booking(['start_datetime'=>now()->addHours(72)->addSecond(), 'end_datetime'=>now()->addHours(73)]);
        $this->get($this->url($booking))->assertOk();
        $this->assertDatabaseCount('facility_requester_revisions', 0);
    }

    public function test_open_form_cannot_bypass_cutoff_and_new_date_cannot_be_inside_cutoff(): void
    {
        $booking = $this->booking();
        $url = $this->url($booking);
        $payload = $this->payload($booking);
        $this->get($url)->assertOk();
        $this->post($url, array_replace($payload, ['event_date'=>'2026-12-04', 'start_time'=>'09:59', 'end_time'=>'11:00']))->assertSessionHasErrors('event_date');
        $this->travelTo($booking->start_datetime->copy()->subHours(72));
        $this->post($url, $payload)->assertForbidden();
        $this->assertSame('approved', $booking->fresh()->status);
    }

    public function test_expired_changed_recipient_and_other_booking_cannot_be_edited(): void
    {
        $booking = $this->booking();
        $other = $this->booking(['title'=>'Other event', 'requester_email'=>'other@example.test']);
        $url = $this->url($booking);
        $this->post($url, $this->payload($booking, ['reservation_id'=>$other->id, 'requester_email'=>$other->requester_email, 'billing_status'=>'paid']))->assertSessionHasNoErrors();
        $this->assertSame('requester@example.test', $booking->fresh()->requester_email);
        $this->assertSame('unbilled', $booking->fresh()->billing_status);
        $this->assertSame('Original notes', $other->fresh()->notes);
        $booking->update(['requester_email'=>'new@example.test']);
        $this->get($url)->assertNotFound();
        $booking->update(['requester_email'=>'requester@example.test']);
        FacilityReservationAccessLink::query()->update(['expires_at'=>now()->subSecond()]);
        $this->post($url, $this->payload($booking))->assertNotFound();
    }

    public function test_duplicate_stale_and_no_change_submissions_do_not_reset_booking(): void
    {
        $booking = $this->booking();
        $url = $this->url($booking);
        $this->post($url, $this->payload($booking, ['notes'=>'Original notes']))->assertSessionHasErrors('revision');
        $this->assertSame('approved', $booking->fresh()->status);
        $payload = $this->payload($booking);
        $this->post($url, $payload)->assertSessionHasNoErrors();
        $this->post($url, $payload)->assertSessionHasErrors('version');
        $this->assertDatabaseCount('facility_requester_revisions', 1);
        $this->assertSame('pending', $booking->fresh()->status);
    }

    public function test_rejected_deleted_archived_and_cancellation_review_are_blocked(): void
    {
        foreach (['rejected', 'deleted', 'archived', 'cancellation'] as $state) {
            $booking = $this->booking($state === 'rejected' ? ['status'=>'rejected'] : []);
            $url = $this->url($booking);
            if ($state === 'deleted') $booking->delete();
            if ($state === 'archived') { $booking->manually_archived_at=now(); $booking->save(); }
            if ($state === 'cancellation') \App\Models\FacilityReservationCancellation::create(['reservation_id'=>$booking->id,
                'access_link_id'=>FacilityReservationAccessLink::where('reservation_id',$booking->id)->value('id'), 'status'=>'review']);
            $this->get($url)->assertRedirect();
            $this->post($url, $this->payload($booking))->assertForbidden();
        }
    }

    public function test_invalid_resources_and_failed_calendar_removal_leave_booking_unchanged(): void
    {
        $booking = $this->booking(['google_event_id'=>'local-calendar']);
        $url = $this->url($booking);
        $this->room->update(['capacity'=>0]);
        $this->post($url,$this->payload($booking))->assertSessionHasErrors('resources');
        $this->room->update(['capacity'=>20]);
        $this->partialMock(ResourceReservationService::class)->shouldReceive('deleteGoogleCalendarEvent')->once()->andReturn(false);
        $this->post($url,$this->payload($booking))->assertSessionHasErrors('revision');
        $this->assertSame('approved', $booking->fresh()->status);
        $this->assertSame('Original notes', $booking->fresh()->notes);
        $this->assertDatabaseCount('facility_requester_revisions',0);
        Mail::assertNothingQueued();
    }

    public function test_payment_and_old_floor_plan_survive_revision_and_other_recurring_date_is_unchanged(): void
    {
        $booking = $this->booking(['recurrence_series_id'=>'revision-series', 'billing_status'=>'paid', 'paid_at'=>now(), 'soa_path'=>'facility-billing/original-soa.pdf']);
        $other = $this->booking(['recurrence_series_id'=>'revision-series']);
        $proof = $booking->paymentProofs()->create(['path'=>'facility-billing/proof.pdf', 'original_name'=>'proof.pdf', 'paid_on'=>today()]);
        $this->post($this->url($booking),$this->payload($booking,['floor_plan'=>UploadedFile::fake()->create('revised-plan.pdf',10,'application/pdf')]))->assertSessionHasNoErrors();
        $this->assertSame('pending',$booking->fresh()->status);
        $this->assertSame('paid',$booking->fresh()->billing_status);
        $this->assertNotNull($booking->fresh()->paid_at);
        $this->assertSame('facility-billing/original-soa.pdf',$booking->fresh()->soa_path);
        $this->assertDatabaseHas('facility_payment_proofs',['id'=>$proof->id]);
        Storage::disk('local')->assertExists('reservations/original.pdf');
        $this->assertSame('approved',$other->fresh()->status);
        $this->assertSame('Original notes',$other->fresh()->notes);
    }

    public function test_conflicting_revisions_can_be_submitted_but_approval_stays_blocked(): void
    {
        $booking = $this->booking();
        $this->booking(['title'=>'Existing approved event']);
        $this->post($this->url($booking),$this->payload($booking))->assertSessionHasNoErrors();
        $this->expectExceptionMessage('not available');
        app(ResourceReservationService::class)->approveReservation($booking->fresh(),$this->owner->id);
    }
}
