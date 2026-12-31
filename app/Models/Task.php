<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Services\Imports\TaskUploadTemplate;
use App\Services\Tasks\RiderTaskDetails;
use App\Services\Tasks\TaskDetailColumns;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;

/** M05 / Database.md: canonical account, task and allocation entities. */
class Task extends Model
{
    use HasFactory,HasPublicId,SoftDeletes;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $hidden = ['source_snapshot_ciphertext', 'address_lines_ciphertext', 'special_instruction_ciphertext', 'task_remarks_ciphertext', 'admin_remarks_ciphertext', 'iwk_details_ciphertext'];

    protected function casts(): array
    {
        return ['source_snapshot_ciphertext' => 'encrypted:array', 'special_instruction_ciphertext' => 'encrypted', 'task_remarks_ciphertext' => 'encrypted', 'admin_remarks_ciphertext' => 'encrypted', 'iwk_details_ciphertext' => 'encrypted:array', 'lock_version' => 'integer', 'excluded' => 'boolean', 'payment_update_flag' => 'boolean', 'scheduled_visit_at' => 'immutable_datetime', 'due_at' => 'immutable_datetime', 'submitted_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'cancelled_at' => 'immutable_datetime'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(AssignmentBatch::class, 'assignment_batch_id')->withTrashed();
    }

    /** Excel file a manually created task was grouped with. */
    public function importBatch(): BelongsTo
    {
        return $this->belongsTo(ImportBatch::class, 'import_batch_id');
    }

    /** Workbook row an imported task was created from. */
    public function sourceRow(): BelongsTo
    {
        return $this->belongsTo(ImportRow::class, 'source_import_row_id');
    }

    /** The uploaded Excel file this task came from, whether imported or grouped manually. */
    public function excelFile(): ?ImportBatch
    {
        return $this->importBatch ?? $this->sourceRow?->import;
    }

    /** Tasks imported from one uploaded Excel file, or created manually and grouped with it. */
    public function scopeFromImport(Builder $query, int $importBatchId): void
    {
        $query->where(fn (Builder $query) => $query->where('import_batch_id', $importBatchId)
            ->orWhereIn('source_import_row_id', ImportRow::query()->where('import_batch_id', $importBatchId)->select('id')));
    }

    /** Tasks created manually and not grouped with any uploaded Excel file. */
    public function scopeWithoutImport(Builder $query): void
    {
        $query->whereNull('tasks.import_batch_id')->whereNull('tasks.source_import_row_id');
    }

    /**
     * Untouched tasks (unstarted, never reviewed, no Rider, not excluded) left in an archived assignment of the same type
     * as the given active assignment, which may move into it when assigned. Mirrors dcms_task_scope_guard.
     */
    public function scopeMovableInto(Builder $query, int $assignmentId): void
    {
        $query->where('tasks.assignment_batch_id', '<>', $assignmentId)
            ->where('work_status', 'unstarted')->where('review_status', 'none')->where('excluded', false)
            ->whereDoesntHave('currentAllocation')
            ->whereHas('batch', fn (Builder $query) => $query->where('status', 'archived'))
            ->whereIn('tasks.type_code', AssignmentBatch::query()->whereKey($assignmentId)->where('status', 'active')->select('type_code'));
    }

    /** Task IDs are read by their last run of digits: FG001 is 1, DT2304 is 2304. */
    public static function numberFromId(string $id): ?int
    {
        if (! preg_match('/(\d+)\D*$/', $id, $match) || strlen($match[1]) > 18) {
            return null;
        }

        return (int) $match[1];
    }

    public function balances(): HasMany
    {
        return $this->hasMany(FinancialSnapshot::class)->orderBy('id');
    }

    public function latestBalance(): HasOne
    {
        return $this->hasOne(FinancialSnapshot::class)->latestOfMany('id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(DebtAccount::class, 'debt_account_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Debtor::class, 'customer_id');
    }

    public function currentAllocation(): HasOne
    {
        return $this->hasOne(TaskAllocation::class)->whereNull('released_at');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(TaskAllocation::class);
    }

    public function history(): HasMany
    {
        return $this->hasMany(TaskStatusHistory::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CollectionActivity::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(PropertyInspection::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(TaskSubmission::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(TaskReview::class);
    }

    public function effectiveDue(): CarbonImmutable
    {
        return $this->due_at ?? CarbonImmutable::parse($this->batch->due_date->format('Y-m-d'), config('dcms.business_timezone'))->endOfDay()->utc();
    }

    /** M04/M06: immutable import values precede current master data.
     * @return array<string, mixed>
     */
    public function importedDetails(): array
    {
        $snapshot = $this->source_snapshot_ciphertext ?? [];

        return ($snapshot['imported_details'] ?? []) + ['address' => $snapshot['property'] ?? $this->account?->property?->address_lines_ciphertext];
    }

    /**
     * The workbook columns exactly as imported, keyed by column name. Manual tasks have none.
     *
     * @return array<string, string>
     */
    public function importedColumns(): array
    {
        return $this->source_snapshot_ciphertext['imported_details']['source_columns'] ?? [];
    }

    /**
     * Every IWK workbook column except ID, in file order: the Admin's correction where one was saved, otherwise the
     * imported value. The imported values themselves stay unchanged in the source snapshot.
     *
     * @return array<string, string>
     */
    public function iwkDetails(): array
    {
        $imported = $this->importedColumns();
        $edited = $this->iwk_details_ciphertext ?? [];
        $details = [];
        foreach (TaskUploadTemplate::COLUMNS as $column) {
            if ($column !== 'ID') {
                $details[$column] = (string) ($edited[$column] ?? $imported[$column] ?? '');
            }
        }

        return $details;
    }

    /**
     * Every custom column in use, oldest first: the Admin's correction where one was saved, otherwise the imported
     * value. Values of a switched off column stay stored but are left out.
     *
     * @return array<string, string>
     */
    public function customDetails(): array
    {
        $imported = $this->importedColumns();
        $edited = $this->iwk_details_ciphertext ?? [];
        $details = [];
        foreach (TaskDetailColumns::activeCustom() as $column) {
            $details[$column] = (string) ($edited[$column] ?? $imported[$column] ?? '');
        }

        return $details;
    }

    /**
     * What the Rider entered in the columns the IWK task file does not have.
     *
     * @return array<string, string>
     */
    public function riderExtraDetails(): array
    {
        $imported = $this->importedColumns();
        $edited = $this->iwk_details_ciphertext ?? [];
        $details = [];
        foreach (RiderTaskDetails::extraColumns() as $column) {
            $details[$column] = (string) ($edited[$column] ?? $imported[$column] ?? '');
        }

        return $details;
    }

    /**
     * Saves the Admin's or Rider's corrections to IWK, custom and Rider columns apart from the imported values, which stay in the source snapshot.
     * A value set back to the imported one drops its correction. The caller saves the task.
     *
     * @param  array<string, mixed>  $values  column name => value
     * @return list<string> the columns whose value changed
     */
    public function correctIwkDetails(array $values): array
    {
        $imported = $this->importedColumns();
        $before = $this->iwkDetails() + $this->customDetails() + $this->riderExtraDetails();
        $editable = [...TaskDetailColumns::editable(), ...RiderTaskDetails::extraColumns()];
        $corrections = $this->iwk_details_ciphertext ?? [];
        $errors = [];
        foreach ($values as $column => $value) {
            if (! in_array((string) $column, $editable, true)) {
                continue;
            }
            $value = trim((string) $value);
            if (mb_strlen($value) > 5000) {
                $errors['data.iwk_details'] = "{$column} can be at most 5,000 characters.";

                continue;
            }
            if ($value === trim((string) ($imported[$column] ?? ''))) {
                unset($corrections[$column]);
            } else {
                $corrections[$column] = $value;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        $this->iwk_details_ciphertext = $corrections === [] ? null : $corrections;

        return array_keys(array_diff_assoc($this->iwkDetails() + $this->customDetails() + $this->riderExtraDetails(), $before));
    }
}
