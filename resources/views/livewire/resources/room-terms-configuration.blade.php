<div class="max-w-4xl space-y-5">
    <h1 class="text-2xl font-semibold">Room-use terms</h1>
    @if($saved)<p role="status" class="rounded-lg bg-green-50 p-3 text-green-800">Terms saved. The booking modal and terms page are updated.</p>@endif
    <form wire:submit="save" class="space-y-5">
        <flux:input label="Title" wire:model="title" maxlength="255" required />
        <flux:textarea label="Subtext" wire:model="subtitle" maxlength="1000" rows="2" required />
        <div>
            <label id="terms-editor-label" class="block text-sm font-medium mb-2">Terms and conditions</label>
            <div wire:ignore class="rounded-lg border border-zinc-300 dark:border-zinc-600 overflow-hidden" x-data="{
                command(name, value = null) { this.$refs.editor.focus(); document.execCommand(name, false, value); this.sync(); },
                sync() { this.$wire.set('body', this.$refs.editor.innerHTML, false); }
            }" x-init="$refs.editor.innerHTML = @js($body)" x-on:room-terms-normalized.window="$refs.editor.innerHTML = $event.detail.html">
                <div role="toolbar" aria-label="Text formatting" class="flex flex-wrap gap-2 border-b border-zinc-200 bg-zinc-50 dark:bg-zinc-800 p-2">
                    <select aria-label="Paragraph style" class="rounded border p-1 text-sm dark:bg-zinc-900" x-on:change="command('formatBlock', $event.target.value)">
                        <option value="p">Paragraph</option><option value="h2">Heading 1</option><option value="h3">Heading 2</option>
                    </select>
                    @foreach(['bold'=>'Bold','italic'=>'Italic','underline'=>'Underline','insertUnorderedList'=>'Bullet list','insertOrderedList'=>'Numbered list','undo'=>'Undo','redo'=>'Redo'] as $command => $label)
                        <button type="button" class="rounded border border-zinc-300 px-2 py-1 text-sm hover:bg-zinc-200 dark:hover:bg-zinc-700" x-on:mousedown.prevent x-on:click="command('{{ $command }}')">{{ $label }}</button>
                    @endforeach
                </div>
                <div x-ref="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="terms-editor-label" class="room-terms-content p-4 outline-none focus:ring-2 focus:ring-blue-500 overflow-y-auto" style="min-height:360px;max-height:60vh" x-on:input="sync()" x-on:paste.prevent="document.execCommand('insertText', false, $event.clipboardData.getData('text/plain')); sync()"></div>
            </div>
            @error('body')<p role="alert" class="mt-2 text-sm text-red-600">{{ $message }}</p>@enderror
        </div>
        <p class="text-sm text-zinc-500">Saving publishes immediately. Previously accepted versions are retained.</p>
        <div class="flex flex-wrap gap-3">
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">Save terms</flux:button>
            <flux:button type="button" wire:click="preview">Preview</flux:button>
        </div>
    </form>
    <flux:modal name="room-terms-preview" wire:model="showPreview" class="booking-terms-modal">
        <div class="space-y-4">
            <h2 class="text-xl font-semibold">{{ $title }}</h2>
            <p class="text-sm text-zinc-500">{{ $subtitle }}</p>
            <div class="overflow-y-auto rounded-lg border border-zinc-200 p-4" style="height:45vh;max-height:420px"><div class="room-terms-content">{!! $previewHtml !!}</div></div>
            <flux:modal.close><flux:button>Close preview</flux:button></flux:modal.close>
        </div>
    </flux:modal>
</div>
