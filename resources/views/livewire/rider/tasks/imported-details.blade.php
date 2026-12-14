<dl class="grid gap-3 text-sm sm:grid-cols-2">
@foreach(['meter_number'=>'Imported meter number','permit_number'=>'Imported permit number','building'=>'Building','postcode'=>'Postcode','state_code'=>'State','phone'=>'Imported phone','email'=>'Imported email'] as $field=>$label)
@if(filled($task->importedDetails()[$field] ?? null))<div><dt class="text-xs text-ink-500">{{ $label }}</dt><dd class="mt-1 break-words font-medium">{{ $task->importedDetails()[$field] }}</dd></div>@endif
@endforeach
@foreach($task->customDetails() as $column=>$value)
@if(filled($value))<div><dt class="text-xs text-ink-500">{{ $column }}</dt><dd class="mt-1 break-words font-medium">{{ $value }}</dd></div>@endif
@endforeach
</dl>
@foreach($review['snapshot']['identifiers'] ?? [] as $identifier)
<p class="rounded-xl bg-ink-50 p-3 text-sm">Confirmed {{ $identifier['kind'] }} number: <strong>{{ $identifier['value'] }}</strong>@if($identifier['mismatch']) · Differs from import; Admin review required.@endif</p>
@endforeach
