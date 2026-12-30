<?php

namespace App\Actions\Imports;

use App\Models\ImportBatch;
use App\Models\ImportField;
use App\Models\ImportRow;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditWriter;
use App\Services\Imports\MalwareScanner;
use App\Services\Imports\TaskUploadTemplate;
use App\Services\Imports\WorkbookReader;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * M04: IWK columns the uploaded task file does not have. The Admin may add one during review, then give it one value
 * for every row, type a value for a single row, or upload a fill-in sheet matched by ID. All of it is optional,
 * the workbook itself is never changed, and any change sends the import back to Validate & preview.
 */
class FillMissingColumns
{
    public const MAX_VALUE_LENGTH = 5000;

    /** @var array<int, int|null> the ID column of each import, for rows staged before their ID was kept readable */
    private array $idColumns = [];

    public function __construct(private ImportWorkflow $workflow, private AuditWriter $audit, private WorkbookReader $reader) {}

    /**
     * IWK columns of this import's template that no workbook column fills and that are not added yet, in file order.
     *
     * @return list<string>
     */
    public function missingColumns(ImportBatch $batch): array
    {
        if ($batch->kind !== 'task') {
            return [];
        }
        $offered = ImportField::query()->whereIn('id', $batch->template->schema_definition['field_ids'])->pluck('canonical_field')->all();
        $mapped = ImportField::query()->whereIn('id', $batch->mappings()->where('is_ignored', false)->whereNotNull('field_id')->pluck('field_id'))->pluck('canonical_field')->all();
        $added = array_keys($batch->added_columns_ciphertext ?? []);

        return array_values(array_filter(TaskUploadTemplate::COLUMNS, fn (string $column): bool => $column !== 'ID' && in_array($column, $offered, true) && ! in_array($column, $mapped, true) && ! in_array($column, $added, true)));
    }

    /**
     * The columns the Admin added, in file order, with the value used for rows that have none of their own.
     *
     * @return array<string, string>
     */
    public function addedColumns(ImportBatch $batch): array
    {
        $added = $batch->added_columns_ciphertext ?? [];

        return collect(TaskUploadTemplate::COLUMNS)->filter(fn (string $column): bool => array_key_exists($column, $added))->mapWithKeys(fn (string $column): array => [$column => (string) $added[$column]])->all();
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
     * Saves one row's own values for added columns. A blank value is kept as blank instead of the every-row value.
     *
     * @param  array<string, string|null>  $values
     */
    public function fillRow(User $actor, ImportBatch $original, string $rowId, array $values): void
    {
        $this->workflow->locked($original->id, function (ImportBatch $batch) use ($actor, $rowId, $values): void {
            $this->authorize($actor, $batch);
            $row = $batch->rows()->where('public_id', $rowId)->firstOrFail();
            $added = $this->addedColumns($batch);
            $filled = $row->filled_values_ciphertext ?? [];
            foreach ($values as $column => $value) {
                if (! array_key_exists($column, $added)) {
                    continue;
                }
                $this->checkLength('rowValues.'.$column, (string) $value);
                $filled[$column] = (string) $value;
            }
            $row->filled_values_ciphertext = $filled === [] ? null : $filled;
            $row->save();
            $this->previewAgain($batch);
            $this->audit->record($actor, 'import_row_filled', $batch->public_id, ['row' => $row->row_number, 'columns' => array_keys(array_intersect_key($values, $added))], module: 'M04', entityType: 'import');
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
                $column = collect(TaskUploadTemplate::COLUMNS)->first(fn (string $name): bool => ImportWorkflow::normalize($name) === ImportWorkflow::normalize($label));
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
                throw ValidationException::withMessages(['fillSheet' => 'The fill-in sheet has no column this file is missing. Use the IWK names of the added columns as headers in row 1.']);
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

    /** The row's task ID as written in the workbook. */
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
