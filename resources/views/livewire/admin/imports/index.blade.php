<section class="grid gap-6" @unless($file) wire:poll.20s @endunless>
    <x-feedback />
    <x-page-header title="Excel imports" eyebrow="Controlled data intake" description="Upload an Excel file to an assignment, then check its columns and preview its rows before the tasks are created."/>
    <div class="surface grid gap-6 p-5 sm:p-7">
        <div class="flex items-start gap-4"><span class="grid size-12 shrink-0 place-items-center rounded-2xl bg-brand-soft"><x-icon name="upload" /></span><div><h2 class="text-lg font-semibold">Start a workbook import</h2></div></div>
        @can('imports.map')
        <form wire:submit="uploadWorkbook" class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            <x-select name="data.assignment_batch_id" label="Assignment" wire:model.live="data.assignment_batch_id" required><option value="">Choose an assignment</option>@foreach($assignments as $assignment)<option value="{{ $assignment->id }}">{{ $assignment->assignment_code }} - {{ $assignment->name }}</option>@endforeach</x-select>
            <x-input name="assignment_type" label="Type" :value="$selectedAssignment?->type?->label ?? $selectedAssignment?->type_code" readonly tabindex="-1" />
            <x-input name="assignment_date" label="Date" :value="$selectedAssignment ? $selectedAssignment->start_date->format('d M Y').' - '.$selectedAssignment->due_date->format('d M Y') : null" readonly tabindex="-1" />
            <div class="md:col-span-2 xl:col-span-3 rounded-2xl border border-dashed border-ink-200 bg-ink-50 p-6"><x-input name="file" label="Excel workbook" type="file" wire:model="file" accept=".xlsx,.xls" :disabled="!$storageReady" required /><p class="mt-3 text-xs leading-6 text-ink-500">XLSX or XLS · up to {{ number_format(config('imports.max_kilobytes') / 1024) }} MiB · {{ number_format(config('imports.max_rows')) }} data rows · {{ config('imports.max_columns') }} columns. Macros, formulas, external links and password-protected files are rejected. Store identifiers as text to preserve leading zeros.</p><p wire:loading wire:target="file" role="status" class="mt-2 text-sm">Uploading workbook…</p></div>
            <div class="flex flex-wrap items-center gap-4 md:col-span-2 xl:col-span-3"><x-button type="submit" :disabled="!$storageReady" wire:loading.attr="disabled" wire:target="file,uploadWorkbook"><x-icon name="upload" class="size-4" />Upload</x-button><x-button type="button" variant="secondary" wire:click="downloadTemplate" wire:loading.attr="disabled" wire:target="downloadTemplate"><x-icon name="upload" class="size-4 rotate-180" />Download Excel template</x-button><p class="max-w-xl text-xs leading-6 text-ink-500">You will check the columns and rows before any tasks are created.</p></div>
        </form>
        @else<p class="text-sm text-ink-500">Your access allows viewing import history. Mapping permission is required to upload workbooks.</p>@endcan
        <div class="field-help border-t border-ink-200 pt-4"><p class="font-semibold">Note:</p><ol class="mt-2 grid list-decimal gap-1 pl-5"><li>Only the ID column is required. Every other column is optional and kept with the task as it was imported.</li><li>ID must end in a number that is unique within the assignment. FG001 is read as 1. During review, ID is always the task ID and cannot be changed.</li><li>Put the column headers in row 1 of the first sheet. Headers that match the IWK names are detected automatically, and you can change any other match during review.</li><li>bill no becomes the account and customer reference, Owner1 the customer name, Prop Addr1 to Prop Addr5 the address, New SAN the meter number, Total Payable Amount the outstanding balance and IWK's Special Instruction the task instructions.</li><li>Each account can have one open task per assignment.</li><li>Tasks use the type and dates of the selected assignment.</li></ol></div>
    </div>
    @if($canManageColumns)
    <section class="surface grid gap-5 p-5 sm:p-7" aria-labelledby="custom-columns-heading">
        <div><h2 id="custom-columns-heading" class="text-lg font-semibold">Custom columns</h2><p class="mt-2 max-w-3xl field-help">Customer data columns beyond the IWK layout. They are added to the Excel template, can be filled during review or later with a sheet on an import's Summary tab, can be edited on Edit task, and are shown to the Rider with the task. A name cannot be changed once created; switch a column off to hide it without losing its saved values.</p></div>
        <form wire:submit="addCustomColumn" class="grid gap-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-end">
            <x-input name="customColumnName" label="New column name" wire:model="customColumnName" maxlength="100" placeholder="For example Zone" />
            <x-button type="submit" wire:loading.attr="disabled" wire:target="addCustomColumn"><x-icon name="plus" class="size-4" />Add custom column</x-button>
        </form>
        @if($customColumns->isNotEmpty())
        <ul class="divide-y divide-ink-200 border-y border-ink-200">
            @foreach($customColumns as $customColumn)
            <li wire:key="custom-column-{{ $customColumn->public_id }}" class="flex flex-wrap items-center justify-between gap-3 py-3"><div class="flex items-center gap-3"><span class="font-semibold">{{ $customColumn->name }}</span><x-badge :tone="$customColumn->is_active ? 'success' : 'neutral'">{{ $customColumn->is_active ? 'On' : 'Off' }}</x-badge></div>
            <x-button type="button" variant="secondary" wire:click="switchCustomColumn('{{ $customColumn->public_id }}')" wire:loading.attr="disabled">{{ $customColumn->is_active ? 'Switch off' : 'Switch on' }}<span class="sr-only"> {{ $customColumn->name }}</span></x-button></li>
            @endforeach
        </ul>
        @endif
    </section>
    @endif
    <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-lg font-semibold">Import history</h2><p class="mt-1 text-xs text-ink-500">{{ $imports->total() }} jobs</p></div><x-loading wire:loading.delay wire:target.except="$refresh" label="Updating import history…" /></div>
    <div class="surface grid gap-4 p-5 lg:grid-cols-4">
        <div class="min-w-0 lg:col-span-2"><x-input name="search" label="Search" type="search" wire:model.live.debounce.400ms="search" placeholder="Excel file name" maxlength="255" /></div>
        <x-select name="status" label="Status" wire:model.live="status"><option value="">All statuses</option>@foreach(\App\Livewire\Admin\Imports\Index::STATUSES as $statusOption)<option value="{{ $statusOption }}">{{ ucfirst($statusOption) }}</option>@endforeach</x-select>
        <x-date-range name="uploaded-date" label="Uploaded Date" from="from" until="until" :live="true" />
    </div>
    @if($imports->isEmpty())<x-empty-state icon="upload" title="No imports yet" message="Choose an assignment and upload an Excel file to begin. Uploads will appear here throughout review and processing." />@else
    <div class="surface overflow-x-auto"><table class="data-table"><caption class="sr-only">Workbook imports</caption><thead><tr>@foreach(['Import','File','Status','Reconciliation','Uploaded','Action'] as $heading)<th scope="col">{{ $heading }}</th>@endforeach</tr></thead><tbody>@foreach($imports as $job)<tr wire:key="import-{{ $job->public_id }}"><td><span class="font-semibold">{{ $job->kind === 'assignment_batch' ? 'Assignment' : ucfirst($job->kind) }}</span></td><td class="max-w-xs break-words">{{ $job->source?->original_filename ?? '—' }}</td><td><x-import-status :status="$job->status" /></td><td><span class="font-semibold">{{ $job->processed_count }} processed</span><p class="mt-2 text-xs text-ink-500">{{ $job->rejected_count }} rejected · {{ $job->duplicate_count }} duplicate · {{ $job->failed_count }} failed</p></td><td class="whitespace-nowrap">{{ $job->created_at->timezone('Asia/Kuala_Lumpur')->format('d M Y, H:i') }}</td><td><a class="btn btn-primary" href="{{ route('admin.imports.review',$job) }}">Review<x-icon name="arrow-right" class="size-4" /></a></td></tr>@endforeach</tbody></table></div>
    @endif
    {{ $imports->links() }}
</section>


