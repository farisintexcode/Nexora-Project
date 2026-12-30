<?php

namespace App\Actions\Imports;

use App\Models\ImportBatch;
use App\Models\ImportField;
use App\Models\ImportRow;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditWriter;
use App\Services\Imports\FillInSheet;
use App\Services\Imports\MalwareScanner;
use App\Services\Imports\TaskUploadTemplate;
use App\Services\Imports\WorkbookReader;
use App\Services\Tasks\TaskDetailColumns;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * M04: IWK and custom columns the uploaded task file does not have. The Admin may add one during review, then give it
 * one value for every row, type a value for a single row, or download a fill-in sheet and upload it back, matched by
 * ID. File values of a rejected or duplicate row can be corrected the same way. All of it is optional, the workbook itself is never changed, and any change sends the import back to Validate & preview.
 */
class FillMissingColumns
{
    public const MAX_VALUE_LENGTH = 5000;

    /** Row states whose file values may be corrected. */
    public const CORRECTABLE_STATES = ['rejected', 'duplicate'];

    /** Columns used for a Nexora field only when its main column is blank; offered for correction when the row fills them. */
    private const FALLBACK_COLUMNS = ['Prop Addr2', 'Prop Addr3', 'Prop Addr4', 'Prop Addr5', 'Current Balance', 'Arrears', 'MailName1', 'EGHL_Customer Name', 'Water_Name', 'LA_Name', "Customer's Telephone No", 'Ebill Mobile No', 'EGHL_Customer Phone', 'Jompay_Customer Phone', 'Ebill Email', 'EGHL_Customer Email', 'Jompay_Customer Email'];

    /** @var array<int, int|null> the ID column of each import, for rows staged before their ID was kept readable */
    private array $idColumns = [];

    public function __construct(private ImportWorkflow $workflow, private AuditWriter $audit, private WorkbookReader $reader) {}

    /**
     * IWK columns of this import's template, then custom columns in use, that no workbook column fills and that are
     * not added yet.
     *
     * @return list<string>
     */
    public function missingColumns(ImportBatch $batch): array
    {
        if ($batch->kind !== 'task') {
            return [];
        }
        $offered = ImportField::query()->whereIn('id', $batch->template->schema_definition['field_ids'])->pluck('canonical_field')->all();
        $mapped = array_keys($this->fileColumns($batch));
        $added = array_keys($batch->added_columns_ciphertext ?? []);

        return array_values(array_filter(TaskDetailColumns::editable(), fn (string $column): bool => (in_array($column, $offered, true) || TaskDetailColumns::isCustom($column)) && ! in_array($column, $mapped, true) && ! in_array($column, $added, true)));
    }

    /**
     * The columns the Admin added, in file order, with the value used for rows that have none of their own.
     *
     * @return array<string, string>
     */
    public function addedColumns(ImportBatch $batch): array
    {
        $added = $batch->added_columns_ciphertext ?? [];

        return collect(TaskDetailColumns::positions())->filter(fn (string $column): bool => array_key_exists($column, $added))->mapWithKeys(fn (string $column): array => [$column => (string) $added[$column]])->all();
    }

    /** Adds a missing column, or changes the value used for every row of an added column. A blank value is allowed. */
    public function add(User $actor, ImportBatch $original, string $column, string $everyRow = ''): void
    {
        $this->workflow->locked($original->id, function (ImportBatch $batch) use ($actor, $column, $everyRow): void {
            $this->authorize($actor, $batch);
            $added = $batch->added_columns_ciphertext ?? [];
            if (! array_key_exists($column, $added) && ! in_array($column, $this->missingColumns($batch), true)) {
                throw ValidationException::withMessages(['newColumn' => 'Choose a column that is not in the file.']);
            }
            $this->checkLength('newColumnValue', $everyRow);
            $isNew = ! array_key_exists($column, $added);
            $added[$column] = $everyRow;
            $batch->added_columns_ciphertext = $added;
            $this->previewAgain($batch);
            $this->audit->record($actor, $isNew ? 'import_column_added' : 'import_column_value_changed', $batch->public_id, ['column' => $column], module: 'M04', entityType: 'import');
        });
    }

