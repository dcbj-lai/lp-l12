<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FacilityRequesterRevision extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['before' => 'array', 'after' => 'array'];

    public function changes(): array
    {
        $labels = ['requester_name' => 'Name', 'title' => 'Event name', 'start_datetime' => 'Start',
            'end_datetime' => 'End', 'number_of_pax' => 'Number of pax', 'setup_arrangement' => 'Setup arrangement',
            'contact_number' => 'Contact number', 'notes' => 'Notes', 'consumables' => 'Consumables',
            'room_ids' => 'Rooms', 'equipment_quantities' => 'Equipment', 'floor_plan_path' => 'Floor plan', 'gate_pass_path' => 'Gate pass'];
        $changes = [];
        foreach ($labels as $field => $label) {
            if (($this->before[$field] ?? null) != ($this->after[$field] ?? null)) {
                $changes[$label] = [$this->display($field, $this->before[$field] ?? null), $this->display($field, $this->after[$field] ?? null)];
            }
        }
        return $changes;
    }

    private function display(string $field, mixed $value): string
    {
        if ($field === 'room_ids') return Resource::whereIn('id', $value ?? [])->pluck('name')->join(', ') ?: 'None';
        if ($field === 'equipment_quantities') {
            $names = Resource::whereIn('id', array_keys($value ?? []))->pluck('name', 'id');
            return collect($value)->map(fn ($qty, $id) => ($names[$id] ?? 'Equipment #'.$id).' × '.$qty)->join(', ') ?: 'None';
        }
        if (in_array($field, ['floor_plan_path', 'gate_pass_path'])) return $value ? basename($value) : 'None';
        if (in_array($field, ['start_datetime', 'end_datetime']) && $value) return \Carbon\Carbon::parse($value, 'Asia/Manila')->format('M j, Y g:i A');
        return (string) ($value ?? '—');
    }
}
