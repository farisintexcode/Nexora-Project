<?php

use Database\Seeders\RiderFlowReferenceSeeder;
use Database\Seeders\RiderReferenceSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * The IWK code lists and the Task Update visit purpose behind the Rider task page. An assignment type that already
     * has an approved policy accepts the new purpose; one without a policy stays blocked.
     */
    public function up(): void
    {
        (new RiderFlowReferenceSeeder)->run();
        DB::table('reference_values')->insertOrIgnore(['public_id' => (string) Str::uuid7(), 'category' => 'visit_purpose', 'code' => 'task_update', 'label' => 'Task Update', 'is_active' => true, 'metadata' => json_encode(RiderReferenceSeeder::TASK_UPDATE_POLICY), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['street_sign' => 'Street (Sign Board)', 'premise_1' => 'Premise 1', 'premise_2' => 'Premise 2', 'meter' => 'Meter'] as $code => $label) {
            DB::table('reference_values')->insertOrIgnore(['public_id' => (string) Str::uuid7(), 'category' => 'image_category', 'code' => $code, 'label' => $label, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (DB::table('reference_values')->where('category', 'assignment_type')->get(['id', 'metadata']) as $type) {
            $metadata = json_decode($type->metadata, true);
            $purposes = $metadata['execution_policy']['purpose_codes'] ?? null;
            if (is_array($purposes) && ! in_array('task_update', $purposes, true)) {
                $metadata['execution_policy']['purpose_codes'][] = 'task_update';
                DB::table('reference_values')->where('id', $type->id)->update(['metadata' => json_encode($metadata), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        throw new RuntimeException('Forward-only: saved visits and inspections refer to these codes.');
    }
};
