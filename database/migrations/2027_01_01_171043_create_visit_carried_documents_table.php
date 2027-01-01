<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Submitted photos a Rider keeps while editing a submitted task. The photos themselves stay with the visit they were
     * taken on; a row here only adds one to the new visit, and removing it leaves the earlier submission unchanged.
     */
    public function up(): void
    {
        Schema::create('visit_carried_documents', function (Blueprint $table): void {
            $table->foreignId('activity_id')->constrained('collection_activities')->restrictOnDelete();
            $table->foreignId('document_id')->index()->constrained('documents')->restrictOnDelete();
            $table->primary(['activity_id', 'document_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_carried_documents');
    }
};
