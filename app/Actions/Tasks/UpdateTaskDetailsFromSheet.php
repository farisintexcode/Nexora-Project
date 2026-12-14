<?php

namespace App\Actions\Tasks;

use App\Actions\Imports\FillMissingColumns;
use App\Actions\Imports\ImportWorkflow;
use App\Enums\BatchStatus;
use App\Models\ImportBatch;
use App\Models\Task;
use App\Models\User;
use App\Services\AuditWriter;
use App\Services\Imports\TaskUploadTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * M05: updates the IWK details of tasks an Excel file already created, from a sheet of the ID and any IWK columns,
 * so columns that had no data at import can be filled in later for every task at once. Blank cells leave a value as
 * it is, the imported values stay in each task's source record, and every changed task is audited.
 */
class UpdateTaskDetailsFromSheet
{
    /** Submitted, completed and cancelled tasks, and tasks in archived assignments, are read-only, as on the task edit screen. */
    private const READ_ONLY = ['submitted', 'completed', 'cancelled'];

    public function __construct(private FillMissingColumns $sheets, private AuditWriter $audit) {}

    /**
     * @return array{updated: int, unchanged: int, read_only: int, unmatched: int, columns: list<string>, skipped: list<string>}
     */
    public function handle(User $actor, ImportBatch $batch, string $path): array
    {
        abort_unless($actor->isActive() && $actor->can('tasks.update'), 403);
        Gate::forUser($actor)->authorize('view', $batch);
        $rows = $this->sheets->readSheet($path, 'detailsSheet');
        $header = array_shift($rows) ?? [];
        $idColumn = array_search('id', array_map(ImportWorkflow::normalize(...), $header), true);
        if ($idColumn === false) {
            throw ValidationException::withMessages(['detailsSheet' => 'The sheet needs an ID column, with the headers in row 1.']);
        }
        $columns = [];
        $skipped = [];
        foreach ($header as $index => $label) {
            if ($index === $idColumn || trim($label) === '') {
                continue;
            }
            $column = collect(TaskUploadTemplate::COLUMNS)->first(fn (string $name): bool => $name !== 'ID' && ImportWorkflow::normalize($name) === ImportWorkflow::normalize($label));
            if ($column === null || in_array($column, $columns, true)) {
                $skipped[] = trim($label);
            } else {
                $columns[$index] = $column;
            }
        }
        if ($columns === []) {
            throw ValidationException::withMessages(['detailsSheet' => 'The sheet has no IWK column to update. Use the IWK column names as headers in row 1.']);
        }

        return DB::transaction(function () use ($actor, $batch, $rows, $idColumn, $columns, $skipped): array {
            $tasks = Task::query()->with('batch')->lockForUpdate()
                ->where(fn ($query) => $query->where('import_batch_id', $batch->id)->orWhereIn('source_import_row_id', $batch->rows()->select('id')))
                ->get();
            $byId = $tasks->keyBy(fn (Task $task): string => (string) $task->source_task_id);
            $byNumber = $tasks->keyBy('source_task_number');
            $summary = ['updated' => 0, 'unchanged' => 0, 'read_only' => 0, 'unmatched' => 0, 'columns' => array_values($columns), 'skipped' => $skipped];
            $seen = [];
            foreach ($rows as $values) {
                $id = trim($values[$idColumn] ?? '');
                $task = $id === '' ? null : ($byId[$id] ?? $byNumber[Task::numberFromId($id)] ?? null);
                if ($task === null) {
                    $summary['unmatched']++;

                    continue;
                }
                if (isset($seen[$task->id])) {
                    continue;
                }
                $seen[$task->id] = true;
                if (in_array($task->work_status, self::READ_ONLY, true) || $task->batch?->status !== BatchStatus::Active || Gate::forUser($actor)->denies('update', $task)) {
                    $summary['read_only']++;

                    continue;
                }
                $filled = [];
                foreach ($columns as $index => $column) {
                    if (trim($values[$index] ?? '') !== '') {
                        $filled[$column] = $values[$index];
                    }
                }
                $changed = $task->correctIwkDetails($filled);
                if ($changed === []) {
                    $summary['unchanged']++;

                    continue;
                }
                $task->lock_version++;
                $task->last_updated_by = $actor->id;
                $task->save();
                $this->audit->record($actor, 'task_iwk_details_updated', $task->public_id, ['columns' => $changed, 'source' => 'sheet'], module: 'M05', entityType: 'task');
                $summary['updated']++;
            }
            $this->audit->record($actor, 'import_task_details_sheet_applied', $batch->public_id, ['updated' => $summary['updated'], 'columns' => $summary['columns'], 'unmatched' => $summary['unmatched'], 'read_only' => $summary['read_only']], module: 'M04', entityType: 'import');

            return $summary;
        }, 3);
    }
}
