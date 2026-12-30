<section class="surface grid gap-4 p-6" aria-labelledby="fill-sheet-heading">
    <div><h2 id="fill-sheet-heading" class="text-lg font-semibold">Fill in many rows with Excel</h2><p class="mt-2 max-w-3xl field-help">Download the sheet: it has the ID and only your added columns ({{ implode(', ', array_keys($addedColumns)) }}), one line per row. Fill it in and upload it back here. Values are matched by ID, and a cell left blank makes that value blank. For a few rows, use Edit in Row preview instead.</p></div>
    <div><x-button type="button" variant="secondary" wire:click="downloadFillSheet" wire:loading.attr="disabled" wire:target="downloadFillSheet"><x-icon name="download" class="size-4" />Download fill-in sheet</x-button></div>
    <form wire:submit="uploadFillSheet" class="grid gap-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
        <x-input name="fillSheet" label="Filled-in sheet" type="file" wire:model="fillSheet" accept=".xlsx,.xls" />
        <x-button type="submit" wire:loading.attr="disabled" wire:target="fillSheet,uploadFillSheet"><x-icon name="upload" class="size-4" />Upload fill-in sheet</x-button>
    </form>
</section>