    /** Removes an added column together with every value filled in for it. */
    public function remove(User $actor, ImportBatch $original, string $column): void
    {
        $this->workflow->locked($original->id, function (ImportBatch $batch) use ($actor, $column): void {
            $this->authorize($actor, $batch);
            $added = $batch->added_columns_ciphertext ?? [];
            if (! array_key_exists($column, $added)) {
                return;
            }
            unset($added[$column]);
            $batch->added_columns_ciphertext = $added === [] ? null : $added;
            $batch->rows()->whereNotNull('filled_values_ciphertext')->get()->each(function (ImportRow $row) use ($column): void {
                $filled = $row->filled_values_ciphertext;
                if (array_key_exists($column, $filled)) {
                    unset($filled[$column]);
                    $row->filled_values_ciphertext = $filled === [] ? null : $filled;
                    $row->save();
                }
            });
            $this->previewAgain($batch);
            $this->audit->record($actor, 'import_column_removed', $batch->public_id, ['column' => $column], module: 'M04', entityType: 'import');
        });
    }

    /**
     * Saves the values changed on one row. For an added column a blank is kept as blank instead of the every-row value.
     * A corrected file value is kept apart from the file's own, and setting it back to that drops the correction.
     *
     * @param  array<string, string|null>  $values
     */
    public function fillRow(User $actor, ImportBatch $original, string $rowId, array $values): void
    {
        $this->workflow->locked($original->id, function (ImportBatch $batch) use ($actor, $rowId, $values): void {
            $this->authorize($actor, $batch);
            $row = $batch->rows()->where('public_id', $rowId)->firstOrFail();
            $added = $this->addedColumns($batch);
            $current = $this->editableValues($batch, $row);
            $fileColumns = $this->fileColumns($batch);
            $filled = $row->filled_values_ciphertext ?? [];
            $changed = [];
            foreach ($values as $column => $value) {
                $value = (string) $value;
                if (! array_key_exists($column, $current) || $value === $current[$column]) {
                    continue;
                }
                $this->checkLength('rowValues', $value);
                $changed[] = $column;
                if (! array_key_exists($column, $added) && $value === (string) ($row->raw_payload_ciphertext[$fileColumns[$column]] ?? '')) {
                    unset($filled[$column]);
                } else {
                    $filled[$column] = $value;
                }
                if ($column === 'ID') {
                    $row->source_key = mb_substr(trim($value), 0, 160) ?: null;
                }
            }
            if ($changed === []) {
                return;
            }
            $row->filled_values_ciphertext = $filled === [] ? null : $filled;
            $row->save();
            $this->previewAgain($batch);
            $this->audit->record($actor, 'import_row_filled', $batch->public_id, ['row' => $row->row_number, 'columns' => $changed], module: 'M04', entityType: 'import');
        });
    }

    /**
     * The value each added column has for one row: its own value when it has one, otherwise the every-row value.
     *
     * @return array<string, string>
     */
    public function rowValues(ImportBatch $batch, ImportRow $row): array
    {
        $filled = $row->filled_values_ciphertext ?? [];

        return collect($this->addedColumns($batch))->map(fn (string $everyRow, string $column): string => (string) (array_key_exists($column, $filled) ? $filled[$column] : $everyRow))->all();
    }

    /**
     * Everything that can be edited on one row: its added columns, any file value already corrected and, while the row
     * is rejected or a duplicate, the file values Nexora checks.
     *
     * @return array<string, string>
     */
    public function editableValues(ImportBatch $batch, ImportRow $row): array
    {
        $filled = $row->filled_values_ciphertext ?? [];
        $raw = $row->raw_payload_ciphertext;
        $values = $this->rowValues($batch, $row);
        $correctable = in_array($row->state, self::CORRECTABLE_STATES, true);
        foreach ($this->fileColumns($batch) as $column => $index) {
            $fileValue = (string) ($raw[$index] ?? '');
            $offered = array_key_exists($column, $filled) || ($correctable && (isset(TaskUploadTemplate::USES[$column]) || ($fileValue !== '' && in_array($column, self::FALLBACK_COLUMNS, true))));
            if ($offered && ! array_key_exists($column, $values)) {
                $values[$column] = (string) ($filled[$column] ?? $fileValue);
            }
        }

        return $values;
    }

