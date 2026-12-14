<?php

namespace App\Livewire\Admin\Imports;

use App\Actions\Imports\FillMissingColumns;
use App\Actions\Imports\ImportWorkflow;
use App\Actions\Tasks\UpdateTaskDetailsFromSheet;
use App\Models\AuditLog;
use App\Models\ImportBatch;
use App\Models\ImportField;
use App\Services\Imports\ImportTargets;
use App\Services\Imports\TaskUploadTemplate;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
class Review extends Component
{
    use WithFileUploads, WithPagination;

    #[Locked]
    public string $importId;

    #[Locked]
    public string $digest = '';

    public array $selections = [];

    public string $tab = 'summary';

    public string $rowState = '';

    /** Accepted rows the Admin unticked in Row preview. Every accepted row is ticked by default. */
    public array $excludedRows = [];

    /** A column the file does not have, chosen to be added, and the value it gives every row. */
    public string $newColumn = '';

    public string $newColumnValue = '';

    /** @var array<int, string> the every-row value of each added column, keyed by the column's position in the IWK layout */
    public array $everyRowValues = [];

    /** Finds rows in Row preview by their ID. */
    public string $search = '';

    #[Locked]
    public ?string $editingRow = null;

    /** @var array<int, string> the added column values of the row being edited, keyed like */
    public array $rowValues = [];

    public $fillSheet;

    /** A sheet of task IDs and IWK columns that updates the tasks this file already created. */
    public $detailsSheet;

    public function addColumn(FillMissingColumns $fill): void
    {
        $this->validate(['newColumn' => ['required', 'string', 'max:255']], ['newColumn.required' => 'Type or choose a column to add.']);
        $batch = $this->batch();
        $typed = ImportWorkflow::normalize($this->newColumn);
        $column = collect($fill->missingColumns($batch))->first(fn (string $name): bool => ImportWorkflow::normalize($name) === $typed);
        if ($column === null) {
            $this->addError('newColumn', 'Choose a column from the list. It must be an IWK column that is not in this file yet.');

            return;
        }
        $this->newColumn = $column;
        $fill->add(Auth::user(), $batch, $this->newColumn, $this->newColumnValue);
        session()->flash('status', "{$this->newColumn} added. Validate & preview the rows again before confirming.");
        $this->reset('newColumn', 'newColumnValue');
        $this->loadEveryRowValues($this->batch());
    }

    public function saveEveryRowValue(int $position): void
    {
        $column = self::columnAt($position);
        app(FillMissingColumns::class)->add(Auth::user(), $this->batch(), $column, (string) ($this->everyRowValues[$position] ?? ''));
        session()->flash('status', "The value for every row of {$column} is saved. Rows with their own value keep it.");
    }

    public function removeColumn(int $position): void
    {
        $column = self::columnAt($position);
        app(FillMissingColumns::class)->remove(Auth::user(), $this->batch(), $column);
        session()->flash('status', "{$column} removed with its filled-in values.");
        $this->loadEveryRowValues($this->batch());
        $this->cancelRowEdit();
    }

    public function editRow(string $rowId): void
    {
        $batch = $this->batch();
        $row = $batch->rows()->where('public_id', $rowId)->firstOrFail();
        $this->rowValues = self::byPosition(app(FillMissingColumns::class)->rowValues($batch, $row));
        $this->editingRow = $row->public_id;
    }

    public function saveRow(FillMissingColumns $fill): void
    {
        if ($this->editingRow === null) {
            return;
        }
        $values = [];
        foreach ($this->rowValues as $position => $value) {
            $values[self::columnAt((int) $position)] = (string) $value;
        }
        $fill->fillRow(Auth::user(), $this->batch(), $this->editingRow, $values);
        $this->cancelRowEdit();
        session()->flash('status', 'Row values saved. Validate & preview the rows again before confirming.');
    }

    public function cancelRowEdit(): void
    {
        $this->editingRow = null;
        $this->rowValues = [];
    }

