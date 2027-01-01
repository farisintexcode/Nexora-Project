@php($storageReady = \App\Actions\Tasks\TaskProof::storageReady())
<div class="surface grid min-w-0 gap-5 p-5" @if($review['documents']->contains('scan_status', 'pending')) wire:poll.10s @endif>
<div><h2 class="text-lg font-semibold">1. Upload photo</h2><p class="mt-2 text-xs leading-5 text-ink-500">Choose the image type, then take a photo or pick one from your gallery. JPEG, PNG or WebP, up to 10 MB each and 10 photos in total. A red reference and time stamp is added to every photo.</p></div>
@if(!$storageReady)<p role="status" class="rounded-xl bg-brand-soft p-3 text-sm">Private storage is not configured. Uploads are unavailable; no proof has been accepted.</p>@endif
<form wire:submit="uploadProof" class="grid min-w-0 gap-4" x-data="{ uploading: false, done: false, progress: 0, hideTimer: null }" x-on:livewire-upload-start="clearTimeout(hideTimer); progress = 0; done = false; uploading = true" x-on:livewire-upload-progress="progress = Math.min(90, Math.round($event.detail.progress * 0.9))" x-on:livewire-upload-finish="progress = 100; done = true; hideTimer = setTimeout(() => { uploading = false; done = false; progress = 0 }, 1200)" x-on:livewire-upload-error="uploading = false; done = false; progress = 0" x-on:livewire-upload-cancel="uploading = false; done = false; progress = 0">
<x-select name="category" label="Image type" wire:model.live="category" required :disabled="!$editable"><option value="">Select image type</option>@foreach($imageTypes as $type)<option value="{{ $type->code }}">{{ $type->label }}</option>@endforeach</x-select>
@php($canChoose = $editable && $storageReady && $category !== '')
<div x-data="{ open: false }" class="grid gap-3" @keydown.escape.window="open = false">
<x-button type="button" variant="secondary" x-on:click="open = !open" x-bind:aria-expanded="open" :disabled="!$canChoose">Upload photo</x-button>
<div x-cloak x-show="open" x-transition @click.outside="open = false" class="surface grid gap-3 p-4 sm:grid-cols-2">
<button type="button" class="btn btn-secondary" x-on:click="$refs.camera.click(); open = false">Camera</button>
<button type="button" class="btn btn-secondary" x-on:click="$refs.gallery.click(); open = false">Gallery</button>
</div>
<input x-ref="gallery" aria-label="Choose photos from gallery" type="file" wire:model="photos" multiple accept="image/jpeg,image/png,image/webp" class="sr-only" tabindex="-1" @disabled(!$canChoose) />
<input x-ref="camera" aria-label="Take photo (or choose a file)" type="file" wire:model="camera" accept="image/jpeg,image/png,image/webp" capture="environment" class="sr-only" tabindex="-1" @disabled(!$canChoose) />
</div>
<x-upload-progress label="Uploading selected photos…" />
@if(count($photos))
<div class="rider-proof-grid">@foreach($photos as $index=>$photo)<div class="grid content-start gap-3 rounded-xl border border-ink-200 p-3" wire:key="selected-{{ $index }}">@if($photo->isPreviewable()&&in_array($photo->getMimeType(),['image/jpeg','image/png','image/webp']))<img src="{{ $photo->temporaryUrl() }}" alt="Selected photo preview" class="rider-proof-image" />@endif<div class="flex items-center justify-between gap-3"><span class="truncate text-sm">{{ $photo->getClientOriginalName() }}</span><button type="button" wire:click="discardPhoto({{ $index }})" class="min-h-11 text-sm underline">Remove</button></div>@include('livewire.rider.tasks.scan-preview')</div>@endforeach</div>
<x-button type="submit" :disabled="!$canChoose" wire:loading.attr="disabled" x-bind:disabled="uploading && !done">Save photo</x-button>
@endif
<p wire:loading.flex wire:target="uploadProof" role="status" class="items-center gap-2 text-sm"><span class="upload-spinner" aria-hidden="true"></span>Saving photo…</p>
</form>
<div class="rider-proof-grid">@forelse($review['documents'] as $document)<article class="grid content-start gap-3 rounded-xl border border-ink-200 p-3" wire:key="proof-{{ $document->public_id }}"><div class="flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-semibold">{{ $imageLabels[$document->image_category_code] ?? $document->image_category_code }}</span>@if($document->scan_status!=='skipped')<x-badge :tone="$document->isCleared()?'success':($document->scan_status==='rejected'?'danger':'warning')">{{ ucfirst($document->scan_status) }}</x-badge>@endif</div>
@if($document->isCleared())<a href="{{ route('proof.show',$document) }}" target="_blank" rel="noopener" class="grid gap-2 text-xs underline"><img src="{{ route('proof.show',$document) }}" alt="{{ $document->caption_ciphertext?:($imageLabels[$document->image_category_code] ?? 'Task').' photo' }}" class="rider-proof-image" loading="lazy" />View image</a>@else<p class="text-xs text-ink-500">{{ $document->scan_status==='pending'?'Waiting for the media scan worker.':($document->scan_status==='error'?'Scanner/storage unavailable. Retry when restored.':'Image rejected. Remove it and choose a safe replacement.') }}</p>@endif
<p class="break-all text-xs text-ink-500">Photo reference: {{ $document->proofReference() }}</p>
@if($canRemovePhotos)<div class="flex flex-wrap gap-2">@if($document->scan_status==='error')<x-button variant="secondary" type="button" wire:click="retryScan('{{ $document->public_id }}')" wire:loading.attr="disabled">Retry scan</x-button>@endif<x-confirm-action variant="secondary" label="Remove photo" title="Remove this photo?" message="It will not be part of your next submission. Earlier submissions keep their photos." :action="'removeProof(\''.$document->public_id.'\')'" confirm-label="Remove photo" /></div>@endif
</article>@empty<p class="text-sm text-ink-500">No photo uploaded yet.</p>@endforelse</div>
@foreach($review['snapshot']['identifiers'] as $identifier)
<p class="rounded-xl bg-ink-50 p-3 text-sm">Confirmed {{ $identifier['kind'] }} number: <strong>{{ $identifier['value'] }}</strong>@if($identifier['mismatch']) · Differs from import; Admin review required.@endif</p>
@endforeach
</div>