    /** The values of one row for its edit form. They are not masked, so this needs the right to change the import. */
    public function openRow(User $actor, ImportBatch $batch, ImportRow $row): array
    {
        $this->authorize($actor, $batch);

        return $this->editableValues($batch, $row);
    }

    /** Whether the row has anything to edit; cheap enough to ask for every row on a page. */
    public function canEditRow(ImportBatch $batch, ImportRow $row): bool
    {
        return $batch->kind === 'task' && (($batch->added_columns_ciphertext ?? []) !== [] || in_array($row->state, self::CORRECTABLE_STATES, true) || $row->filled_values_ciphertext !== null);
    }

    /** Writes the ID and every added column, one line per row with an ID, holding the values as they are now. */
    public function writeFillInSheet(User $actor, ImportBatch $batch): string
    {
        $this->authorize($actor, $batch);
        $columns = array_keys($this->addedColumns($batch));
        if ($columns === []) {
            throw ValidationException::withMessages(['fillSheet' => 'Add at least one column first.']);
        }
        $rows = [];
        foreach ($batch->rows()->orderBy('row_number')->get() as $row) {
            $id = $this->rowKey($batch, $row);
            if ($id !== '') {
                $rows[] = ['id' => $id, 'values' => $this->rowValues($batch, $row)];
            }
        }

        return app(FillInSheet::class)->write($columns, $rows);
    }

    /**
     * Reads a filled-in sheet and saves its values against the rows with the same ID. A missing column found in the
     * sheet is added first. Columns that are already in the file, and IDs this import does not have, are skipped.
     *
     * @return array{rows: int, columns: list<string>, unmatched: int, skipped: list<string>}
     */
    public function applyFillInSheet(User $actor, ImportBatch $original, string $path): array
    {
        return $this->workflow->locked($original->id, function (ImportBatch $batch) use ($actor, $path): array {
            $this->authorize($actor, $batch);
            $sheetRows = $this->readSheet($path);
            $header = array_shift($sheetRows);
            $idColumn = array_search('id', array_map(ImportWorkflow::normalize(...), $header), true);
            if ($idColumn === false) {
                throw ValidationException::withMessages(['fillSheet' => 'The fill-in sheet needs an ID column, with the headers in row 1.']);
            }
            $added = $batch->added_columns_ciphertext ?? [];
            $missing = $this->missingColumns($batch);
            $columns = [];
            $skipped = [];
            foreach ($header as $index => $label) {
                if ($index === $idColumn || trim($label) === '') {
                    continue;
                }
                $column = TaskDetailColumns::match($label);
                if ($column !== null && in_array($column, $missing, true)) {
                    $added[$column] = '';
                }
                if ($column !== null && array_key_exists($column, $added)) {
                    $columns[$index] = $column;
                } else {
                    $skipped[] = trim($label);
                }
            }
            if ($columns === []) {
                throw ValidationException::withMessages(['fillSheet' => 'The fill-in sheet has no column this file is missing. Use the names of the added columns as headers in row 1.']);
            }
            $batch->added_columns_ciphertext = $added;
            $byKey = [];
            $byNumber = [];
            foreach ($batch->rows()->get() as $row) {
                $key = $this->rowKey($batch, $row);
                $byKey[$key][] = $row;
                $number = Task::numberFromId($key);
                if ($number !== null) {
                    $byNumber[$number][] = $row;
                }
            }
            $changed = [];
            $unmatched = 0;
            foreach ($sheetRows as $values) {
                $id = trim($values[$idColumn] ?? '');
                $number = Task::numberFromId($id);
                $rows = $byKey[$id] ?? ($number !== null ? $byNumber[$number] ?? [] : []);
                if ($id === '' || $rows === []) {
                    $unmatched++;

                    continue;
                }
                foreach ($rows as $row) {
                    $filled = $row->filled_values_ciphertext ?? [];
                    foreach ($columns as $index => $column) {
                        $value = (string) ($values[$index] ?? '');
                        $this->checkLength('fillSheet', $value);
                        $filled[$column] = $value;
                    }
                    $row->filled_values_ciphertext = $filled;
                    $changed[$row->id] = $row;
                }
            }
            foreach ($changed as $row) {
                if ($row->isDirty('filled_values_ciphertext')) {
                    $row->save();
                }
            }
            $this->previewAgain($batch);
            $summary = ['rows' => count($changed), 'columns' => array_values($columns), 'unmatched' => $unmatched, 'skipped' => $skipped];
            $this->audit->record($actor, 'import_fill_sheet_applied', $batch->public_id, ['rows' => $summary['rows'], 'columns' => $summary['columns'], 'unmatched' => $unmatched], module: 'M04', entityType: 'import');

            return $summary;
        });
    }

