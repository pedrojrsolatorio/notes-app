@props([
    'note',
    'editable' => false,
    'attempt' => 0,
    'attachment' => null,
    'errors' => null,
])

<div class="mt-6 border-t border-zinc-200 pt-4">
    <h3 class="mb-3 text-sm font-semibold text-zinc-800 dark:text-zinc-100">
        {{ __('Attachments') }}
    </h3>

    @if ($editable || $note->attachments->isNotEmpty())
        <div class="mb-4 overflow-hidden rounded-lg border border-zinc-200">
            @forelse ($note->attachments as $noteAttachment)
                <div wire:key="attachment-{{ $noteAttachment->id }}" class="flex flex-wrap items-center justify-between gap-3 p-3 {{ !$loop->last ? 'border-b border-zinc-200' : '' }}">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-medium">{{ $noteAttachment->original_name }}</p>
                        <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ number_format($noteAttachment->file_size / 1024, 1) }} KB</p>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
                        <a href="{{ route('note-attachments.download', $noteAttachment) }}"
                            aria-label="{{ __('Download :name', ['name' => $noteAttachment->original_name]) }}"
                            @if (! $editable) data-test="view-attachment-download" @endif
                            class="inline-flex min-h-11 items-center rounded-lg border px-3 py-1 text-sm font-medium">
                            {{ __('Download') }}
                        </a>

                        @if ($editable)
                            <button type="button" wire:click="deleteAttachment({{ $noteAttachment->id }})"
                                wire:confirm="{{ __('Delete this attachment?') }}"
                                aria-label="{{ __('Delete :name', ['name' => $noteAttachment->original_name]) }}"
                                class="min-h-11 rounded-lg border border-red-200 px-3 py-1 text-sm font-medium text-red-600">
                                {{ __('Delete') }}
                            </button>
                        @endif
                    </div>
                </div>
            @empty
                <p class="p-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('No attachments yet.') }}</p>
            @endforelse
        </div>
    @endif

    @if ($editable)
        <form wire:submit="uploadAttachment" class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1">
                <label for="note-attachment" class="mb-1 block text-sm font-medium">{{ __('Attachment') }}</label>
                <input id="note-attachment" type="file" wire:model="attachment"
                    x-on:cancel="$wire.removeUpload('attachment', @js($attachment?->getFilename()))"
                    accept=".pdf,.doc,.docx,.txt,.rtf,.odt,.xls,.xlsx,.ppt,.pptx,.csv,.jpg,.jpeg,.png"
                    aria-describedby="attachment-help attachment-error"
                    aria-invalid="{{ $errors->has('attachment') ? 'true' : 'false' }}"
                    class="block min-h-11 max-w-full text-sm text-zinc-600 dark:text-zinc-300" />
                <p id="attachment-help" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ __('PDF, Word, text, spreadsheet, presentation, or image up to 10 MB.') }}
                </p>
            </div>

            <button type="submit" wire:loading.attr="disabled"
                wire:target="uploadAttachment, attachment"
                class="min-h-11 rounded-lg bg-black px-4 py-2 text-sm font-medium text-white disabled:opacity-50">
                {{ __('Upload file') }}
            </button>
        </form>

        <p wire:loading wire:target="attachment" aria-hidden="true" class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
            {{ __('Uploading file to the server...') }}
        </p>

        @error('attachment')
            <p id="attachment-error" wire:key="attachment-validation-{{ $attempt }}"
                role="alert"
                class="mt-2 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    @endif
</div>
