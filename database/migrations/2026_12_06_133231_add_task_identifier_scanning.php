<?php

use App\Models\ImportField;
use App\Models\ImportTemplate;
use Database\Seeders\ImportRegistrySeeder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table): void {
            $table->text('original_object_key')->nullable();
            $table->string('original_sha256', 64)->nullable();
            $table->unsignedBigInteger('original_size_bytes')->nullable();
            $table->text('scan_confirmation_ciphertext')->nullable();
        });
        Schema::table('property_inspections', function (Blueprint $table): void {
            $table->string('permit_number', 100)->nullable();
        });
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION task_original_proof_guard() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
    IF TG_OP='UPDATE' AND (NEW.original_object_key,NEW.original_sha256,NEW.original_size_bytes,NEW.scan_confirmation_ciphertext) IS DISTINCT FROM (OLD.original_object_key,OLD.original_sha256,OLD.original_size_bytes,OLD.scan_confirmation_ciphertext) THEN
        RAISE EXCEPTION 'Original proof and confirmed observation are immutable' USING ERRCODE='23514';
    END IF;
    IF (NEW.original_object_key IS NULL) <> (NEW.original_sha256 IS NULL) OR (NEW.original_object_key IS NULL) <> (NEW.original_size_bytes IS NULL) THEN
        RAISE EXCEPTION 'Incomplete original proof metadata' USING ERRCODE='23514';
    END IF;
    RETURN NEW;
END; $$;
CREATE TRIGGER task_original_proof_guard BEFORE INSERT OR UPDATE ON documents FOR EACH ROW EXECUTE FUNCTION task_original_proof_guard();
SQL);
        Model::unguarded(function (): void {
            $ids = [];
            foreach (ImportRegistrySeeder::TASK_FIELDS as $field) {
                $record = ImportField::query()->firstOrCreate(['module' => 'task', 'canonical_field' => $field, 'version' => 1], ['data_type' => 'string', 'validation_schema' => ['required' => false, 'transforms' => ['exact', 'trim']]]);
                $ids[] = $record->id;
            }
            ImportTemplate::query()->firstOrCreate(['code' => 'task-v2', 'version' => 2], ['kind' => 'task', 'is_active' => true, 'schema_definition' => ['field_ids' => $ids, 'required' => ImportRegistrySeeder::TASK_REQUIRED, 'identity' => 'task_id', 'update' => 'mapped-fields-only', 'transforms' => ['exact', 'trim']]]);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        throw new RuntimeException('Forward-only: retain original evidence and versioned import contracts.');
    }
};
