<?php

namespace App\Services\Tasks;

use App\Actions\Imports\ImportWorkflow;
use App\Models\TaskCustomColumn;
use App\Services\Imports\TaskUploadTemplate;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Once;

/**
 * M04/M05: the detail columns a task can hold: the IWK task file columns, then the Admin's custom columns. Values are
 * keyed by column name everywhere, which is why a custom column's name is fixed once created.
 */
class TaskDetailColumns
{
    /**
     * The IWK columns except ID, in file order.
     *
     * @return list<string>
     */
    public static function iwk(): array
    {
        return array_values(array_diff(TaskUploadTemplate::COLUMNS, ['ID']));
    }

    /**
     * Every custom column, switched off ones included, oldest first.
     *
     * @return Collection<int, TaskCustomColumn>
     */
    public static function customColumns(): Collection
    {
        return once(fn (): Collection => TaskCustomColumn::query()->orderBy('id')->get());
    }

    /**
     * Names of the custom columns in use.
     *
     * @return list<string>
     */
    public static function activeCustom(): array
    {
        return self::customColumns()->where('is_active', true)->pluck('name')->values()->all();
    }

    /**
     * The columns a task's details can be edited or filled in for: IWK columns, then custom columns in use.
     *
     * @return list<string>
     */
    public static function editable(): array
    {
        return [...self::iwk(), ...self::activeCustom()];
    }

    /**
     * Every column by a stable position: the IWK layout with ID first, then all custom columns. Pages refer to a
     * column by position, which keeps names with spaces, dots and quotes out of Livewire property paths.
     *
     * @return list<string>
     */
    public static function positions(): array
    {
        return [...TaskUploadTemplate::COLUMNS, ...self::customColumns()->pluck('name')->all()];
    }

    public static function isCustom(string $column): bool
    {
        return in_array($column, self::activeCustom(), true);
    }

    /** The editable column a header names. An exact name wins, because LA Name and LA_Name differ only by punctuation; otherwise case, spacing and punctuation are ignored. */
    public static function match(string $label): ?string
    {
        $normalized = ImportWorkflow::normalize($label);
        if ($normalized === '') {
            return null;
        }

        if (in_array(trim($label), self::editable(), true)) {
            return trim($label);
        }

        return collect(self::editable())->first(fn (string $column): bool => ImportWorkflow::normalize($column) === $normalized);
    }

    /** Forgets the remembered custom columns after one is added or switched on or off. */
    public static function forget(): void
    {
        Once::flush();
    }
}
