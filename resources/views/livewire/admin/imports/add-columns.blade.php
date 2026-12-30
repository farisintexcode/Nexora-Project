<section class="surface grid gap-5 p-6" aria-labelledby="missing-columns-heading">
    <div><h2 id="missing-columns-heading" class="text-lg font-semibold">Add New Column</h2><p class="mt-2 max-w-3xl field-help">Optional. Add a column only when you want it filled in for these tasks; a column you leave out stays empty. No data yet? Create the tasks first, then upload the values later from the Summary tab.</p></div>
    @if($canFill)
    <form wire:submit="addColumn" class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end">
        <div><x-input name="newColumn" label="Column to add" wire:model="newColumn" list="missing-column-options" autocomplete="off" maxlength="255" placeholder="Choose a column or type a new name" /><datalist id="missing-column-options">@foreach($missingColumns as $column)<option value="{{ $column }}"></option>@endforeach</datalist></div>
        <x-input name="newColumnValue" label="Value for every row (optional)" wire:model="newColumnValue" maxlength="5000" />
        <x-button type="submit" wire:loading.attr="disabled" wire:target="addColumn"><x-icon name="plus" class="size-4" />Add column</x-button>
    </form>
    @if($canManageColumns)<p class="field-help">A name that is not in the list becomes a new column for all tasks, shown to the Rider when filled in.</p>@endif
    @if($missingColumns !== [])
    <div class="grid gap-3"><p role="status" class="text-sm font-semibold">{{ count($missingColumns) }} {{ \Illuminate\Support\Str::plural('column', count($missingColumns)) }} not in this file</p>
    <ul class="grid max-h-80 gap-2 overflow-y-auto sm:grid-cols-2 xl:grid-cols-3">
        @foreach($missingColumns as $column)
        <li wire:key="missing-column-{{ $positions[$column] }}" class="flex items-center justify-between gap-3 rounded-xl border border-ink-200 px-3 py-2 text-sm"><span class="min-w-0 break-words">{{ $column }}@if(in_array($column, $customColumns, true))<span class="block text-xs text-ink-500">Custom column</span>@endif</span>
        <span class="flex shrink-0 items-center gap-2">@if($canManageColumns && in_array($column, $customColumns, true))<x-confirm-action label="Switch off {{ $column }}" variant="secondary" icon="trash" icon-only :title="'Switch off '.$column.'?'" message="This hides the column from every import, task, template and Rider. Its saved values are kept, and adding a column with the same name brings it back." action="switchOffColumn({{ $positions[$column] }})" confirm-label="Switch off" />@endif<x-button type="button" variant="secondary" wire:click="addMissing({{ $positions[$column] }})" wire:loading.attr="disabled">Add<span class="sr-only"> {{ $column }}</span></x-button></span></li>
        @endforeach
    </ul></div>
    @else<p role="status" class="text-sm">This file has every template column. Type a new name above to add another one.</p>@endif
    @endif
    @if($addedColumns !== [])
    <div class="overflow-x-auto"><table class="data-table"><thead><tr><th scope="col">Added column</th><th scope="col">Value for every row</th></tr></thead><tbody>
    @foreach($addedColumns as $column => $value)@php $position = $positions[$column]; @endphp
    <tr wire:key="added-column-{{ $position }}"><td class="font-semibold">{{ $column }}<p class="mt-1 text-xs font-normal text-ink-500">Entered in Nexora, not from the file</p></td>
    <td>@if($canFill)<div class="flex items-center gap-2"><input id="everyRowValues.{{ $position }}" type="text" class="field min-w-48 flex-1" aria-label="Value for every row of {{ $column }}" wire:model="everyRowValues.{{ $position }}" maxlength="5000" placeholder="Blank"><x-button type="button" class="shrink-0" wire:click="saveEveryRowValue({{ $position }})" wire:loading.attr="disabled"><x-icon name="check" class="size-4" />Save</x-button><x-confirm-action label="Remove {{ $column }}" variant="danger" icon="trash" icon-only class="shrink-0" :title="'Remove '.$column.'?'" message="This removes the column from this import and every value filled in for it. The Excel file is not changed." action="removeColumn({{ $position }})" confirm-label="Remove column" /></div>@error('everyRowValues.'.$position)<p class="mt-2 text-sm text-red-700">{{ $message }}</p>@enderror @else{{ $value !== '' ? $value : '—' }}@endif</td></tr>
    @endforeach
    </tbody></table></div>
    <p class="field-help">Rows with their own value, typed in Row preview or uploaded in the fill-in sheet, keep it when the value for every row changes.</p>
    @endif
</section>
