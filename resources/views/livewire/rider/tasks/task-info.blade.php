<form wire:submit="updateDetails" class="surface grid min-w-0 gap-5 p-5">
<div><h2 class="text-lg font-semibold">2. Task info</h2>@if(!$editable)<p role="status" class="mt-3 rounded-xl bg-brand-soft p-3 text-sm">{{ $canEditSubmission ? 'This task is submitted. Press Edit submitted task above to change it.' : (in_array($task->work_status,['submitted','completed','cancelled']) ? 'This task is read-only.' : 'Start this task before editing.') }}</p>@endif</div>
@foreach($fileDetails as $section=>$rows)
<details class="border-t border-ink-100 pt-3" wire:key="file-{{ $loop->index }}" open wire:ignore.self>
<summary class="min-h-11 cursor-pointer text-sm font-semibold">{{ $section }}</summary>
<dl class="mt-2 grid gap-3 text-sm sm:grid-cols-2">@foreach($rows as $label=>$value)<div class="min-w-0"><dt class="text-xs text-ink-500">{{ $label }}</dt><dd class="mt-1 whitespace-pre-line break-words font-medium">{{ $value !== '' ? $value : '—' }}</dd></div>@endforeach</dl>
</details>
@endforeach
<div class="grid min-w-0 gap-4 border-t border-ink-100 pt-4"><h3 class="text-sm font-semibold">Visit findings</h3>
<div class="grid min-w-0 gap-4 sm:grid-cols-2">
@foreach($fields as $key=>$field)
@continue($key==='paid_amount' && ($details['dr_code'] ?? '')!=='DR01')
@continue($key==='follow_up_due' && ($details['dr_code'] ?? '')!=='DR02')
<div @class(['min-w-0', 'sm:col-span-2'=>$field['type']==='textarea' || $key==='dr_code']) wire:key="field-{{ $key }}" @if($key==='dr_code') x-data x-on:change="$wire.$refresh()" @endif>
@if($field['type']==='select')
<x-select :name="'details.'.$key" :label="$field['label']" wire:model="details.{{ $key }}" :disabled="!$editable"><option value="">Select option</option>@foreach($options[$key] as $value=>$label)<option value="{{ $value }}">{{ $label }}</option>@endforeach</x-select>
@elseif($field['type']==='textarea')
<x-textarea :name="'details.'.$key" :label="$field['label']" wire:model="details.{{ $key }}" rows="3" maxlength="5000" :disabled="!$editable" />
@else
<x-input :name="'details.'.$key" :label="$field['label']" :type="['date'=>'date','datetime'=>'datetime-local','email'=>'email','tel'=>'tel'][$field['type']] ?? 'text'" wire:model="details.{{ $key }}" :inputmode="['number'=>'numeric','money'=>'decimal'][$field['type']] ?? null" maxlength="255" :disabled="!$editable" class="min-w-0 max-w-full" :help="$key==='paid_amount' ? 'Also upload a Payment Evidence photo. An Admin verifies the payment.' : null" />
@endif
</div>
@endforeach
</div></div>
<x-button type="submit" :disabled="!$editable" wire:loading.attr="disabled" class="w-full">Update</x-button>
<p wire:loading wire:target="updateDetails" role="status" class="text-sm">Updating…</p>
</form>
