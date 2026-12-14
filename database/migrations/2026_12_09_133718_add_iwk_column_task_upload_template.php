<?php

use App\Models\ImportField;
use App\Models\ImportTemplate;
use App\Services\Imports\TaskUploadTemplate;
use Database\Seeders\ImportRegistrySeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Publishes task template v3: its review targets are the IWK workbook columns, with ID as the required task ID.
     * Earlier templates stay untouched so past uploads keep the contract they were reviewed under.
     */
    public function up(): void
    {
        Model::unguarded(function (): void {
            $ids = [];
            foreach (TaskUploadTemplate::COLUMNS as $column) {
                $canonical = $column === 'ID' ? 'task_id' : $column;
                $record = ImportField::query()->firstOrCreate(['module' => 'task', 'canonical_field' => $canonical, 'version' => 1], ['data_type' => 'string', 'validation_schema' => ['required' => $canonical === 'task_id', 'transforms' => ['exact', 'trim']]]);
                $ids[] = $record->id;
            }
            ImportTemplate::query()->firstOrCreate(['code' => 'task-v3', 'version' => 3], ['kind' => 'task', 'is_active' => true, 'schema_definition' => ['field_ids' => $ids, 'required' => ImportRegistrySeeder::TASK_REQUIRED, 'identity' => 'task_id', 'update' => 'mapped-fields-only', 'transforms' => ['exact', 'trim']]]);
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only: retain original evidence and versioned import contracts.');
    }
};
