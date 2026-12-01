<?php

namespace Tests\Feature;

use App\Mail\ResourceBookingEdited;
use App\Livewire\Resources\ReservationIndex;
use App\Livewire\Resources\CreateReservation;
use App\Livewire\Resources\ResourceIndex;
use App\Models\Resource;
use App\Models\ResourceReservation;
use App\Models\User;
use App\Services\ResourceReservationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FacilityReservationWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['filesystems.facility_billing_disk' => 'local']);
        Storage::fake('local');
    }

    public function test_orphaned_approval_dialog_cannot_expose_a_model_query_error(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->set('approvalNote', 'An old dialog note')
            ->call('confirmApprove')
            ->assertDispatched('flash', type: 'warning', message: 'Please reopen the reservation before approving it.')
            ->assertSet('approvalNote', null)
            ->set('reservationId', 999999)->call('confirmApprove')
            ->assertSet('reservationId', null);
    }

    public function test_opening_edit_clears_previous_decision_and_repeated_save_is_safe(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Modal QA Room', 'type' => 'room', 'capacity' => 20, 'created_by' => $admin->id]);
        $reservation = ResourceReservation::create([
            'resource_id' => $room->id, 'title' => 'Modal QA', 'status' => 'approved',
            'start_datetime' => '2027-10-11 18:00', 'end_datetime' => '2027-10-11 18:30',
        ]);
        $component = Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForDecision', $reservation->id)->set('approvalNote', 'Stale decision')
            ->call('selectForEdit', $reservation->id)
            ->assertSet('reservationId', null)->assertSet('approvalNote', null)
            ->set('editNotes', 'Only the notes changed')
            ->call('saveEdit')->assertHasNoErrors()->assertSet('editId', null);
        $this->assertSame('approved', $reservation->fresh()->status);
        $this->assertSame('Only the notes changed', $reservation->fresh()->notes);
        $component->call('saveEdit')->assertHasNoErrors()
            ->assertDispatched('flash', type: 'warning', message: 'Please reopen the reservation before saving changes.');
        $this->assertSame(1, DB::table('resource_reservation_edits')->where('reservation_id', $reservation->id)->count());
    }

    public function test_booking_emails_include_equipment_quantity_and_approval_note(): void
    {
        $user = User::factory()->create();
        $equipment = Resource::create(['name' => 'Smartboard QA', 'type' => 'equipment', 'total_quantity' => 3, 'created_by' => $user->id]);
        $reservation = ResourceReservation::create([
            'title' => 'Email quantities QA', 'status' => 'approved', 'approval_note' => 'Use the approved layout.',
            'start_datetime' => '2027-10-11 18:00', 'end_datetime' => '2027-10-11 18:30',
        ]);
        $reservation->equipment()->attach($equipment->id, ['quantity' => 2]);
        foreach (['requester', 'requester-approved', 'requester-rejected'] as $template) {
            $this->assertStringContainsString('Smartboard QA × 2', view('emails.resource-booking.'.$template, ['reservation' => $reservation->fresh()])->render());
        }
        $this->assertStringContainsString('Use the approved layout.', (new \App\Mail\ResourceBookingApproved($reservation->fresh()))->render());
    }

    public function test_bulk_deletion_protects_soa_and_only_deletes_confirmed_series_dates(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $series = (string) Str::uuid();
        $data = ['title' => 'Bulk deletion QA', 'start_datetime' => '2026-12-01 09:00', 'end_datetime' => '2026-12-01 10:00', 'status' => 'pending', 'recurrence_series_id' => $series];
        $eligible = ResourceReservation::create($data);
        $protected = ResourceReservation::create(array_merge($data, ['soa_path' => 'soa/test.pdf', 'status' => 'rejected']));
        $unrelated = ResourceReservation::create(array_merge($data, ['recurrence_series_id' => (string) Str::uuid()]));
        $component = Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->set('selectedSeriesId', $series)->call('selectSeriesForDelete')
            ->assertSee('Protected: SOA uploaded')->call('cancelSeriesDelete')
            ->assertSet('showDeleteSeriesModal', false);
        $this->assertNotSoftDeleted($eligible);
        $component->call('selectSeriesForDelete');
        $lateSoa = ResourceReservation::create($data);
        // A new occurrence after confirmation must not be silently included.
        $component->call('confirmSeriesDelete')->assertSet('showDeleteSeriesModal', false)
            ->assertSet('deleteSeriesIds', []);
        $this->assertSoftDeleted($eligible);
        $this->assertNotSoftDeleted($protected);
        $this->assertNotSoftDeleted($unrelated);
        $this->assertNotSoftDeleted($lateSoa);
        $component->call('confirmSeriesDelete');
        $this->assertNotSoftDeleted($lateSoa);
    }

    public function test_resources_without_capacity_cannot_be_booked(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'No Capacity Room', 'type' => 'room', 'created_by' => $admin->id]);
        $display = Resource::create(['name' => 'Empty Display', 'type' => 'equipment', 'total_quantity' => 0, 'created_by' => $admin->id]);
        $service = app(ResourceReservationService::class);

        $this->assertFalse($service->isResourceAvailable($room->id, '2026-10-06 09:00', '2026-10-06 10:00'));
        $this->assertSame(0, $service->availableEquipmentQuantity($display->id, '2026-10-06 09:00', '2026-10-06 10:00'));
        $form = Livewire::actingAs($admin)->test(CreateReservation::class);
        $this->assertFalse($form->instance()->rooms->contains('id', $room->id));
        $this->assertFalse($form->instance()->equipment->contains('id', $display->id));
    }

    public function test_admin_can_create_resources_without_control_numbers_and_sees_duplicate_error(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));

        Livewire::actingAs($admin)->test(ResourceIndex::class)
            ->set('name', 'First Room')->set('capacity', 5)->set('floor', '2nd Floor')->call('store')->assertHasNoErrors();
        Livewire::actingAs($admin)->test(ResourceIndex::class)
            ->set('name', 'Second Room')->set('capacity', 8)->set('floor', '2nd Floor')->call('store')->assertHasNoErrors();
        $this->assertSame(2, Resource::whereNull('control_number')->count());

        Livewire::actingAs($admin)->test(ResourceIndex::class)
            ->set('name', 'Numbered Room')->set('capacity', 5)->set('floor', '14th Floor')->set('control_number', 'RM-101')->call('store')->assertHasNoErrors();
        Livewire::actingAs($admin)->test(ResourceIndex::class)
            ->set('name', 'Duplicate Number')->set('capacity', 5)->set('floor', '14th Floor')->set('control_number', 'RM-101')->call('store')
            ->assertHasErrors(['control_number' => 'unique']);
    }

    public function test_resource_availability_replenishes_after_approved_booking_ends(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $admin->id]);
        $display = Resource::create(['name' => 'Display', 'type' => 'equipment', 'total_quantity' => 3, 'created_by' => $admin->id]);
        $approved = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'resource_id' => $room->id,
            'title' => 'Approved event', 'start_datetime' => '2026-10-06 09:00',
            'end_datetime' => '2026-10-06 10:00', 'status' => 'approved',
        ]);
        $approved->equipment()->attach($display->id, ['quantity' => 1]);
        $pending = ResourceReservation::create([
            'requester_email' => 'b@example.com', 'title' => 'Pending equipment',
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'pending',
        ]);
        $pending->equipment()->attach($display->id, ['quantity' => 1]);

        try {
            \Carbon\Carbon::setTestNow('2026-10-05 09:30:00');
            $component = Livewire::actingAs($admin)->test(ResourceIndex::class);
            $this->assertSame(['total' => 3, 'approved' => 1, 'bookable' => 2], $component->instance()->availabilityNow()[$display->id]);
            $this->assertSame(['total' => 1, 'approved' => 1, 'bookable' => 0], $component->instance()->availabilityNow()[$room->id]);

            \Carbon\Carbon::setTestNow('2026-10-06 09:30:00');
            $this->assertSame(['total' => 3, 'approved' => 1, 'bookable' => 2], $component->instance()->availabilityNow()[$display->id]);
            $this->assertSame(['total' => 1, 'approved' => 1, 'bookable' => 0], $component->instance()->availabilityNow()[$room->id]);

            \Carbon\Carbon::setTestNow('2026-10-06 10:00:00');
            $this->assertSame(3, $component->instance()->availabilityNow()[$display->id]['bookable']);
            $this->assertSame(1, $component->instance()->availabilityNow()[$room->id]['bookable']);
        } finally {
            \Carbon\Carbon::setTestNow();
        }
    }

    public function test_only_approved_equipment_requests_deplete_the_pool(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        $roomA = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $owner->id]);
        $roomB = Resource::create(['name' => 'Room B', 'type' => 'room', 'capacity' => 20, 'created_by' => $owner->id]);
        $board = Resource::create(['name' => 'Smart Board', 'type' => 'equipment', 'total_quantity' => 3, 'created_by' => $owner->id]);
        $service = app(ResourceReservationService::class);
        $base = ['requester_email' => 'booker@example.com', 'title' => 'Workshop', 'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00'];

        $first = $service->create($base + ['resource_id' => $roomA->id, 'equipment_quantities' => [$board->id => 2]]);
        $second = $service->create($base + ['resource_id' => $roomB->id, 'equipment_quantities' => [$board->id => 1]]);
        $this->assertSame(3, $service->availableEquipmentQuantity($board->id, $base['start_datetime'], $base['end_datetime']));

        $first->update(['status' => 'approved']);
        $this->assertSame(1, $service->availableEquipmentQuantity($board->id, $base['start_datetime'], $base['end_datetime']));
        $this->assertSame([], $service->approvedConflictsForReservation($second));

        $first->update(['status' => 'rejected']);
        $this->assertSame(3, $service->availableEquipmentQuantity($board->id, $base['start_datetime'], $base['end_datetime']));
    }

    public function test_adjacent_approved_equipment_bookings_do_not_double_count_for_a_spanning_request(): void
    {
        $owner = User::factory()->create();
        $board = Resource::create(['name' => 'Smart Board', 'type' => 'equipment', 'total_quantity' => 3, 'created_by' => $owner->id]);
        foreach ([['08:00', '09:00'], ['09:00', '10:00']] as [$start, $end]) {
            $reservation = ResourceReservation::create([
                'title' => 'Approved', 'start_datetime' => "2026-10-06 $start", 'end_datetime' => "2026-10-06 $end", 'status' => 'approved',
            ]);
            $reservation->equipment()->attach($board->id, ['quantity' => 2]);
        }

        $service = app(ResourceReservationService::class);
        $this->assertSame(1, $service->availableEquipmentQuantity($board->id, '2026-10-06 08:00', '2026-10-06 10:00'));
    }

    public function test_reapproving_rejected_booking_checks_availability_again(): void
    {
        $admin = User::factory()->create();
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $admin->id]);
        $service = app(ResourceReservationService::class);
        $rejected = ResourceReservation::create([
            'title' => 'Earlier request', 'resource_id' => $room->id,
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'rejected',
        ]);
        ResourceReservation::create([
            'title' => 'Current booking', 'resource_id' => $room->id,
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'approved',
        ]);

        try {
            $service->approveReservation($rejected, $admin->id);
            $this->fail('A conflicting reservation should not be approved.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('not available', $e->getMessage());
        }
        $this->assertSame('rejected', $rejected->fresh()->status);
    }

    public function test_public_form_requires_floor_plan_and_event_details(): void
    {
        $owner = User::factory()->create();
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $owner->id]);

        Livewire::test(CreateReservation::class)
            ->set('requester_name', '   ')
            ->set('requester_email', 'booker@example.com')
            ->set('resource_id', $room->id)
            ->set('title', 'Workshop')
            ->set('event_date', '2026-10-06')
            ->set('start_time', '09:00')
            ->set('end_time', '10:00')
            ->set('room_terms_accepted', true)->call('submitReservation')
            ->assertHasErrors(['requester_name', 'floor_plan', 'number_of_pax', 'setup_arrangement', 'contact_number']);
    }

    public function test_public_form_creates_recurring_booking_with_floor_plan_and_equipment_quantity(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.facility_upload_disk'));
        $owner = User::factory()->create();
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $owner->id]);
        $display = Resource::create(['name' => 'Display', 'type' => 'equipment', 'total_quantity' => 3, 'created_by' => $owner->id]);

        Livewire::test(CreateReservation::class)
            ->set('requester_name', 'Test Booker')
            ->set('requester_email', 'booker@example.com')
            ->set('resource_id', $room->id)
            ->set('title', 'Workshop')
            ->set('number_of_pax', 10)
            ->set('setup_arrangement', 'Workshop')
            ->set('contact_number', '09171234567')
            ->set('equipment_quantities', [$display->id => 2])
            ->set('event_date', '2026-10-06')
            ->set('start_time', '09:00')
            ->set('end_time', '10:00')
            ->set('recurrence', 'weekly')
            ->set('occurrences', 2)
            ->set('floor_plan', UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'))
            ->set('room_terms_accepted', true)->call('submitReservation')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('resource_reservations', 2);
        $this->assertSame(2, ResourceReservation::where('requester_name', 'Test Booker')->count());
        $this->assertDatabaseHas('resource_reservations', ['start_datetime' => '2026-10-06 09:00:00', 'end_datetime' => '2026-10-06 10:00:00']);
        $this->assertDatabaseHas('resource_reservation_items', ['resource_id' => $display->id, 'quantity' => 2]);
        $seriesIds = ResourceReservation::pluck('recurrence_series_id')->unique();
        $this->assertCount(1, $seriesIds);
        Storage::disk(config('filesystems.facility_upload_disk'))->assertExists(ResourceReservation::first()->floor_plan_path);
    }

    public function test_public_form_rejects_an_end_time_before_the_start_time(): void
    {
        $owner = User::factory()->create();
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $owner->id]);

        Livewire::test(CreateReservation::class)
            ->set('requester_name', 'Test Booker')
            ->set('requester_email', 'booker@example.com')
            ->set('resource_id', $room->id)
            ->set('title', 'Workshop')
            ->set('number_of_pax', 10)
            ->set('setup_arrangement', 'Workshop')
            ->set('contact_number', '09171234567')
            ->set('event_date', '2026-10-06')
            ->set('start_time', '10:00')
            ->set('end_time', '09:00')
            ->set('floor_plan', UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'))
            ->set('room_terms_accepted', true)->call('submitReservation')
            ->assertHasErrors(['end_time']);

        $this->assertDatabaseCount('resource_reservations', 0);
    }

    public function test_custom_weekly_booking_shows_series_details_to_admin(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.facility_upload_disk'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $admin->id]);

        Livewire::test(CreateReservation::class)
            ->set('requester_name', 'Test Booker')
            ->set('requester_email', 'booker@example.com')
            ->set('resource_id', $room->id)
            ->set('title', 'Weekly workshop')
            ->set('number_of_pax', 10)
            ->set('setup_arrangement', 'Workshop')
            ->set('contact_number', '09171234567')
            ->set('event_date', '2026-10-01')
            ->set('start_time', '09:00')
            ->set('end_time', '10:00')
            ->set('recurrence', 'custom')
            ->set('custom_unit', 'week')
            ->set('custom_interval', 1)
            ->set('custom_weekdays', [2, 4])
            ->set('recurrence_ends', 'after')
            ->set('occurrences', 4)
            ->set('floor_plan', UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'))
            ->set('room_terms_accepted', true)->call('submitReservation')
            ->assertHasNoErrors();

        $this->assertSame(
            ['2026-10-01', '2026-10-06', '2026-10-08', '2026-10-13'],
            ResourceReservation::orderBy('start_datetime')->get()->map(fn ($reservation) => $reservation->start_datetime->toDateString())->all()
        );
        $this->assertDatabaseHas('resource_reservations', ['recurrence_position' => 4, 'recurrence_total' => 4]);
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->assertSee('Recurring event')
            ->assertSee('Every 1 week on Tue, Thu');
    }

    public function test_recurring_request_is_accepted_and_flags_only_conflicting_dates(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $owner->id]);
        $service = app(ResourceReservationService::class);
        $existing = $service->create(['requester_email' => 'a@example.com', 'resource_id' => $room->id, 'title' => 'Existing', 'start_datetime' => '2026-10-13 09:00', 'end_datetime' => '2026-10-13 10:00']);
        $existing->update(['status' => 'approved']);

        $series = $service->createSeries(['requester_email' => 'b@example.com', 'resource_id' => $room->id, 'title' => 'Weekly', 'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00'], 'weekly', 3);

        $this->assertDatabaseCount('resource_reservations', 4);
        $this->assertSame([], $service->approvedConflictsForReservation($series[0]));
        $this->assertSame(['Room A'], $service->approvedConflictsForReservation($series[1]));
        $this->assertSame([], $service->approvedConflictsForReservation($series[2]));
    }

    public function test_room_overlap_is_accepted_for_review_but_blocked_at_approval(): void
    {
        Mail::fake();
        $owner = User::factory()->create();
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $owner->id]);
        $service = app(ResourceReservationService::class);
        $base = ['requester_email' => 'a@example.com', 'resource_id' => $room->id, 'title' => 'Workshop'];
        $first = $service->create($base + ['start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00']);
        $service->create($base + ['start_datetime' => '2026-10-06 10:00', 'end_datetime' => '2026-10-06 11:00']);
        $overlap = $service->create($base + ['start_datetime' => '2026-10-06 09:30', 'end_datetime' => '2026-10-06 10:30']);
        $this->assertDatabaseCount('resource_reservations', 3);
        $this->assertSame([], $service->approvedConflictsForReservation($overlap));
        $first->update(['status' => 'approved']);
        $this->assertSame(['Room A'], $service->approvedConflictsForReservation($overlap));

        $this->expectException(\Exception::class);
        $service->approveReservation($overlap, $owner->id);
    }

    public function test_public_conflict_warning_and_admin_tag_update_with_approved_bookings(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.facility_upload_disk'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $admin->id]);
        $approved = ResourceReservation::create([
            'title' => 'Existing', 'resource_id' => $room->id,
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00', 'status' => 'approved',
        ]);

        Livewire::test(CreateReservation::class)
            ->set('requester_name', 'Test Booker')
            ->set('requester_email', 'booker@example.com')
            ->set('resource_id', $room->id)
            ->set('title', 'Conflicting workshop')
            ->set('number_of_pax', 10)
            ->set('setup_arrangement', 'Workshop')
            ->set('contact_number', '09171234567')
            ->set('event_date', '2026-10-06')
            ->set('start_time', '09:30')
            ->set('end_time', '10:30')
            ->call('checkSchedule')
            ->assertSet('scheduleConflictWarnings', ['2026-10-06' => ['Room A']])
            ->set('end_time', '11:00')
            ->assertSet('scheduleConflictWarnings', [])
            ->set('end_time', '10:30')
            ->call('checkSchedule')
            ->assertSet('scheduleConflictWarnings', ['2026-10-06' => ['Room A']])
            ->set('floor_plan', UploadedFile::fake()->create('plan.pdf', 100, 'application/pdf'))
            ->set('room_terms_accepted', true)->call('submitReservation')
            ->assertHasNoErrors();

        $request = ResourceReservation::where('title', 'Conflicting workshop')->firstOrFail();
        $this->assertSame('pending', $request->status);
        $this->assertSame([$approved->id], app(ResourceReservationService::class)
            ->blockingApprovedReservations($request)->pluck('id')->all());
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->assertSee('Conflict with approved booking')
            ->call('showConflictManager', $request->id)
            ->assertSee('Manage conflict for ' . $request->title)
            ->assertSee('Request #' . $request->id)
            ->assertSee('Approved #' . $approved->id)
            ->assertSee('Edit approved booking')
            ->call('selectForDecision', $request->id)
            ->assertSee('Cannot approve while this conflicts')
            ->call('confirmApprove');
        $this->assertSame('pending', $request->fresh()->status);

        $approved->update(['status' => 'rejected']);
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->assertDontSee('Conflict with approved booking');
    }

    public function test_admin_can_sort_reservations_by_event_date_independent_of_submission_order(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));

        ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Later event submitted first',
            'start_datetime' => '2026-10-09 09:00', 'end_datetime' => '2026-10-09 10:00',
            'status' => 'approved',
        ]);
        ResourceReservation::create([
            'requester_email' => 'b@example.com', 'title' => 'Earlier event submitted second',
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'approved',
        ]);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->set('statusFilter', 'approved')
            ->assertSet('eventDateSort', 'desc')
            ->assertSeeInOrder(['Later event submitted first', 'Earlier event submitted second'])
            ->set('eventDateSort', 'asc')
            ->assertSeeInOrder(['Earlier event submitted second', 'Later event submitted first']);
    }

    public function test_recurring_series_uses_its_next_upcoming_event_for_sorting(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $seriesId = (string) \Illuminate\Support\Str::uuid();
        $this->travelTo(\Carbon\Carbon::parse('2026-10-10 12:00:00'));

        ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Recurring workshop',
            'start_datetime' => '2026-10-01 09:00', 'end_datetime' => '2026-10-01 10:00',
            'status' => 'approved', 'recurrence_series_id' => $seriesId,
            'recurrence_label' => 'Weekly', 'recurrence_position' => 1, 'recurrence_total' => 2,
        ]);
        ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Recurring workshop',
            'start_datetime' => '2026-10-15 09:00', 'end_datetime' => '2026-10-15 10:00',
            'status' => 'pending', 'recurrence_series_id' => $seriesId,
            'recurrence_label' => 'Weekly', 'recurrence_position' => 2, 'recurrence_total' => 2,
        ]);
        ResourceReservation::create([
            'requester_email' => 'b@example.com', 'title' => 'Single booking',
            'start_datetime' => '2026-10-12 09:00', 'end_datetime' => '2026-10-12 10:00',
            'status' => 'pending',
        ]);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->set('statusFilter', 'all')
            ->set('eventDateSort', 'asc')
            ->assertSeeInOrder(['Single booking', 'Recurring workshop'])
            ->assertSee('Next event: Oct 15, 2026')
            ->assertSee('For Approval: 1')
            ->assertSee('Approved: 1');
    }

    public function test_for_approval_sorts_and_groups_by_request_date(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $older = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Older request, later event',
            'start_datetime' => '2026-10-20 09:00', 'end_datetime' => '2026-10-20 10:00',
            'status' => 'pending',
        ]);
        $newer = ResourceReservation::create([
            'requester_email' => 'b@example.com', 'title' => 'Newer request, earlier event',
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'pending',
        ]);
        DB::table('resource_reservations')->where('id', $older->id)->update(['created_at' => '2026-09-25 09:00:00']);
        DB::table('resource_reservations')->where('id', $newer->id)->update(['created_at' => '2026-10-01 09:00:00']);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->assertSee('Sort by request date')
            ->assertSeeInOrder(['October 2026', 'Newer request, earlier event', 'September 2026', 'Older request, later event'])
            ->set('requestDateSort', 'asc')
            ->assertSeeInOrder(['September 2026', 'Older request, later event', 'October 2026', 'Newer request, earlier event']);
    }

    public function test_deleting_one_reservation_soft_deletes_only_that_reservation(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $first = ResourceReservation::create(['requester_email' => 'a@example.com', 'title' => 'First', 'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00', 'status' => 'pending']);
        $second = ResourceReservation::create(['requester_email' => 'b@example.com', 'title' => 'Second', 'start_datetime' => '2026-10-07 09:00', 'end_datetime' => '2026-10-07 10:00', 'status' => 'pending']);

        $component = Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForDelete', $first->id)
            ->assertSet('deleteId', $first->id)
            ->assertSet('showDeleteModal', true)
            ->call('confirmDelete')
            ->assertSet('deleteId', null)
            ->assertSet('showDeleteModal', false)
            ->call('confirmDelete')
            ->assertSet('deleteId', null);

        $this->assertSoftDeleted('resource_reservations', ['id' => $first->id]);
        $this->assertDatabaseHas('resource_reservations', ['id' => $second->id, 'deleted_at' => null]);

        $component->call('selectForDelete', $second->id)
            ->assertSet('deleteId', $second->id)
            ->call('cancelDelete')
            ->assertSet('deleteId', null)
            ->assertSet('showDeleteModal', false)
            ->call('confirmDelete');
        $this->assertDatabaseHas('resource_reservations', ['id' => $second->id, 'deleted_at' => null]);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->set('statusFilter', 'deleted')
            ->call('restoreReservation', $first->id);
        $this->assertDatabaseHas('resource_reservations', ['id' => $first->id, 'deleted_at' => null, 'status' => 'pending']);
    }

    public function test_admin_edit_of_approved_booking_keeps_it_approved(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $admin->id]);
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'resource_id' => $room->id,
            'title' => 'Original', 'start_datetime' => '2026-10-06 09:00',
            'end_datetime' => '2026-10-06 10:00', 'status' => 'approved',
            'approved_by' => $admin->id, 'approved_at' => now(),
        ]);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForEdit', $reservation->id)
            ->set('editTitle', 'Revised')
            ->call('saveEdit')
            ->assertHasNoErrors();

        $this->assertSame('approved', $reservation->fresh()->status);
        $this->assertSame('Revised', $reservation->fresh()->title);
        $this->assertSame($admin->id, $reservation->fresh()->approved_by);
        $this->assertNotNull($reservation->fresh()->approved_at);
        $this->assertDatabaseHas('resource_reservation_edits', ['reservation_id' => $reservation->id, 'edited_by' => $admin->id]);
    }

    public function test_edit_shows_only_requested_equipment_and_can_add_another_type(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $requested = Resource::create(['name' => 'Requested Display', 'type' => 'equipment', 'total_quantity' => 2, 'created_by' => $admin->id]);
        $other = Resource::create(['name' => 'Other Display', 'type' => 'equipment', 'total_quantity' => 3, 'created_by' => $admin->id]);
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Workshop',
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'pending',
        ]);
        $reservation->equipment()->attach($requested->id, ['quantity' => 1]);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForEdit', $reservation->id)
            ->assertSet('editEquipment', [$requested->id => 1])
            ->assertSee('Requested Requested Display')
            ->assertDontSee('Requested Other Display')
            ->set('editEquipmentToAdd', $other->id)
            ->call('addEditEquipment')
            ->assertSet('editEquipment', [$requested->id => 1, $other->id => 1]);
    }

    public function test_overdue_bill_remains_visible_for_manual_review(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Workshop',
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'approved', 'billing_status' => 'billed',
            'soa_sent_at' => today()->subDays(16), 'payment_due_at' => today()->subDay(),
        ]);

        Livewire::actingAs($admin)->test(ReservationIndex::class)->set('statusFilter', 'approved')->set('approvedFilter', 'billed')->assertSee('Overdue');

        $reservation->update(['billing_status' => 'paid', 'paid_at' => now()]);
        Livewire::actingAs($admin)->test(ReservationIndex::class)->set('statusFilter', 'approved')->assertDontSee('Overdue');
    }

    public function test_admin_uploads_soa_then_marks_reservation_paid(): void
    {
        Storage::fake(config('filesystems.facility_upload_disk'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Workshop',
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'approved',
        ]);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForBilling', $reservation->id)
            ->set('soaSentDate', '2026-09-28')
            ->call('markBilled')
            ->assertHasErrors(['soaFile'])
            ->set('soaFile', UploadedFile::fake()->create('soa.pdf', 100, 'application/pdf'))
            ->assertHasNoErrors()
            ->call('markBilled')
            ->assertHasNoErrors();

        $reservation->refresh();
        $this->assertSame('unbilled', $reservation->billing_status);
        $this->assertSame(today()->addDays(15)->toDateString(), $reservation->payment_due_at->toDateString());
        $this->assertTrue($reservation->soa_email_pending);
        Mail::fake();
        app(\App\Services\FacilityBillingEmailService::class)->queue($reservation->id, 'soa');
        $reservation->refresh();
        $this->assertSame('billed', $reservation->billing_status);
        $this->assertSame(today()->addDays(15)->toDateString(), $reservation->payment_due_at->toDateString());
        \App\Support\FacilityBillingStorage::disk($reservation->soa_path)->assertExists($reservation->soa_path);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForPayment', $reservation->id)
            ->set('paymentReference', 'QA-REF')->set('paymentSubmissionNote', 'Proof received from requester')
            ->set('paymentDate', '2026-10-01')
            ->call('recordPayment')->assertHasErrors(['paymentProofs'])
            ->set('paymentProof', UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf'))
            ->call('recordPayment')->assertHasNoErrors();
        $this->assertSame('billed', $reservation->fresh()->billing_status);
        $this->assertNull($reservation->fresh()->paid_at);
        Mail::assertNotQueued(\App\Mail\FacilityPaymentReceived::class);
        $this->confirmSubmittedPayment($reservation);
        $this->assertSame('paid', $reservation->fresh()->billing_status);
        $this->assertSame('2026-10-01', $reservation->fresh()->paid_at->toDateString());
        Mail::assertQueued(\App\Mail\FacilityPaymentReceived::class, fn ($mail) => $mail->hasTo('a@example.com')
            && str_contains($mail->render(), 'Payment received') && str_contains($mail->render(), 'Oct 1, 2026'));
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForPayment', $reservation->id)->set('paymentReference', 'QA-REF')->set('paymentSubmissionNote', 'Proof received from requester')
            ->set('paymentDate', '2026-10-01')->call('recordPayment')->assertHasErrors('paymentProofs');
        Mail::assertQueued(\App\Mail\FacilityPaymentReceived::class, 1);
        \App\Support\FacilityBillingStorage::disk($reservation->fresh()->payment_proof_path)->assertExists($reservation->fresh()->payment_proof_path);
    }

    public function test_billed_reservation_requires_payment_proof_and_keeps_approval(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Room A', 'type' => 'room', 'capacity' => 20, 'created_by' => $admin->id]);
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'resource_id' => $room->id,
            'title' => 'Workshop', 'start_datetime' => '2026-10-06 09:00',
            'end_datetime' => '2026-10-06 10:00', 'status' => 'approved',
            'billing_status' => 'billed', 'soa_path' => 'reservations/soa/example.pdf',
            'soa_sent_at' => '2026-09-28', 'payment_due_at' => '2026-10-13',
            'approved_by' => $admin->id, 'approved_at' => now(),
        ]);

        Storage::fake(config('filesystems.facility_upload_disk'));
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForPayment', $reservation->id)
            ->set('paymentReference', 'QA-REF')->set('paymentSubmissionNote', 'Proof received from requester')
            ->set('paymentDate', '2026-10-02')
            ->set('paymentProof', UploadedFile::fake()->create('payment.pdf', 100, 'application/pdf'))
            ->call('recordPayment')->assertHasNoErrors();

        $reservation->refresh();
        $this->assertSame('approved', $reservation->status);
        $this->assertSame('billed', $reservation->billing_status);
        $this->assertNull($reservation->paid_at);
        $this->confirmSubmittedPayment($reservation);
        $reservation->refresh();
        $this->assertSame('paid', $reservation->billing_status);
        $this->assertNotNull($reservation->paid_at);
        $this->assertSame('2026-10-13', $reservation->payment_due_at->toDateString());
    }

    public function test_payment_can_be_recorded_after_soa_upload_before_email_is_sent(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.facility_upload_disk'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Uploaded SOA',
            'start_datetime' => now()->addDay(), 'end_datetime' => now()->addDay()->addHour(),
            'status' => 'approved', 'billing_status' => 'unbilled',
            'soa_path' => 'reservations/soa/example.pdf', 'soa_email_pending' => true,
            'payment_due_at' => today()->addDays(15),
        ]);
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForPayment', $reservation->id)->assertStatus(200)
            ->set('paymentReference', 'QA-REF')->set('paymentSubmissionNote', 'Proof received from requester')
            ->set('paymentDate', today()->toDateString())
            ->set('paymentProofs', [UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf')])
            ->call('recordPayment')->assertHasNoErrors();
        $reservation->refresh();
        $this->assertSame('billed', $reservation->billing_status);
        $this->assertNull($reservation->paid_at);
        $this->assertTrue($reservation->soa_email_pending);
        $this->assertSame(0, $reservation->paymentProofs()->count());
        Mail::assertNotQueued(\App\Mail\FacilityPaymentReceived::class);
        $this->confirmSubmittedPayment($reservation);
        $reservation->refresh();
        $this->assertSame('paid', $reservation->billing_status);
        $this->assertSame('approved', $reservation->status);
        $this->assertNull($reservation->soa_sent_at);
        $this->assertFalse($reservation->soa_email_pending);
        $this->assertSame(1, $reservation->paymentProofs()->count());
        Mail::assertQueued(\App\Mail\FacilityPaymentReceived::class, 1);
        $reservation->update(['soa_path' => null]);
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForPayment', $reservation->id)->assertStatus(422);
    }

    public function test_approved_recurring_dates_appear_separately_and_bulk_approval_skips_conflicts(): void
    {
        Mail::fake();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Series room', 'type' => 'room', 'floor' => '14th Floor', 'capacity' => 20, 'created_by' => $admin->id]);
        $seriesId = (string) Str::uuid();
        $first = ResourceReservation::create(['requester_email' => 'qa@example.test', 'resource_id' => $room->id, 'title' => 'Series QA', 'start_datetime' => '2026-12-01 09:00', 'end_datetime' => '2026-12-01 10:00', 'status' => 'pending', 'recurrence_series_id' => $seriesId]);
        $second = ResourceReservation::create(['requester_email' => 'qa@example.test', 'resource_id' => $room->id, 'title' => 'Series QA', 'start_datetime' => '2026-12-08 09:00', 'end_datetime' => '2026-12-08 10:00', 'status' => 'pending', 'recurrence_series_id' => $seriesId]);
        $third = ResourceReservation::create(['requester_email' => 'qa@example.test', 'resource_id' => $room->id, 'title' => 'Series QA', 'start_datetime' => '2027-01-05 09:00', 'end_datetime' => '2027-01-05 10:00', 'status' => 'pending', 'recurrence_series_id' => $seriesId]);
        ResourceReservation::create(['requester_email' => 'other@example.test', 'resource_id' => $room->id, 'title' => 'Blocking event', 'start_datetime' => '2026-12-08 09:30', 'end_datetime' => '2026-12-08 10:30', 'status' => 'approved']);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('showRecurringSeries', $seriesId)
            ->call('approvePendingSeries');

        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame('pending', $second->fresh()->status);
        $this->assertSame('approved', $third->fresh()->status);
        $groups = Livewire::actingAs($admin)->test(ReservationIndex::class)->set('statusFilter', 'approved')->instance()->bookingGroups->flatten(1);
        $this->assertTrue($groups->contains(fn ($group) => $group['representative']->id === $first->id && !$group['is_series']));
        $this->assertTrue($groups->contains(fn ($group) => $group['representative']->id === $third->id && !$group['is_series']));
    }

    public function test_deleted_recurring_dates_can_be_restored_together(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Restore room', 'type' => 'room', 'floor' => '2nd Floor', 'capacity' => 20, 'created_by' => $admin->id]);
        $seriesId = (string) Str::uuid();
        $dates = ['2026-12-01', '2026-12-08'];
        foreach ($dates as $date) {
            $reservation = ResourceReservation::create(['requester_email' => 'qa@example.test', 'resource_id' => $room->id, 'title' => 'Restore QA', 'start_datetime' => "$date 09:00", 'end_datetime' => "$date 10:00", 'status' => 'approved', 'recurrence_series_id' => $seriesId]);
            $reservation->delete();
        }
        Livewire::actingAs($admin)->test(ReservationIndex::class)->call('showRecurringSeries', $seriesId)->call('restoreDeletedSeries');
        $this->assertSame(2, ResourceReservation::where('recurrence_series_id', $seriesId)->where('status', 'pending')->count());
    }

    public function test_admin_edit_email_is_sent_only_when_button_is_used(): void
    {
        Mail::fake();
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $room = Resource::create(['name' => 'Edit room', 'type' => 'room', 'floor' => '3rd Floor', 'capacity' => 20, 'created_by' => $admin->id]);
        $reservation = ResourceReservation::create(['requester_email' => 'qa@example.test', 'resource_id' => $room->id, 'title' => 'Edit QA', 'start_datetime' => '2026-12-01 09:00', 'end_datetime' => '2026-12-01 10:00', 'status' => 'pending']);

        Livewire::actingAs($admin)->test(ReservationIndex::class)->call('selectForEdit', $reservation->id)
            ->set('editNotes', 'Updated setup instructions')->call('saveEdit')->assertHasNoErrors();
        Mail::assertNotQueued(ResourceBookingEdited::class);
        Livewire::actingAs($admin)->test(ReservationIndex::class)->call('emailReservationChanges', $reservation->id);
        Mail::assertQueued(ResourceBookingEdited::class, fn ($mail) => $mail->reservation->id === $reservation->id && collect($mail->changes)->contains('label', 'Notes'));
        $this->assertDatabaseHas('resource_reservation_edits', ['reservation_id' => $reservation->id, 'email_available' => true]);
        $this->assertNotNull(DB::table('resource_reservation_edits')->where('reservation_id', $reservation->id)->value('email_queued_at'));
    }

    public function test_approved_reservation_cannot_be_deleted_until_soa_is_removed(): void
    {
        Storage::fake(config('filesystems.facility_upload_disk'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $path = 'reservations/soa/existing.pdf';
        Storage::disk(config('filesystems.facility_upload_disk'))->put($path, 'test SOA');
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Workshop',
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'approved', 'billing_status' => 'billed', 'soa_path' => $path,
            'soa_sent_at' => '2026-09-28', 'payment_due_at' => '2026-10-13',
        ]);

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForDelete', $reservation->id)
            ->assertSet('deleteId', null)
            ->call('selectForSoaRemoval', $reservation->id)
            ->assertSet('showRemoveSoaModal', true)
            ->call('confirmSoaRemoval')
            ->assertSet('showRemoveSoaModal', false)
            ->call('selectForDelete', $reservation->id)
            ->assertSet('deleteId', $reservation->id)
            ->call('confirmDelete');

        Storage::disk(config('filesystems.facility_upload_disk'))->assertMissing($path);
        $this->assertSoftDeleted('resource_reservations', ['id' => $reservation->id]);
        $this->assertDatabaseHas('resource_reservations', ['id' => $reservation->id, 'soa_path' => null, 'billing_status' => 'unbilled']);
    }

    public function test_manager_corrected_proofs_require_finance_and_retain_existing_files(): void
    {
        Mail::fake();
        Storage::fake(config('filesystems.facility_upload_disk'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $oldPath = 'reservations/payments/approved.pdf';
        Storage::disk(config('filesystems.facility_upload_disk'))->put($oldPath, 'old proof');
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Additional payment',
            'start_datetime' => now()->addDays(2), 'end_datetime' => now()->addDays(2)->addHour(),
            'status' => 'approved', 'billing_status' => 'paid', 'soa_path' => 'soa.pdf',
            'paid_at' => today()->subDay(), 'payment_proof_path' => $oldPath,
        ]);
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForPayment', $reservation->id)
            ->set('paymentReference', 'QA-REF')->set('paymentSubmissionNote', 'Proof received from requester')
            ->set('paymentDate', today()->toDateString())
            ->set('paymentProofs', [
                UploadedFile::fake()->create('bank.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('receipt.pdf', 100, 'application/pdf'),
            ])
            ->call('recordPayment')->assertHasNoErrors();
        $reservation->refresh();
        $this->assertSame('billed', $reservation->billing_status);
        $this->assertCount(1, $reservation->paymentProofs);
        $this->assertSame($oldPath, $reservation->payment_proof_path);
        Mail::assertNotQueued(\App\Mail\FacilityPaymentReceived::class);
        $this->confirmSubmittedPayment($reservation);
        $reservation->refresh();
        $this->assertCount(3, $reservation->paymentProofs);
        $this->assertNotSame($oldPath, $reservation->payment_proof_path);
        $this->assertSame('paid', $reservation->billing_status);
        foreach ($reservation->paymentProofs as $proof) {
            \App\Support\FacilityBillingStorage::disk($proof->path)->assertExists($proof->path);
        }
        $this->assertSame(today()->subDay()->toDateString(), $reservation->paymentProofs->first()->paid_on->toDateString());
        Mail::assertNotQueued(\App\Mail\FacilityPaymentReceived::class);
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForPayment', $reservation->id)
            ->set('paymentProofs', [UploadedFile::fake()->create('invalid.txt', 10, 'text/plain')])
            ->call('recordPayment')->assertHasErrors(['paymentProofs.0']);
        $this->assertSame(3, $reservation->paymentProofs()->count());
    }

    public function test_paid_soa_replacement_requires_reason_and_preserves_payment_while_removal_stays_blocked(): void
    {
        Storage::fake(config('filesystems.facility_upload_disk'));
        $admin = User::factory()->create();
        $admin->assignRole(Role::findOrCreate('facility.admin', 'web'));
        $oldPath = 'reservations/soa/old.pdf';
        Storage::disk(config('filesystems.facility_upload_disk'))->put($oldPath, 'old SOA');
        $reservation = ResourceReservation::create([
            'requester_email' => 'a@example.com', 'title' => 'Workshop',
            'start_datetime' => '2026-10-06 09:00', 'end_datetime' => '2026-10-06 10:00',
            'status' => 'approved', 'billing_status' => 'paid', 'soa_path' => $oldPath,
            'soa_sent_at' => '2026-09-28', 'payment_due_at' => '2026-10-13', 'paid_at' => now(),
        ]);
        $paidAt = $reservation->paid_at;

        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->set('billingId', $reservation->id)
            ->set('soaFile', UploadedFile::fake()->create('replacement.pdf', 100, 'application/pdf'))
            ->call('markBilled')
            ->assertHasErrors(['soaReplacementReason']);
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->set('removeSoaId', $reservation->id)->call('confirmSoaRemoval');
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForBilling', $reservation->id)->assertStatus(200)
            ->set('soaReplacementReason', 'Corrected organizer name')
            ->set('soaFile', UploadedFile::fake()->create('replacement.pdf', 100, 'application/pdf'))
            ->call('markBilled')->assertHasNoErrors();
        Livewire::actingAs($admin)->test(ReservationIndex::class)
            ->call('selectForSoaRemoval', $reservation->id)->assertStatus(422);

        $reservation->refresh();
        $this->assertSame('paid', $reservation->billing_status);
        $this->assertTrue($reservation->paid_at->equalTo($paidAt));
        $this->assertNotSame($oldPath, $reservation->soa_path);
        $this->assertSame('2026-10-13', $reservation->payment_due_at->toDateString());
        $this->assertFalse($reservation->soa_email_pending);
        $this->assertSame('Corrected organizer name', $reservation->soaRevisions()->first()->reason);
        Storage::disk(config('filesystems.facility_upload_disk'))->assertExists($oldPath);
        \App\Support\FacilityBillingStorage::disk($reservation->soa_path)->assertExists($reservation->soa_path);
    }
    private function confirmSubmittedPayment(ResourceReservation $reservation): void
    {
        $verifier = User::factory()->create();
        $verifier->assignRole(Role::findOrCreate('facility.payment-verifier', 'web'));
        $submission = $reservation->paymentSubmissions()->where('status', 'pending')->latest('id')->firstOrFail();
        app(\App\Services\FacilityPaymentVerificationService::class)->review($submission->id, $verifier, 'confirmed', 'Finance checked full payment');
    }
}