    /**
     * Scans the sheet when scanning is required and returns its first sheet's rows, the header first. A sheet that
     * cannot be read is refused under the given form field.
     *
     * @return list<array<int, string>>
     */
    public function readSheet(string $path, string $field = 'fillSheet'): array
    {
        try {
            if (config('imports.scan_required') || app()->isProduction()) {
                app(MalwareScanner::class)->scan($path);
            }
            $sheet = $this->reader->inspect($path)[0]['worksheetName'];

            return array_values($this->reader->read($path, $sheet, 1));
        } catch (RuntimeException $error) {
            throw ValidationException::withMessages([$field => $error->getMessage() === 'malware_detected'
                ? 'This file failed the malware scan.'
                : 'This sheet could not be read. Use an XLSX or XLS file with no formulas or password, and at most '.number_format(config('imports.max_rows')).' rows.']);
        }
    }

    /**
     * The template and custom columns the workbook fills, with the workbook column each one comes from.
     *
     * @return array<string, int>
     */
    private function fileColumns(ImportBatch $batch): array
    {
        $columns = [];
        foreach ($batch->mappings()->with('field')->orderBy('source_column_index')->get() as $mapping) {
            $name = $mapping->customColumn() ?? ($mapping->is_ignored ? null : $mapping->field?->canonical_field);
            if ($name !== null) {
                $columns[$name === 'task_id' ? 'ID' : $name] = $mapping->source_column_index;
            }
        }

        return $columns;
    }

    /** The row's task ID as written in the workbook, or as the Admin corrected it. */
    private function rowKey(ImportBatch $batch, ImportRow $row): string
    {
        if ($row->source_key !== null) {
            return $row->source_key;
        }
        $index = $this->idColumns[$batch->id] ??= $batch->mappings()->where('normalized_header', 'id')->value('source_column_index');

        return $index === null ? '' : trim((string) ($row->raw_payload_ciphertext[$index] ?? ''));
    }

    private function authorize(User $actor, ImportBatch $batch): void
    {
        Gate::forUser($actor->fresh())->authorize('map', $batch);
        $this->workflow->editable($batch);
        if ($batch->kind !== 'task') {
            throw ValidationException::withMessages(['newColumn' => 'Columns can only be added to task files.']);
        }
    }

    private function checkLength(string $field, string $value): void
    {
        if (mb_strlen($value) > self::MAX_VALUE_LENGTH) {
            throw ValidationException::withMessages([$field => 'A value can be at most '.number_format(self::MAX_VALUE_LENGTH).' characters.']);
        }
    }

    /** A checked preview no longer matches the rows, so confirming waits for Validate & preview again. */
    private function previewAgain(ImportBatch $batch): void
    {
        if ($batch->status === 'ready') {
            $batch->status = 'mapping';
            $batch->mapping_digest = null;
        }
        $batch->save();
    }
}
