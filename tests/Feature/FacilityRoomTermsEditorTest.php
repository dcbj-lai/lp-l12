<?php

namespace Tests\Feature;

use App\Livewire\Resources\{RoomTermsConfiguration, CreateReservation};
use App\Models\{User, Resource};
use App\Support\FacilityRoomTerms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail, Storage};
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FacilityRoomTermsEditorTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::findOrCreate('facility.admin', 'web'));
        return $user;
    }

    public function test_only_facility_admins_can_open_and_save_terms(): void
    {
        $this->get(route('resources.terms-configuration'))->assertRedirect();
        $user = User::factory()->create();
        $this->actingAs($user)->get(route('resources.terms-configuration'))->assertForbidden();
        Livewire::actingAs($user)->test(RoomTermsConfiguration::class)->assertForbidden();
        $admin = $this->admin();
        $editor = Livewire::actingAs($admin)->test(RoomTermsConfiguration::class);
        $admin->removeRole('facility.admin');
        $editor->call('save')->assertForbidden();
    }

    public function test_editor_publishes_title_subtext_body_and_retains_previous_versions(): void
    {
        $editor = Livewire::actingAs($this->admin())->test(RoomTermsConfiguration::class);
        $editor->set('title', 'Room guidelines')->set('subtitle', 'Review before booking.')
            ->set('body', "* Room care\n   * Leave the room clean.\n<script>alert('test')</script>")
            ->call('save')->assertHasNoErrors()->assertSet('saved', true);
        $first = FacilityRoomTerms::current();
        $this->get(route('resources.room-terms'))->assertOk()->assertSee('Room guidelines')->assertSee('Review before booking.')
            ->assertSee('Leave the room clean.')->assertDontSee("<script>alert('test')</script>", false);
        $this->get(route('resources.book'))->assertOk()->assertSee('Room guidelines')->assertSee('Review before booking.');
        $editor->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('facility_room_terms_versions', 1);
        $editor->set('subtitle', 'Updated instructions.')->call('save')->assertHasNoErrors();
        $this->assertDatabaseCount('facility_room_terms_versions', 2);
        $this->assertDatabaseHas('facility_room_terms_versions', ['version' => $first['version'], 'subtitle' => 'Review before booking.']);
        $this->assertNotSame($first['version'], FacilityRoomTerms::version());
    }

    public function test_required_fields_and_stale_editor_are_rejected(): void
    {
        $admin = $this->admin();
        $first = Livewire::actingAs($admin)->test(RoomTermsConfiguration::class);
        $second = Livewire::actingAs($admin)->test(RoomTermsConfiguration::class);
        $first->set('title', '')->call('save')->assertHasErrors('title');
        $first->set('title', 'Published title')->call('save')->assertHasNoErrors();
        $second->set('title', 'Stale title')->call('save')->assertHasErrors('body');
        $this->assertSame('Published title', FacilityRoomTerms::current()['title']);
    }

    public function test_rich_text_preview_is_unsaved_and_safe_formatting_is_retained(): void
    {
        $editor = Livewire::actingAs($this->admin())->test(RoomTermsConfiguration::class)
            ->set('body', '<h2>Room rules</h2><p><strong>Important</strong> <em>reminder</em></p><ul><li>Keep clean</li></ul><img src=x onerror=alert(1)><script>alert(2)</script>')
            ->call('preview')->assertHasNoErrors()->assertSet('showPreview', true);
        $this->assertDatabaseCount('facility_room_terms_versions', 0);
        $html = $editor->get('previewHtml');
        $this->assertStringContainsString('<strong>Important</strong>', $html);
        $this->assertStringContainsString('<ul><li>Keep clean</li></ul>', $html);
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onerror', $html);
        $editor->call('save')->assertHasNoErrors();
        $this->assertSame('html', FacilityRoomTerms::current()['format']);
        $this->get(route('resources.room-terms'))->assertOk()->assertSee('<strong>Important</strong>', false)
            ->assertSee('<h2>Room rules</h2>', false)->assertDontSee('onerror');
        $editor->set('body', '<p><br></p>')->call('save')->assertHasErrors('body');
    }

    public function test_booking_cannot_accept_an_outdated_terms_version(): void
    {
        Mail::fake(); Storage::fake(config('filesystems.facility_upload_disk'));
        $admin = $this->admin();
        $room = Resource::create(['name' => 'Terms test room', 'type' => 'room', 'capacity' => 20, 'created_by' => $admin->id]);
        $form = Livewire::test(CreateReservation::class)
            ->set('requester_name', 'Terms QA')->set('requester_email', 'qa@example.test')->set('resource_id', $room->id)
            ->set('title', 'Terms version QA')->set('number_of_pax', 10)->set('setup_arrangement', 'Theater')
            ->set('contact_number', '09170000000')->set('event_date', '2026-12-20')->set('start_time', '09:00')->set('end_time', '10:00')
            ->set('floor_plan', UploadedFile::fake()->create('floor.pdf', 10, 'application/pdf'))->set('room_terms_accepted', true);
        Livewire::actingAs($admin)->test(RoomTermsConfiguration::class)->set('title', 'Changed while booking')->call('save')->assertHasNoErrors();
        $form->call('submitReservation')->assertHasErrors('room_terms_accepted');
        $this->assertDatabaseCount('resource_reservations', 0);
        Mail::assertNothingQueued();
    }
}
