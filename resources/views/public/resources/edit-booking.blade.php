<x-layouts.facilities title="Revise your reservation" subtitle="Update this event date and submit it for approval again.">
    <a class="facility-back" href="{{ route('facilities.requester.show', $token) }}">← Back to reservation</a>
    <div class="facility-alert"><x-facilities.icon name="alert" /><div><strong>Revisions are not guaranteed.</strong><p>Changes are subject to availability and approval. Submitting replaces your current request and returns the entire booking to For Approval. Any previous approval and confirmed allocation will be released.</p><p>Revisions close {{ $booking->start_datetime->copy()->subHours(72)->format('M j, Y g:i A') }}, 3 days before this event.</p></div></div>
    @if($booking->soa_path || $booking->paid_at)<p class="facility-tip">Existing SOAs and payment records will remain. Facilities will review any billing adjustments separately.</p>@endif
    @if($booking->recurrence_series_id)<p class="facility-tip">This revision applies to this event date only. Other dates in the recurring series will not change.</p>@endif
    <form id="requester-revision-form" method="post" enctype="multipart/form-data" action="{{ route('facilities.requester.update', $token) }}" class="facility-stack">
        @csrf
        <input type="hidden" name="version" value="{{ old('version', $version) }}">
        <section class="facility-card">
            <h2>Request details</h2>
            <div class="facility-grid">
                <div class="facility-field"><label for="revision-name">Name</label><input id="revision-name" name="requester_name" value="{{ old('requester_name', $booking->requester_name) }}" required maxlength="255" autocomplete="name"></div>
                <div class="facility-field"><label>Your email</label><p>{{ $booking->requester_email }}</p></div>
                <div class="facility-field"><label for="revision-title">Event name</label><input id="revision-title" name="title" value="{{ old('title', $booking->title) }}" required maxlength="255"></div>
                <div class="facility-field"><label for="revision-pax">Number of pax</label><input id="revision-pax" name="number_of_pax" type="number" min="1" value="{{ old('number_of_pax', $booking->number_of_pax) }}" required></div>
                <div class="facility-field"><label for="revision-contact">Contact number</label><input id="revision-contact" name="contact_number" type="tel" value="{{ old('contact_number', $booking->contact_number) }}" required maxlength="50"></div>
                <div class="facility-field"><label for="revision-setup">Setup arrangement</label><select id="revision-setup" name="setup_arrangement" required>
                    <option value="">Select an arrangement</option>
                    @foreach(['Workshop','Theater','Classroom','Boardroom','External (c/o organizer)'] as $setup)<option value="{{ $setup }}" @selected(old('setup_arrangement', $booking->setup_arrangement) === $setup)>{{ $setup }}</option>@endforeach
                </select></div>
            </div>
        </section>
        <section class="facility-card">
            <h2>Schedule</h2>
            <div class="facility-grid">
                <div class="facility-field"><label for="revision-date">Event date</label><input id="revision-date" name="event_date" type="date" value="{{ old('event_date', $booking->start_datetime->format('Y-m-d')) }}" required></div>
                <div class="facility-field"><label for="revision-start">Start time</label><input id="revision-start" name="start_time" type="time" value="{{ old('start_time', $booking->start_datetime->format('H:i')) }}" required></div>
                <div class="facility-field"><label for="revision-end">End time</label><input id="revision-end" name="end_time" type="time" value="{{ old('end_time', $booking->end_datetime->format('H:i')) }}" required></div>
            </div>
            <p class="facility-small facility-muted">Requests with conflicts can be submitted, but cannot be approved until conflicts are resolved.</p>
        </section>
        <section class="facility-card">
            <h2>Rooms and equipment</h2>
            <div class="facility-field"><label for="revision-room-picker">Rooms</label><div id="revision-rooms" class="facility-stack"></div>
                <div class="flex flex-wrap gap-2"><select id="revision-room-picker"><option value="">Select room...</option>
                    @foreach($rooms->groupBy(fn($room) => $room->floorLabel()) as $floor => $floorRooms)<optgroup label="{{ $floor }}">@foreach($floorRooms as $room)<option value="{{ $room->id }}">{{ $room->name }}</option>@endforeach</optgroup>@endforeach
                </select><button type="button" id="revision-add-room" class="facility-button facility-button--outline">Add room</button></div>
            </div>
            <div class="facility-field"><label for="revision-equipment-picker">Equipment</label><div id="revision-equipment" class="facility-stack"></div>
                <div class="flex flex-wrap gap-2"><select id="revision-equipment-picker"><option value="">Select equipment...</option>@foreach($equipment as $item)<option value="{{ $item->id }}" data-total="{{ $item->total_quantity }}">{{ $item->name }}</option>@endforeach</select>
                <select id="revision-equipment-quantity" aria-label="Equipment quantity"><option value="">Quantity</option></select>
                <button type="button" id="revision-add-equipment" class="facility-button facility-button--outline">Add equipment</button></div>
            </div>
            <div class="facility-field"><label for="revision-consumables">Disposables and consumables</label><textarea id="revision-consumables" name="consumables" maxlength="2000">{{ old('consumables', $booking->consumables) }}</textarea><p class="facility-small facility-muted">To be provided by or charged to the organizer.</p></div>
            <div class="facility-field"><label for="revision-notes">Notes / instructions</label><textarea id="revision-notes" name="notes" maxlength="500">{{ old('notes', $booking->notes) }}</textarea></div>
        </section>
        <section class="facility-card">
            <h2>Attachments</h2>
            <div class="facility-field"><label for="revision-floor">Floor plan{{ $booking->floor_plan_path ? ' (replace optional)' : '' }}</label><input id="revision-floor" name="floor_plan" type="file" accept=".pdf,.jpg,.jpeg,.png" @required(!$booking->floor_plan_path)><p class="facility-small facility-muted">PDF or image, maximum 10 MB. {{ $booking->floor_plan_path ? 'Keep the current floor plan by leaving this empty.' : 'A floor plan is required.' }}</p></div>
            <div class="facility-field"><label for="revision-gate">Gate pass (replace optional)</label><input id="revision-gate" name="gate_pass" type="file" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png"><p class="facility-small facility-muted">Maximum 10 MB. Leave empty to keep any current gate pass.</p></div>
        </section>
        <section class="facility-card">
            <div class="facility-field"><label for="revision-reason">Reason for revision</label><textarea id="revision-reason" name="revision_reason" maxlength="2000" required>{{ old('revision_reason') }}</textarea></div>
            <label class="facility-check"><input type="checkbox" name="confirm_revision" value="1" required><span>I understand that revisions are not guaranteed and this booking requires approval again. Any previous approval and confirmed allocation will be released.</span></label>
            <button type="submit" class="facility-button facility-button--success">Submit revision for approval</button>
        </section>
    </form>
    <script>
        (() => {
            const roomCatalog = @json($rooms->mapWithKeys(fn($r) => [$r->id => $r->name]));
            const equipmentCatalog = @json($equipment->mapWithKeys(fn($r) => [$r->id => ['name'=>$r->name, 'total'=>(int)$r->total_quantity]]));
            const rooms = new Set(@json(array_map('strval', old('room_ids', $snapshot['room_ids']))));
            const equipment = @json(old('equipment_quantities', $snapshot['equipment_quantities']));
            const selectedEquipment = Object.assign({}, equipment);
            const roomPicker = document.getElementById('revision-room-picker');
            const equipmentPicker = document.getElementById('revision-equipment-picker');
            const quantityPicker = document.getElementById('revision-equipment-quantity');
            const makeRemove = (label, action) => { const button = document.createElement('button'); button.type='button'; button.textContent='×'; button.className='facility-button facility-button--quiet'; button.setAttribute('aria-label', label); button.onclick=action; return button; };
            const render = () => {
                const roomList = document.getElementById('revision-rooms'); roomList.replaceChildren();
                rooms.forEach(id => { const row=document.createElement('div'); row.className='flex items-center gap-2'; const text=document.createElement('span'); text.textContent=roomCatalog[id] || 'Room #'+id; const input=document.createElement('input'); input.type='hidden'; input.name='room_ids[]'; input.value=id; row.append(text,input,makeRemove('Remove '+text.textContent,()=>{rooms.delete(id);render();})); roomList.append(row); });
                for(const option of roomPicker.options) if(option.value) option.disabled=rooms.has(option.value);
                const equipmentList=document.getElementById('revision-equipment'); equipmentList.replaceChildren();
                for(const [id, qty] of Object.entries(selectedEquipment)) { const item=equipmentCatalog[id]; const row=document.createElement('div'); row.className='flex items-center gap-2'; const text=document.createElement('span'); text.textContent=item?.name || 'Equipment #'+id; const input=document.createElement('input'); input.type='number'; input.min='1'; input.max=item?.total || qty; input.name='equipment_quantities['+id+']'; input.value=qty; input.setAttribute('aria-label',text.textContent+' quantity'); input.style.width='5rem'; input.onchange=()=>selectedEquipment[id]=input.value; const total=document.createElement('span'); total.textContent='/ '+(item?.total || qty); row.append(text,input,total,makeRemove('Remove '+text.textContent,()=>{delete selectedEquipment[id];render();})); equipmentList.append(row); }
                for(const option of equipmentPicker.options) if(option.value) option.disabled=Object.hasOwn(selectedEquipment,option.value);
                document.getElementById('revision-add-room').disabled=!roomPicker.value || rooms.has(roomPicker.value);
                document.getElementById('revision-add-equipment').disabled=!equipmentPicker.value || Object.hasOwn(selectedEquipment,equipmentPicker.value) || !quantityPicker.value;
            };
            roomPicker.onchange=render;
            equipmentPicker.onchange=()=> { quantityPicker.replaceChildren(new Option('Quantity','')); const total=equipmentCatalog[equipmentPicker.value]?.total || 0; for(let qty=1;qty<=total;qty++) quantityPicker.add(new Option(qty,qty)); if(total) quantityPicker.value='1'; render(); };
            quantityPicker.onchange=render;
            document.getElementById('revision-add-room').onclick=()=>{if(roomPicker.value)rooms.add(roomPicker.value);roomPicker.value='';render();};
            document.getElementById('revision-add-equipment').onclick=()=>{if(equipmentPicker.value && quantityPicker.value)selectedEquipment[equipmentPicker.value]=Number(quantityPicker.value);equipmentPicker.value='';quantityPicker.replaceChildren(new Option('Quantity',''));render();};
            document.getElementById('requester-revision-form').addEventListener('wheel', event=>{if(event.target.matches('input[type=number]'))event.target.blur();}, {capture:true});
            render();
        })();
    </script>
</x-layouts.facilities>