    public function uploadFillSheet(FillMissingColumns $fill): void
    {
        $this->validate(['fillSheet' => ['required', 'file', 'extensions:xlsx,xls', 'max:'.config('imports.max_kilobytes')]], ['fillSheet.required' => 'Choose the filled-in sheet to upload.'], ['fillSheet' => 'fill-in sheet']);
        $summary = $fill->applyFillInSheet(Auth::user(), $this->batch(), $this->fillSheet->getRealPath());
        $this->reset('fillSheet');
        $message = $summary['rows'].' '.Str::plural('row', $summary['rows']).' filled in for '.implode(', ', $summary['columns']).'.';
        if ($summary['unmatched'] > 0) {
            $message .= ' '.$summary['unmatched'].' '.Str::plural('ID', $summary['unmatched']).' in the sheet '.($summary['unmatched'] === 1 ? 'is' : 'are').' not in this file and '.($summary['unmatched'] === 1 ? 'was' : 'were').' skipped.';
        }
        if ($summary['skipped'] !== []) {
            $message .= ' Skipped columns already in the file or not in the IWK layout: '.implode(', ', $summary['skipped']).'.';
        }
        session()->flash($summary['unmatched'] > 0 || $summary['skipped'] !== [] ? 'warning' : 'status', $message.' Validate & preview the rows again before confirming.');
        $this->loadEveryRowValues($this->batch());
    }

