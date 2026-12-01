<?php

namespace App\Livewire\Resources;

use App\Support\FacilityRoomTerms;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

class RoomTermsConfiguration extends Component
{
    public string $title = '';
    public string $subtitle = '';
    public string $body = '';
    #[Locked]
    public string $loadedVersion = '';
    public bool $saved = false;
    public bool $showPreview = false;
    #[Locked]
    public string $previewHtml = '';

    public function mount(): void
    {
        abort_unless(auth()->user()?->hasRole('facility.admin'), 403);
        $current = FacilityRoomTerms::current();
        $this->title = $current['title'];
        $this->subtitle = $current['subtitle'];
        $this->body = FacilityRoomTerms::html($current);
        $this->loadedVersion = $current['version'];
    }

    public function save(): void
    {
        abort_unless(auth()->user()?->hasRole('facility.admin'), 403);
        $this->saved = false;
        $data = $this->validate(['title' => 'required|string|max:255', 'subtitle' => 'required|string|max:1000', 'body' => 'required|string|max:50000']);
        $data = array_map('trim', $data);
        $data['body'] = FacilityRoomTerms::cleanHtml($data['body']);
        if (trim(html_entity_decode(strip_tags($data['body']), ENT_QUOTES | ENT_HTML5, 'UTF-8'), " \t\n\r\0\x0B\u{00a0}") === '') {
            $this->addError('body', 'Terms and conditions are required.'); return;
        }
        foreach ($data as $key => $value) if ($value === '') { $this->addError($key, 'This field is required.'); return; }
        $version = hash('sha256', json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        DB::transaction(function () use ($data, $version) {
            // Serialize publication, including the first version, without replacing historical text.
            DB::table('users')->orderBy('id')->lockForUpdate()->first();
            $current = FacilityRoomTerms::current();
            if ($current['version'] !== $this->loadedVersion) {
                throw \Illuminate\Validation\ValidationException::withMessages(['body' => 'The terms changed while you were editing. Reload this page before saving.']);
            }
            if (($current['format'] ?? 'text') === 'html' && $current['title'] === $data['title'] && $current['subtitle'] === $data['subtitle'] && $current['body'] === $data['body']) return;
            // The same content can be restored later; each publication keeps its own chronological record.
            $version = hash('sha256', $version.'|'.\Illuminate\Support\Str::uuid());
            DB::table('facility_room_terms_versions')->insert($data + ['format' => 'html', 'version' => $version, 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);
        });
        $this->loadedVersion = FacilityRoomTerms::version();
        $this->body = $data['body'];
        $this->dispatch('room-terms-normalized', html: $this->body);
        $this->saved = true;
    }

    public function preview(): void
    {
        abort_unless(auth()->user()?->hasRole('facility.admin'), 403);
        $this->validate(['title' => 'required|string|max:255', 'subtitle' => 'required|string|max:1000', 'body' => 'required|string|max:50000']);
        $this->previewHtml = FacilityRoomTerms::cleanHtml($this->body);
        $this->showPreview = true;
    }

    public function render()
    {
        return view('livewire.resources.room-terms-configuration');
    }
}
