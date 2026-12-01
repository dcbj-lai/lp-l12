<?php

namespace Tests\Feature;

use App\Livewire\Resources\CreateReservation;
use App\Models\{Resource, ResourceReservation, User};
use App\Support\FacilityRoomTerms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{Mail, Storage};
use Livewire\Livewire;
use Tests\TestCase;

class FacilityRoomTermsTest extends TestCase
{
    use RefreshDatabase;

    public function test_terms_page_is_public_and_contains_the_current_snapshot(): void
    {
        $this->get(route('resources.room-terms'))->assertOk()
            ->assertSee('Charges and Penalties')->assertSee('Php 5,000.00')
            ->assertSee('STRICTLY NO RUSH OR LAST-MINUTE REQUESTS WILL BE ACCEPTED.');
    }

    public function test_acknowledgement_is_required_and_recorded_for_each_recurring_date(): void
    {
        Mail::fake(); Storage::fake(config('filesystems.facility_upload_disk'));
        $user = User::factory()->create();
        $room = Resource::create(['name' => 'Terms QA room', 'type' => 'room', 'capacity' => 20, 'created_by' => $user->id]);
        $form = Livewire::test(CreateReservation::class)
            ->set('requester_name', 'Terms QA')->set('requester_email', 'terms@example.test')
            ->set('resource_id', $room->id)->set('title', 'Terms test')->set('number_of_pax', 10)
            ->set('setup_arrangement', 'Workshop')->set('contact_number', '09170000000')
            ->set('event_date', '2026-12-20')->set('start_time', '09:00')->set('end_time', '10:00')
            ->set('recurrence', 'daily')->set('occurrences', 2)
            ->set('floor_plan', UploadedFile::fake()->create('plan.pdf', 10, 'application/pdf'));
        $form->call('submitReservation')->assertHasErrors(['room_terms_accepted']);
        $this->assertDatabaseCount('resource_reservations', 0);
        Mail::assertNothingQueued();
        $form->set('room_terms_accepted', true)->call('submitReservation')->assertHasNoErrors()
            ->assertSet('room_terms_accepted', false);
        $this->assertDatabaseCount('resource_reservations', 2);
        foreach (ResourceReservation::all() as $booking) {
            $this->assertNotNull($booking->room_terms_accepted_at);
            $this->assertSame(FacilityRoomTerms::version(), $booking->room_terms_version);
        }
    }
}
