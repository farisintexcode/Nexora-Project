<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Customer data columns the Admin adds beyond the IWK task file layout. Values live with each task's details,
     * keyed by the column name, so a name is fixed once created; a column is switched off rather than deleted.
     */
    public function up(): void
    {
        Schema::create('task_custom_columns', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->timestampsTz(6);
            $table->string('name', 100);
            $table->string('normalized_name', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_custom_columns');
    }
};
