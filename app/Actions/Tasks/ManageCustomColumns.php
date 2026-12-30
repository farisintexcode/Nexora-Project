<?php

namespace App\Actions\Tasks;

use App\Actions\Imports\ImportWorkflow;
use App\Models\TaskCustomColumn;
use App\Models\User;
use App\Services\AuditWriter;
use App\Services\Imports\TaskUploadTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * M04/M05: Admins add customer data columns beyond the IWK layout. A name is fixed once created because values are
 * kept under it; a column no longer needed is switched off, which hides it without losing values already saved.
 */
class ManageCustomColumns
{
    public function __construct(private AuditWriter $audit) {}

    public static function allowed(User $actor): bool
    {
        return $actor->isActive() && $actor->can('admin.access') && $actor->can('tasks.update');
    }

    public function create(User $actor, string $name): TaskCustomColumn
    {
        abort_unless(self::allowed($actor), 403);
        $name = trim(preg_replace('/\s+/u', ' ', $name));
        $normalized = ImportWorkflow::normalize($name);
        if ($normalized === '' || mb_strlen($name) > 100) {
            throw ValidationException::withMessages(['newColumn' => 'Enter a column name with letters or numbers, up to 100 characters.']);
        }
        if (collect(TaskUploadTemplate::COLUMNS)->contains(fn (string $column): bool => ImportWorkflow::normalize($column) === $normalized)) {
            throw ValidationException::withMessages(['newColumn' => "{$name} is already an IWK column. Choose it from the list instead."]);
        }

        return DB::transaction(function () use ($actor, $name, $normalized): TaskCustomColumn {
            $existing = TaskCustomColumn::query()->lockForUpdate()->where('normalized_name', $normalized)->first();
            if ($existing) {
                throw ValidationException::withMessages(['newColumn' => $existing->is_active
                    ? "A custom column named {$existing->name} already exists."
                    : "A custom column named {$existing->name} exists but is switched off. Switch it on instead."]);
            }
            $column = new TaskCustomColumn;
            $column->forceFill(['name' => $name, 'normalized_name' => $normalized, 'is_active' => true, 'created_by' => $actor->id])->save();
            $this->audit->record($actor, 'task_custom_column_created', $column->public_id, ['name' => $name], module: 'M04', entityType: 'task_custom_column');

            return $column;
        });
    }

    /** The custom column with this name, created when new and switched on again when it was off. */
    public function use(User $actor, string $name): TaskCustomColumn
    {
        abort_unless(self::allowed($actor), 403);
        $existing = TaskCustomColumn::query()->where('normalized_name', ImportWorkflow::normalize($name))->first();
        if ($existing === null) {
            return $this->create($actor, $name);
        }
        $this->setActive($actor, $existing, true);

        return $existing;
    }

    public function setActive(User $actor, TaskCustomColumn $column, bool $active): void
    {
        abort_unless(self::allowed($actor), 403);
        if ($column->is_active === $active) {
            return;
        }
        $column->is_active = $active;
        $column->save();
        $this->audit->record($actor, $active ? 'task_custom_column_switched_on' : 'task_custom_column_switched_off', $column->public_id, ['name' => $column->name], module: 'M04', entityType: 'task_custom_column');
    }
}
