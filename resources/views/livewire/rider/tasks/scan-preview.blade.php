@if(isset($scanResults[$index]))
@php($scan = $scanResults[$index])
<div class="grid gap-3 border-t border-ink-200 pt-3">
<p role="status" class="text-sm">{{ match($scan['status']) { 'unavailable' => 'Scanner unavailable. Enter the number manually.', 'unreadable' => 'No readable number detected. Retake the photo or enter it manually.', default => 'Review the detected number carefully, including 0/O and 1/I.' } }}</p>
@if(count($scan['candidates'])>1)<p class="break-words text-xs text-ink-500">Possible numbers: {{ implode(' · ', $scan['candidates']) }}</p>@endif
<p class="break-words text-sm">Imported {{ $scan['kind'] }}: <strong>{{ $task->importedDetails()[$scan['kind'].'_number'] ?? 'Not supplied' }}</strong></p>
<label class="field-label grid gap-2" for="scan-value-{{ $index }}">{{ ucfirst($scan['kind']) }} number<input id="scan-value-{{ $index }}" type="text" class="field" wire:model.live.debounce.300ms="scanValues.{{ $index }}" maxlength="100" autocomplete="off" spellcheck="false" /></label>
@error('scanValues.'.$index)<p role="alert" class="text-sm text-red-700">{{ $message }}</p>@enderror
@if(filled($task->importedDetails()[$scan['kind'].'_number'] ?? null) && ($scanValues[$index] ?? '') !== (string)$task->importedDetails()[$scan['kind'].'_number'])<p role="status" class="text-sm text-amber-700 dark:text-amber-300">This number differs from the Excel import. The original stays unchanged; Admin review will be required.</p>@endif
@if(isset($confirmedScans[$index]))<p role="status" class="text-sm font-semibold">Number confirmed · ready to upload</p>@else<x-button type="button" variant="secondary" wire:click="confirmScan({{ $index }})" wire:loading.attr="disabled">Confirm number</x-button>@endif
<button type="button" class="min-h-11 text-sm underline" x-on:click="$wire.discardPhoto({{ $index }}); document.querySelector('[aria-label=&quot;Take photo (or choose a file)&quot;]').click()">Retake photo</button>
</div>
@endif