    public function uploadDetailsSheet(UpdateTaskDetailsFromSheet $update): void
    {
        $this->validate(['detailsSheet' => ['required', 'file', 'extensions:xlsx,xls', 'max:'.config('imports.max_kilobytes')]], ['detailsSheet.required' => 'Choose the Excel sheet to upload.'], ['detailsSheet' => 'sheet']);
        $summary = $update->handle(Auth::user(), $this->batch(), $this->detailsSheet->getRealPath());
        $this->reset('detailsSheet');
        $message = $summary['updated'].' '.Str::plural('task', $summary['updated']).' updated for '.implode(', ', $summary['columns']).'.';
        if ($summary['unchanged'] > 0) {
            $message .= ' '.$summary['unchanged'].' already had these values.';
        }
        if ($summary['read_only'] > 0) {
            $message .= ' '.$summary['read_only'].' '.Str::plural('task', $summary['read_only']).' skipped because '.($summary['read_only'] === 1 ? 'it is' : 'they are').' submitted, completed, cancelled or in an archived assignment.';
        }
        if ($summary['unmatched'] > 0) {
            $message .= ' '.$summary['unmatched'].' '.Str::plural('ID', $summary['unmatched']).' in the sheet '.($summary['unmatched'] === 1 ? 'is' : 'are').' not a task from this file.';
        }
        if ($summary['skipped'] !== []) {
            $message .= ' Skipped columns not in the IWK layout: '.implode(', ', $summary['skipped']).'.';
        }
        session()->flash($summary['read_only'] + $summary['unmatched'] > 0 || $summary['skipped'] !== [] ? 'warning' : 'status', $message);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    private function loadEveryRowValues(ImportBatch $batch): void
    {
        $this->everyRowValues = self::byPosition(app(FillMissingColumns::class)->addedColumns($batch));
    }

    /** The IWK column at a position; positions keep names with spaces, dots and quotes out of Livewire property paths. */
    private static function columnAt(int $position): string
    {
        return TaskUploadTemplate::COLUMNS[$position] ?? throw ValidationException::withMessages(['newColumn' => 'Choose a column from the IWK layout.']);
    }

    /**
     * @param  array<string, string>  $values
     * @return array<int, string>
     */
    private static function byPosition(array $values): array
    {
        $positioned = [];
        foreach ($values as $column => $value) {
            $positioned[array_search($column, TaskUploadTemplate::COLUMNS, true)] = $value;
        }

        return $positioned;
    }

    public function toggleRow(string $rowId): void
    {
        $this->excludedRows = in_array($rowId, $this->excludedRows, true)
            ? array_values(array_diff($this->excludedRows, [$rowId]))
            : [...$this->excludedRows, $rowId];
    }

    /** Ticks every accepted row, or unticks them all when every one is already ticked. */
    public function toggleAllRows(): void
    {
        $this->excludedRows = $this->excludedRows === []
            ? $this->batch()->rows()->where('state', 'accepted')->pluck('public_id')->all()
            : [];
    }

    public function mount(ImportBatch $import): void
    {
        $this->importId = $import->public_id;
        $batch = $this->batch();
        $this->hydrateMapping($batch);
        $this->loadEveryRowValues($batch);
        if ($batch->status === 'mapping' && $this->selections !== []) {
            $this->tab = 'mapping';
        }
    }

    private function batch(): ImportBatch
    {
        $batch = ImportBatch::query()->with(['template', 'source', 'assignment', 'uploader'])->where('public_id', $this->importId)->firstOrFail();
        abort_unless(Auth::user()->isActive(), 404);
        Gate::authorize('view', $batch);

        return $batch;
    }

    private function hydrateMapping(ImportBatch $batch): void
    {
        $this->digest = $batch->mapping_digest ?? '';
        $this->selections = [];
        foreach ($batch->mappings()->get() as $mapping) {
            $this->selections[$mapping->id] = ['field_id' => $mapping->is_ignored ? 'ignore' : ($mapping->field_id ? (string) $mapping->field_id : ''), 'transform' => $mapping->transform_code ?? 'exact'];
        }
    }

    public function preview(ImportWorkflow $workflow): void
    {
        $batch = $this->batch();
        $workflow->preview(Auth::user(), $batch, $this->selections);
        $this->excludedRows = [];
        $this->hydrateMapping($batch->refresh());
        $this->tab = 'rows';
        $this->resetPage();
    }

    public function confirm(ImportWorkflow $workflow): void
    {
        $batch = $this->batch();
        foreach ($batch->mappings()->get() as $mapping) {
            $selection = $this->selections[$mapping->id] ?? [];
            if ((string) ($selection['field_id'] ?? '') !== ($mapping->is_ignored ? 'ignore' : (string) $mapping->field_id) || ($selection['transform'] ?? '') !== $mapping->transform_code) {
                throw ValidationException::withMessages(['confirmation' => 'The selected mapping changed. Validate and review a fresh preview before confirming.']);
            }
        }
        $workflow->confirm(Auth::user(), $batch, $this->digest, $this->excludedRows);
        $this->excludedRows = [];
        if (config('queue.default') === 'sync') {
            $workflow->process($batch->id);
            $batch->refresh();
            $created = $batch->processed_count === 1 ? '1 task created.' : "{$batch->processed_count} tasks created.";
            if ($batch->failed_count > 0) {
                session()->flash('warning', $created.' '.($batch->failed_count === 1 ? '1 row' : "{$batch->failed_count} rows").' failed. See Row preview.');
            } else {
                session()->flash('status', $created);
            }
        } else {
            session()->flash('status', 'Accepted rows confirmed. The tasks are being created in the background.');
        }
        $this->tab = 'summary';
    }

    public function cancel(ImportWorkflow $workflow): void
    {
        $workflow->cancel(Auth::user(), $this->batch());
        session()->flash('status', 'Import cancelled. Previously processed rows remain in history.');
    }

    public function retry(ImportWorkflow $workflow): void
    {
        $workflow->retry(Auth::user(), $this->batch());
        session()->flash('status', 'Retry queued with the same column mapping. Tasks already created stay as they are.');
    }

    public function updatedRowState(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $batch = $this->batch();
        if ($this->selections === [] && $batch->status === 'mapping' && $batch->mappings()->exists()) {
            $this->hydrateMapping($batch);
            $this->tab = 'mapping';
        }
        $fill = app(FillMissingColumns::class);
        $search = trim(mb_substr($this->search, 0, 160));
        $rows = $batch->rows()->when($this->rowState !== '', fn ($q) => $q->where('state', $this->rowState))
            ->when($search !== '', fn ($q) => $q->where('source_key', 'ilike', '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search).'%'))
            ->orderBy('row_number')->paginate(25);
        $rows->getCollection()->transform(function ($row) use ($batch, $fill) {
            $payload = $row->normalized_payload_ciphertext;

            return ['public_id' => $row->public_id, 'row_number' => $row->row_number, 'id' => $row->source_key, 'state' => $row->state, 'errors' => $row->validation_errors, 'operation' => $payload['operation'] ?? '—', 'changes' => $payload['changes'] ?? [], 'added' => $fill->rowValues($batch, $row)];
        });

        $samples = [];
        if ($this->tab === 'mapping') {
            foreach ($batch->rows()->orderBy('row_number')->limit(3)->get() as $sample) {
                foreach ($sample->raw_payload_ciphertext as $column => $value) {
                    $samples[$column][] = app(ImportTargets::class)->mask($value);
                }
            }
        }

        return view('livewire.admin.imports.review', ['samples' => $samples, 'batch' => $batch, 'missingColumns' => $fill->missingColumns($batch), 'addedColumns' => $fill->addedColumns($batch), 'canFill' => $batch->kind === 'task' && ! $batch->confirmed_at && in_array($batch->status, ['mapping', 'ready'], true) && Auth::user()->can('map', $batch), 'mappings' => $batch->mappings()->orderBy('source_column_index')->get(), 'fields' => ImportField::query()->whereIn('id', $batch->template->schema_definition['field_ids'])->get()->sortBy(fn (ImportField $field): int|false => array_search($field->id, $batch->template->schema_definition['field_ids'], true))->values(), 'rows' => $rows, 'audits' => AuditLog::query()->with('actor')->where('module', 'M04')->where('entity_id', $batch->public_id)->latest('id')->limit(30)->get()]);
    }
}
