<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Columns the Admin adds during review because the workbook does not have them, the values typed or filled in
     * for each row, and IWK details corrected after import. The workbook and the task's source snapshot stay unchanged.
     */
    public function up(): void
    {
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->text('added_columns_ciphertext')->nullable();
        });
        Schema::table('import_rows', function (Blueprint $table): void {
            $table->text('filled_values_ciphertext')->nullable();
            $table->index(['import_batch_id', 'source_key']);
        });
        Schema::table('tasks', function (Blueprint $table): void {
            $table->text('iwk_details_ciphertext')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropColumn('iwk_details_ciphertext');
        });
        Schema::table('import_rows', function (Blueprint $table): void {
            $table->dropIndex(['import_batch_id', 'source_key']);
            $table->dropColumn('filled_values_ciphertext');
        });
        Schema::table('import_batches', function (Blueprint $table): void {
            $table->dropColumn('added_columns_ciphertext');
        });
    }
};
