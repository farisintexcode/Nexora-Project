<?php

use Database\Seeders\ImportRegistrySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE import_fields DISABLE TRIGGER import_field_immutable');
        DB::statement('ALTER TABLE import_templates DISABLE TRIGGER import_template_immutable');

        foreach (DB::table('import_fields')->where('module', 'task')->get(['id', 'canonical_field', 'validation_schema']) as $field) {
            $validation = json_decode($field->validation_schema, true, flags: JSON_THROW_ON_ERROR);
            $validation['required'] = $field->canonical_field === 'task_id';
            DB::table('import_fields')->where('id', $field->id)->update(['validation_schema' => json_encode($validation, JSON_THROW_ON_ERROR)]);
        }

        foreach (DB::table('import_templates')->where('kind', 'task')->get(['id', 'schema_definition']) as $template) {
            $definition = json_decode($template->schema_definition, true, flags: JSON_THROW_ON_ERROR);
            $definition['required'] = ImportRegistrySeeder::TASK_REQUIRED;
            $definition['identity'] = 'task_id';
            DB::table('import_templates')->where('id', $template->id)->update(['schema_definition' => json_encode($definition, JSON_THROW_ON_ERROR)]);
        }

        DB::statement('ALTER TABLE import_templates ENABLE TRIGGER import_template_immutable');
        DB::statement('ALTER TABLE import_fields ENABLE TRIGGER import_field_immutable');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE import_templates DISABLE TRIGGER import_template_immutable');
        foreach (DB::table('import_templates')->where('kind', 'task')->get(['id', 'schema_definition']) as $template) {
            $definition = json_decode($template->schema_definition, true, flags: JSON_THROW_ON_ERROR);
            $definition['required'] = ['account_number', 'customer_reference', 'task_id', 'outstanding_balance'];
            $definition['identity'] = 'account_number';
            DB::table('import_templates')->where('id', $template->id)->update(['schema_definition' => json_encode($definition, JSON_THROW_ON_ERROR)]);
        }
        DB::statement('ALTER TABLE import_templates ENABLE TRIGGER import_template_immutable');
    }
};
