<?php

use App\Actions\Imports\FillMissingColumns;
use App\Actions\Imports\ImportWorkflow;
use App\Actions\Tasks\ManageCustomColumns;
use App\Actions\Tasks\UpdateTaskDetailsFromSheet;
use App\Enums\BatchStatus;
use App\Jobs\ProcessImport;
use App\Livewire\Admin\Imports\Index;
use App\Livewire\Admin\Imports\Review;
use App\Livewire\Admin\Tasks\Editor;
use App\Livewire\Rider\Tasks\Show;
use App\Models\AccountParty;
use App\Models\AssignmentBatch;
use App\Models\AuditLog;
use App\Models\DebtAccount;
use App\Models\Debtor;
use App\Models\ImportBatch;
use App\Models\ImportField;
use App\Models\ImportTemplate;
use App\Models\OutboxEvent;
use App\Models\ProcessedEvent;
use App\Models\Staff;
use App\Models\Task;
use App\Models\TaskAllocation;
use App\Models\TaskCustomColumn;
use App\Models\User;
use App\Services\Imports\ImportTargets;
use App\Services\Imports\MalwareScanner;
use App\Services\Imports\TaskUploadTemplate;
use App\Services\Imports\WorkbookReader;
use App\Services\Tasks\TaskDetailColumns;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\QueueManager;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xls;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(LazilyRefreshDatabase::class);

test('task Excel import retains meter permit and address values in the task source snapshot', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_name', 'address', 'meter_number'], ['FG001', 'AC0009', 'Synthetic imported person', '9 Imported Lane', '000O1I']])));
    $batch = ImportBatch::query()->sole();
    expect($batch->template->version)->toBe(3);
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    app(ImportWorkflow::class)->confirm($actor, $batch->refresh(), $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);
    $task = Task::query()->sole();
    expect($task->importedDetails())->toMatchArray(['meter_number' => '000O1I', 'address' => '9 Imported Lane'])
        ->and($task->importedDetails()['source_columns'])->toMatchArray(['ID' => 'FG001', 'bill no' => 'AC0009', 'New SAN' => '000O1I']);
    expect(DB::table('tasks')->where('id', $task->id)->value('source_snapshot_ciphertext'))->not->toContain('9 Imported Lane');
    $rider = User::factory()->for(Staff::factory()->create())->create();
    $rider->assignRole('Rider');
    TaskAllocation::factory()->create(['task_id' => $task->id, 'collector_id' => $rider->staff_id]);
    Livewire::actingAs($rider)->test(Show::class, ['task' => $task])->assertSet('data.site_address', '9 Imported Lane')->set('section', 'customer')->assertSee('000O1I');
});
beforeEach(function (): void {
    $this->withoutVite();
    $this->seed(DatabaseSeeder::class);
    config(['filesystems.disks.s3.bucket' => 'synthetic-imports']);
    Storage::fake('s3');
    $scanner = Mockery::mock(MalwareScanner::class);
    $scanner->shouldReceive('scan')->andReturnNull();
    app()->instance(MalwareScanner::class, $scanner);
});
/** Task workbooks must carry a balance; tests that are about something else get one added. */
function withBalance(array $rows): array
{
    return array_map(fn (array $row, int $index): array => [...$row, $index === 0 ? 'outstanding_balance' : '100.00'], $rows, array_keys($rows));
}
/**
 * Renames task field headers to the IWK workbook headers that fill them; customer_reference has no IWK column, it follows bill no.
 *
 * @param  array<int, array<int, string>>  $rows
 * @return array<int, array<int, string>>
 */
function iwk(array $rows): array
{
    $names = ['task_id' => 'ID', 'account_number' => 'bill no', 'customer_name' => 'Owner1', 'address' => 'Prop Addr1', 'postcode' => 'Post Code', 'meter_number' => 'New SAN', 'outstanding_balance' => 'Total Payable Amount', 'phone' => "Customer's Mobile No", 'email' => "Customer's Email"];
    $drop = array_keys($rows[0], 'customer_reference', true);

    return array_map(fn (array $row, int $index): array => array_values(array_map(fn (string $value): string => $index === 0 ? ($names[$value] ?? $value) : $value, array_diff_key($row, array_flip($drop)))), $rows, array_keys($rows));
}
function importFile(array $rows, string $format = 'xlsx', string $name = 'synthetic'): UploadedFile
{
    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Intake');
    $book->getActiveSheet()->fromArray($rows);
    $path = tempnam(sys_get_temp_dir(), 'import-fixture-');
    ($format === 'xls' ? new Xls($book) : new Xlsx($book))->save($path);
    $book->disconnectWorksheets();
    $file = new UploadedFile($path, $name.'.'.$format, null, null, true);

    return $file;
}
function stagedImport(User $actor, array $rows, string $kind = 'assignment_batch', string $format = 'xlsx', string $name = 'synthetic'): ImportBatch
{
    $file = importFile($rows, $format, $name);
    try {
        $batch = app(ImportWorkflow::class)->upload($actor, ['kind' => $kind, 'template_id' => ImportTemplate::query()->where('kind', $kind)->firstOrFail()->id], $file);
    } finally {
        @unlink($file->getRealPath());
    }
    app(ImportWorkflow::class)->scan($batch->id);
    $batch->refresh();
    expect($batch->status)->toBe('mapping');
    app(ImportWorkflow::class)->map($actor, $batch, 'Intake', 1);

    return $batch->refresh();
}
function mappedSelections(ImportBatch $batch): array
{
    return $batch->mappings()->get()->mapWithKeys(fn ($mapping) => [$mapping->id => ['field_id' => $mapping->selection() ?: 'ignore', 'transform' => 'exact']])->all();
}
function readyImport(User $actor, array $rows, string $kind = 'assignment_batch', string $name = 'synthetic'): ImportBatch
{
    $batch = stagedImport($actor, $rows, $kind, name: $name);
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));

    return $batch->refresh();
}

test('workbook preview is encrypted non-writing and commit is atomic replay safe and reconciled', function (): void {
    $actor = staffManager();
    $batch = readyImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000123', 'Synthetic Batch', 'domestic_dr', '2026-10-01', '2026-10-31'], ['000124', '', 'domestic_dr', '2026-10-01', '2026-10-31'], ['000123', 'Duplicate Batch', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    expect($batch->accepted_count)->toBe(1)->and($batch->rejected_count)->toBe(1)->and($batch->duplicate_count)->toBe(1);
    $this->assertDatabaseCount('assignment_batches', 0);
    expect(DB::table('import_rows')->value('raw_payload_ciphertext'))->not->toContain('Synthetic Batch');
    expect(DB::table('audit_logs')->where('module', 'M03')->count())->toBe(0);
    expect(Storage::disk('s3')->get($batch->source->object_key))->not->toContain('Synthetic');
    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);
    app(ImportWorkflow::class)->process($batch->id);
    $batch->refresh();
    expect($batch->status)->toBe('completed')->and($batch->processed_count)->toBe(1)->and($batch->failed_count)->toBe(0);
    expect(AssignmentBatch::query()->firstOrFail()->external_reference)->toBe('000123');
    $this->assertDatabaseCount('assignment_batches', 1);
    $this->assertDatabaseCount('notifications', 1);
    expect($batch->rows()->where('state', 'processed')->firstOrFail()->target_assignment_batch_id)->not->toBeNull();
});

test('batch imports use existing validations preserve identifiers and cannot commit stale target revisions', function (): void {
    $actor = staffManager();
    $rows = [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000001', 'Synthetic Batch', 'domestic_dr', '2026-10-01', '2026-10-31']];
    $batch = readyImport($actor, $rows, 'assignment_batch');
    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);
    $target = AssignmentBatch::query()->firstOrFail();
    expect($target->external_reference)->toBe('000001');
    $rows[1][1] = 'Updated batch';
    $update = readyImport($actor, $rows, 'assignment_batch', 'synthetic-update');
    $target->name = 'Concurrent edit';
    $target->lock_version++;
    $target->save();
    app(ImportWorkflow::class)->confirm($actor, $update, $update->mapping_digest);
    app(ImportWorkflow::class)->process($update->id);
    expect($update->refresh()->status)->toBe('failed')->and($target->refresh()->name)->toBe('Concurrent edit');
    app(ImportWorkflow::class)->retry($actor, $update);
    app(ImportWorkflow::class)->process($update->id);
    expect($update->refresh()->failed_count)->toBe(1)->and(AssignmentBatch::query()->count())->toBe(1);
});

test('matching reordered normalized headers preserves exact values and profiles are immutable new versions', function (): void {
    $actor = staffManager();
    $batch = stagedImport($actor, [["\xEF\xBB\xBFNAME", 'Type Code', 'External Reference', 'Start Date', 'Due Date', 'Unused'], ['Synthetic Batch', 'domestic_dr', '000007', '2026-10-01', '2026-10-31', 'secret unused value']]);
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    $batch->refresh();
    $one = app(ImportWorkflow::class)->profile($actor, $batch, 'Synthetic Source');
    $two = app(ImportWorkflow::class)->profile($actor, $batch, 'Synthetic Source');
    expect($one->version)->toBe(1)->and($two->version)->toBe(2)->and($two->mapping_definition)->toBe($one->mapping_definition);
    expect(fn () => DB::transaction(fn () => DB::table('import_mapping_profiles')->where('id', $one->id)->update(['name' => 'Overwritten'])))->toThrow(QueryException::class);
    app(ImportWorkflow::class)->map($actor, $batch, 'Intake', 1, $two->id);
    expect($batch->mappings()->where('match_method', 'profile')->count())->toBe(6);
});

test('unresolved required and duplicate target mappings are rejected before row writes', function (): void {
    $actor = staffManager();
    $batch = stagedImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date', 'name'], ['A1', 'Synthetic Batch', 'domestic_dr', '2026-10-01', '2026-10-31', 'Second Name']]);
    $selections = mappedSelections($batch);
    $last = $batch->mappings()->latest('source_column_index')->firstOrFail();
    expect($last->field_id)->toBeNull();
    $selections[$last->id]['field_id'] = (string) ImportField::query()->where('module', 'assignment_batch')->where('canonical_field', 'name')->firstOrFail()->id;
    expect(fn () => app(ImportWorkflow::class)->preview($actor, $batch, $selections))->toThrow(ValidationException::class);
    $this->assertDatabaseCount('assignment_batches', 0);
});

test('headers without a known name or alias stay unmatched for review', function (): void {
    $actor = staffManager();
    $batch = stagedImport($actor, [['Mystery Column', 'external_reference', 'name', 'type_code'], ['x', 'A1', 'Synthetic Batch', 'domestic_dr']]);
    $mapping = $batch->mappings()->orderBy('source_column_index')->firstOrFail();
    expect($mapping->field_id)->toBeNull()->and($mapping->match_method)->toBe('unmatched');
});

test('scanner rejection and scanner unavailability fail closed without parsing or staging', function (string $failure): void {
    $actor = staffManager();
    $scanner = Mockery::mock(MalwareScanner::class);
    $scanner->shouldReceive('scan')->once()->andThrow(new RuntimeException($failure));
    app()->instance(MalwareScanner::class, $scanner);
    $file = importFile([['name'], ['Synthetic']]);
    try {
        $batch = app(ImportWorkflow::class)->upload($actor, ['kind' => 'assignment_batch', 'template_id' => ImportTemplate::query()->where('kind', 'assignment_batch')->value('id')], $file);
    } finally {
        @unlink($file->getRealPath());
    }
    app(ImportWorkflow::class)->scan($batch->id);
    expect($batch->refresh()->status)->toBe('failed')->and($batch->source->scan_status)->toBe($failure === 'malware_detected' ? 'rejected' : 'error');
    expect($batch->rows()->count())->toBe(0);
    $this->assertDatabaseCount('assignment_batches', 0);
})->with(['malware_detected', 'scanner_unavailable']);

test('source tampering is detected and formulas are never evaluated', function (): void {
    $actor = staffManager();
    $batch = stagedImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000123', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    Storage::disk('s3')->put($batch->source->object_key, Crypt::encryptString('tampered'));
    expect(fn () => app(ImportWorkflow::class)->map($actor, $batch, 'Intake', 1))->toThrow(RuntimeException::class);
    $file = importFile([['name'], ['=1+1']]);
    try {
        expect(fn () => app(WorkbookReader::class)->read($file->getRealPath(), 'Intake', 1))->toThrow(RuntimeException::class, 'formulas_not_allowed');
    } finally {
        @unlink($file->getRealPath());
    }
});

test('XLS files and bounded workbook limits use the validated parser', function (): void {
    $actor = staffManager();
    $batch = stagedImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000007', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']], 'assignment_batch', 'xls');
    expect($batch->rows()->firstOrFail()->raw_payload_ciphertext[1])->toBe('000007');
    config(['imports.max_rows' => 0]);
    $file = importFile([['name'], ['Synthetic']]);
    try {
        expect(fn () => app(WorkbookReader::class)->read($file->getRealPath(), 'Intake', 1))->toThrow(RuntimeException::class);
    } finally {
        @unlink($file->getRealPath());
    }
});

test('permission revocation is checked again during queued execution', function (): void {
    $actor = staffManager();
    $batch = readyImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000123', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    $actor->syncRoles([]);
    app(ImportWorkflow::class)->process($batch->id);
    expect($batch->refresh()->status)->toBe('failed')->and($batch->failed_count)->toBe(1);
    $this->assertDatabaseCount('assignment_batches', 0);
    $this->actingAs($actor)->get(route('admin.imports.review', $batch))->assertForbidden();
});

test('read only and rider access cannot map or confirm', function (): void {
    $actor = staffManager();
    $batch = readyImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000123', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    $actor->removeRole('Admin')->givePermissionTo(['admin.access', 'imports.view']);
    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->call('confirm')->assertForbidden();
    $rider = User::factory()->create();
    $rider->assignRole('Rider');
    $this->actingAs($rider)->get(route('admin.imports.index'))->assertForbidden();
});

test('exact preview confirmation and immutable payload prevent silent mapping changes', function (): void {
    $actor = staffManager();
    $batch = readyImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000123', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    expect(fn () => app(ImportWorkflow::class)->confirm($actor, $batch, str_repeat('0', 64)))->toThrow(ValidationException::class);
    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    $row = $batch->rows()->firstOrFail();
    expect(fn () => DB::transaction(fn () => DB::table('import_rows')->where('id', $row->id)->update(['raw_payload_ciphertext' => 'changed'])))->toThrow(QueryException::class);
    expect(fn () => DB::transaction(fn () => DB::table('import_column_mappings')->where('import_batch_id', $batch->id)->delete()))->toThrow(QueryException::class);
    expect(fn () => app(ImportWorkflow::class)->map($actor, $batch, 'Intake', 1))->toThrow(ValidationException::class);
});

test('outbox queue publication is durable and worker replay records one checkpoint', function (): void {
    $actor = staffManager();
    $file = importFile([['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['A1', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    try {
        $batch = app(ImportWorkflow::class)->upload($actor, ['kind' => 'assignment_batch', 'template_id' => ImportTemplate::query()->where('kind', 'assignment_batch')->value('id')], $file);
    } finally {
        @unlink($file->getRealPath());
    }
    Queue::fake();
    $this->artisan('imports:dispatch')->assertSuccessful();
    Queue::assertPushed(ProcessImport::class, 1);
    $event = OutboxEvent::query()->where('aggregate_id', $batch->id)->firstOrFail();
    expect($event->dispatched_at)->not->toBeNull();
    (new ProcessImport($event->id))->handle(app(ImportWorkflow::class));
    (new ProcessImport($event->id))->handle(app(ImportWorkflow::class));
    expect(ProcessedEvent::query()->where('event_key', $event->event_key)->count())->toBe(1)->and($batch->refresh()->status)->toBe('mapping');
});

test('cancellation reconciles outstanding rows and the review never exposes sensitive source data', function (): void {
    $actor = staffManager();
    $batch = readyImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000123', 'Sensitive Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    app(ImportWorkflow::class)->cancel($actor, $batch);
    app(ImportWorkflow::class)->process($batch->id);
    expect($batch->refresh()->status)->toBe('cancelled')->and($batch->failed_count)->toBe(1);
    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->set('tab', 'rows')->assertSee('Cancelled')->assertDontSee('Sensitive Person')->assertDontSeeHtml('downloadErrors');
    $this->assertDatabaseCount('assignment_batches', 0);
    expect(AuditLog::query()->where('module', 'M04')->get()->toJson())->not->toContain('Sensitive Person', '000123');
});

test('import register and review render without exposing raw staged payloads', function (): void {
    $actor = staffManager();
    $batch = readyImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000123', 'Sensitive Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    $this->actingAs($actor)->get(route('admin.imports.index'))->assertOk()->assertSee('Excel imports');
    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->set('tab', 'rows')->assertDontSee('000123')->assertDontSee('Sensitive Person');
});

test('duplicate upload returns the existing review and failed frozen imports permit a separate fresh review', function (): void {
    $actor = staffManager();
    $file = importFile([['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['A1', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    $input = ['kind' => 'assignment_batch', 'template_id' => ImportTemplate::query()->where('kind', 'assignment_batch')->value('id')];
    try {
        $one = app(ImportWorkflow::class)->upload($actor, $input, $file);
        $two = app(ImportWorkflow::class)->upload($actor, $input, $file);
        expect($two->id)->toBe($one->id);
        $this->assertDatabaseCount('documents', 1);
        app(ImportWorkflow::class)->scan($one->id);
        app(ImportWorkflow::class)->map($actor, $one, 'Intake', 1);
        app(ImportWorkflow::class)->preview($actor, $one, mappedSelections($one));
        app(ImportWorkflow::class)->confirm($actor, $one, $one->refresh()->mapping_digest);
        app(ImportWorkflow::class)->interrupted($one->id);
        $fresh = app(ImportWorkflow::class)->upload($actor, $input, $file);
        expect($fresh->id)->not->toBe($one->id)->and($fresh->status)->toBe('uploaded')->and($one->refresh()->confirmed_at)->not->toBeNull();
    } finally {
        @unlink($file->getRealPath());
    }
});

test('database blocks mismatched import target links and immutable document source mutation', function (): void {
    $actor = staffManager();
    $batch = stagedImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['A1', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    expect(fn () => DB::transaction(fn () => DB::table('documents')->where('id', $batch->source_document_id)->update(['sha256' => str_repeat('0', 64)])))->toThrow(QueryException::class);
    $task = Task::factory()->create();
    expect(fn () => DB::transaction(fn () => DB::table('import_rows')->where('import_batch_id', $batch->id)->update(['target_task_id' => $task->id])))->toThrow(QueryException::class);
});

test('unsafe archive external relationships are rejected before workbook parsing', function (): void {
    $file = importFile([['name'], ['Synthetic']]);
    try {
        $zip = new ZipArchive;
        $zip->open($file->getRealPath());
        $zip->addFromString('xl/externalLinks/_rels/externalLink1.xml.rels', '<Relationship TargetMode="External" Target="https://example.test"/>');
        $zip->close();
        expect(fn () => app(WorkbookReader::class)->inspect($file->getRealPath()))->toThrow(RuntimeException::class);
    } finally {
        @unlink($file->getRealPath());
    }
});

test('archived parent batches block import retries until explicitly reopened', function (): void {
    $actor = staffManager();
    $parent = AssignmentBatch::factory()->create();
    $job = ImportBatch::factory()->create(['assignment_batch_id' => $parent->id, 'status' => 'failed']);
    $parent->status = BatchStatus::Archived;
    $parent->save();
    expect(fn () => app(ImportWorkflow::class)->retry($actor, $job))->toThrow(ValidationException::class);
    expect($job->refresh()->status)->toBe('failed');
});

test('queue publication failures keep the outbox pending and return an actionable command failure', function (): void {
    ImportBatch::factory()->create();
    $event = new OutboxEvent;
    $event->forceFill(['event_key' => (string) Str::uuid7(), 'event_type' => 'import.scan', 'aggregate_type' => 'import', 'aggregate_id' => ImportBatch::query()->value('id'), 'payload' => ['phase' => 'scan'], 'available_at' => now()])->save();
    $manager = Mockery::mock(QueueManager::class);
    $manager->shouldReceive('connection')->andThrow(new RuntimeException('Synthetic queue failure'));
    app()->instance('queue', $manager);
    $this->artisan('imports:dispatch')->assertFailed();
    expect($event->refresh()->dispatched_at)->toBeNull()->and($event->attempts)->toBe(1)->and($event->last_error)->not->toContain('Synthetic');
});

test('task workbooks create import-origin tasks under the selected assignment after review', function (): void {
    $actor = staffManager();
    $assignment = AssignmentBatch::factory()->create();
    $party = AccountParty::factory()->create();
    $reference = $party->customer->customer_reference;
    $accountNumber = $party->account->account_number;
    $template = ImportTemplate::query()->where('kind', 'task')->firstOrFail();
    $file = importFile(withBalance([['task_id', 'account_number', 'customer_reference', 'priority_code', 'instructions'], ['FG001', $accountNumber, $reference, 'high', 'Call first'], ['FG002', 'MISSING', 'NO-SUCH-CUSTOMER', '', '']]));
    $batch = app(ImportWorkflow::class)->upload($actor, ['kind' => 'task', 'template_id' => $template->id, 'assignment_batch_id' => $assignment->id], $file);
    @unlink($file->getRealPath());
    app(ImportWorkflow::class)->scan($batch->id);
    app(ImportWorkflow::class)->map($actor, $batch->refresh(), 'Intake', 1);
    app(ImportWorkflow::class)->preview($actor, $batch->refresh(), mappedSelections($batch->refresh()));
    $batch->refresh();
    expect($batch->accepted_count)->toBe(1)->and($batch->rejected_count)->toBe(1);
    $this->assertDatabaseCount('tasks', 0);
    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);
    $task = Task::query()->sole();
    $row = $batch->rows()->where('state', 'processed')->sole();
    expect($task->assignment_batch_id)->toBe($assignment->id)
        ->and($task->type_code)->toBe($assignment->type_code)
        ->and($task->origin_code)->toBe('import')
        ->and($task->source_import_row_id)->toBe($row->id)
        ->and($task->source_task_id)->toBe('FG001')
        ->and($task->source_task_number)->toBe(1)
        ->and($task->priority_code)->toBe('high')
        ->and($task->work_status)->toBe('unstarted')
        ->and($row->target_task_id)->toBe($task->id);
});

test('task rows are rejected when the account already has an open task in the assignment', function (): void {
    $actor = staffManager();
    $assignment = AssignmentBatch::factory()->create();
    $party = AccountParty::factory()->create();
    Task::factory()->create(['assignment_batch_id' => $assignment->id, 'debt_account_id' => $party->debt_account_id, 'customer_id' => $party->debtor_id]);
    $batch = new ImportBatch;
    $batch->forceFill(['kind' => 'task', 'assignment_batch_id' => $assignment->id]);
    expect(fn () => app(ImportTargets::class)->prepare($actor, $batch, ['task_id' => 'FG900', 'outstanding_balance' => '100.00', 'account_number' => $party->account->account_number, 'customer_reference' => $party->customer->customer_reference]))
        ->toThrow(ValidationException::class);
});

test('upload task page lists active assignments and fills type and date from the selection', function (): void {
    $active = AssignmentBatch::factory()->create(['name' => 'Selectable assignment', 'start_date' => '2026-11-02', 'due_date' => '2026-11-03']);
    AssignmentBatch::factory()->create(['name' => 'Hidden assignment', 'status' => BatchStatus::Archived, 'archived_at' => now()]);
    Livewire::actingAs(staffManager())->test(Index::class)
        ->assertSee($active->refresh()->assignment_code.' - Selectable assignment')
        ->assertDontSee('Hidden assignment')
        ->assertDontSee('Target contract')
        ->set('data.assignment_batch_id', (string) $active->id)
        ->assertSee('02 Nov 2026 - 03 Nov 2026')
        ->call('uploadWorkbook')
        ->assertHasErrors(['file']);
});

test('upload task history filters by the uploaded date calendar', function (): void {
    $actor = staffManager();
    $batch = stagedImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['A1', 'Synthetic Batch', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    $today = $batch->created_at->timezone('Asia/Kuala_Lumpur')->toDateString();

    Livewire::actingAs($actor)->test(Index::class)
        ->assertSee('Uploaded Date')
        ->assertDontSee('Uploaded from')
        ->assertDontSee('Assignment batch')
        ->assertSee('Assignment')
        ->set('from', '2000-01-01')->set('until', '2000-01-02')
        ->assertSee('No imports yet')
        ->set('from', $today)->set('until', $today)
        ->assertDontSee('No imports yet');
});

test('upload task history filters by status and labels the column as status', function (): void {
    $actor = staffManager();
    stagedImport($actor, [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['A1', 'Synthetic Batch', 'domestic_dr', '2026-10-01', '2026-10-31']]);

    Livewire::actingAs($actor)->test(Index::class)
        ->assertSeeInOrder(['File', 'Status', 'Reconciliation'])
        ->assertSee('synthetic.xlsx')
        ->assertSeeHtml('bg-violet-600')
        ->set('status', 'completed')
        ->assertDontSee('synthetic.xlsx')
        ->set('status', 'mapping')
        ->assertSee('synthetic.xlsx');
});

test('the upload page sends a workbook through to review', function (): void {
    config(['imports.disk' => 'local', 'imports.scan_required' => false]);
    Storage::fake('local');
    $assignment = AssignmentBatch::factory()->create();
    $path = importFile(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'Synthetic Person']]))->getRealPath();
    $file = UploadedFile::fake()->createWithContent('tasks.xlsx', file_get_contents($path));
    @unlink($path);

    Livewire::actingAs(staffManager())->test(Index::class)
        ->set('data.assignment_batch_id', (string) $assignment->id)
        ->set('file', $file)
        ->call('uploadWorkbook')
        ->assertHasNoErrors()
        ->assertRedirect(route('admin.imports.review', ImportBatch::query()->sole()));
});

test('no page action uses a name the browser side of Livewire reserves', function (): void {
    $reserved = ['upload', 'uploadMultiple', 'removeUpload', 'cancelUpload', 'set', 'get', 'call', 'commit', 'watch', 'refresh', 'on', 'hook', 'dispatch', 'entangle', 'intercept'];
    $actions = collect(File::allFiles(app_path('Livewire')))
        ->flatMap(fn ($file) => preg_match_all('/public function (\w+)\(/', $file->getContents(), $matches) ? $matches[1] : []);

    expect($actions->intersect($reserved)->values()->all())->toBe([]);
});

function uploadToPage(User $actor, array $rows, string $name = 'tasks.xlsx')
{
    config(['imports.disk' => 'local', 'imports.scan_required' => false]);
    Storage::fake('local');
    $path = importFile($rows)->getRealPath();
    $file = UploadedFile::fake()->createWithContent($name, file_get_contents($path));
    @unlink($path);

    return Livewire::actingAs($actor)->test(Index::class)
        ->set('data.assignment_batch_id', (string) AssignmentBatch::factory()->create()->id)
        ->set('file', $file)
        ->call('uploadWorkbook');
}

test('only the ID column is required and real source columns are preserved', function (): void {
    $actor = staffManager();
    uploadToPage($actor, [
        ['ID', 'Owner1', 'bill no', 'New SAN', 'Prop Addr1', 'Post Code', 'State', 'Total Payable Amount', 'IWK Special Instruction'],
        ['001', 'Synthetic Real Customer', 'BX123456', '10512345678', '7 Real Road', '70200', 'NEGERI SEMBILAN', '254.50', 'Advise the customer to settle.'],
    ], 'real-task-file.xlsx');
    $batch = ImportBatch::query()->sole();
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    $batch->refresh();

    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);
    $task = Task::query()->sole();

    expect($task->source_task_id)->toBe('001')
        ->and($task->account->account_number)->toBe('BX123456')
        ->and($task->customer->customer_reference)->toBe('BX123456')
        ->and($task->importedDetails()['source_columns']['Owner1'])->toBe('Synthetic Real Customer');
});

test('a full IWK workbook maps every one of its columns to the target of the same name', function (): void {
    $page = uploadToPage(staffManager(), [TaskUploadTemplate::COLUMNS, ['001', ...array_fill(0, count(TaskUploadTemplate::COLUMNS) - 1, 'value')]], 'iwk-full.xlsx');

    $page->assertHasNoErrors();
    $batch = ImportBatch::query()->sole();
    $mappings = $batch->mappings()->orderBy('source_column_index')->get();
    expect($batch->status)->toBe('mapping')
        ->and($mappings)->toHaveCount(104)
        ->and($mappings->every(fn ($mapping): bool => $mapping->match_method === 'canonical'))->toBeTrue()
        ->and($mappings->map(fn ($mapping): string => ImportField::query()->findOrFail($mapping->field_id)->canonical_field)->all())
        ->toBe(['task_id', ...array_slice(TaskUploadTemplate::COLUMNS, 1)]);
});

test('the review target list shows every IWK column in file order and locks the ID column', function (): void {
    $actor = staffManager();
    uploadToPage($actor, [['ID', 'Owner1', 'LA Name', 'LA_Name'], ['FG001', 'Synthetic Person', 'MB SEREMBAN', 'Synthetic LA']]);
    $batch = ImportBatch::query()->sole();

    $page = Livewire::actingAs($actor)->test(Review::class, ['import' => $batch]);
    $page->assertSeeInOrder(['ID *', 'Exclude', "IWK's Special Instruction", 'LA Name', 'bill no', 'LA_Name', 'Reason if copy bill not scan via DCA Tracking system'], false)
        ->assertSee('ID is always the task ID and cannot be changed.');
    expect($batch->mappings()->orderBy('source_column_index')->get()->map(fn ($mapping): string => ImportField::query()->findOrFail($mapping->field_id)->canonical_field)->all())
        ->toBe(['task_id', 'Owner1', 'LA Name', 'LA_Name']);
});

test('the ID column stays the task ID even when a different target is submitted for it', function (): void {
    $actor = staffManager();
    uploadToPage($actor, [['ID', 'bill no', 'Owner1'], ['FG001', 'BX638405', 'Synthetic Person']]);
    $batch = ImportBatch::query()->sole();
    $selections = mappedSelections($batch);
    $idMapping = $batch->mappings()->where('source_column_index', 1)->sole();
    $selections[$idMapping->id] = ['field_id' => 'ignore', 'transform' => 'trim'];

    app(ImportWorkflow::class)->preview($actor, $batch, $selections);

    expect($idMapping->refresh()->field_id)->toBe(taskFieldId('task_id'))
        ->and($idMapping->is_ignored)->toBeFalse()
        ->and($batch->refresh()->accepted_count)->toBe(1);
});

test('a workbook wider than the column limit fails with a size message', function (): void {
    config(['imports.max_columns' => 3]);
    $page = uploadToPage(staffManager(), [['ID', 'A', 'B', 'C'], ['001', '1', '2', '3']], 'too-wide.xlsx');

    $page->assertHasErrors(['file'])->assertSee('This workbook is too large');
});

test('a workbook without the required columns fails straight away with a message and stays out of history', function (): void {
    $actor = staffManager();
    $page = uploadToPage($actor, [['Colour'], ['Blue']], 'wrong-columns.xlsx');

    $page->assertHasErrors(['file'])->assertNoRedirect()->assertSee('Missing required columns: task_id')->assertDontSee('wrong-columns.xlsx');
    expect(ImportBatch::query()->sole()->status)->toBe('failed');
    $this->assertDatabaseCount('tasks', 0);
});

test('a good workbook is scanned and mapped straight away and shows a success message', function (): void {
    $page = uploadToPage(staffManager(), withBalance([['task_id', 'account_number', 'customer_reference'], ['FG001', 'A1', 'C1']]));

    $batch = ImportBatch::query()->sole();
    $page->assertHasNoErrors()->assertRedirect(route('admin.imports.review', $batch));
    expect($batch->status)->toBe('mapping')->and($batch->mappings()->count())->toBe(4)->and(session('status'))->toContain('Excel file uploaded');
});

test('a failed or cancelled workbook can be uploaded again', function (): void {
    $actor = staffManager();
    $assignment = AssignmentBatch::factory()->create();
    config(['imports.disk' => 'local', 'imports.scan_required' => false]);
    Storage::fake('local');
    $file = importFile([['task_id', 'account_number', 'customer_reference'], ['FG001', 'A1', 'C1']]);
    $input = ['kind' => 'task', 'template_id' => ImportTemplate::query()->where('kind', 'task')->value('id'), 'assignment_batch_id' => $assignment->id];
    try {
        $first = app(ImportWorkflow::class)->upload($actor, $input, $file);
        app(ImportWorkflow::class)->cancel($actor, $first);
        $second = app(ImportWorkflow::class)->upload($actor, $input, $file);
    } finally {
        @unlink($file->getRealPath());
    }

    expect($second->id)->not->toBe($first->id)->and($first->refresh()->status)->toBe('cancelled');
});

test('import history searches file names and only lists successful uploads', function (): void {
    $actor = staffManager();
    $assignment = AssignmentBatch::factory()->create();
    config(['imports.disk' => 'local', 'imports.scan_required' => false]);
    Storage::fake('local');
    $input = ['kind' => 'task', 'template_id' => ImportTemplate::query()->where('kind', 'task')->value('id'), 'assignment_batch_id' => $assignment->id];
    foreach (['january_tasks.xlsx' => 'J1', 'february-tasks.xlsx' => 'F1'] as $name => $id) {
        $path = importFile([['task_id', 'account_number', 'customer_reference'], [$id, $id, $id]])->getRealPath();
        app(ImportWorkflow::class)->upload($actor, $input, UploadedFile::fake()->createWithContent($name, file_get_contents($path)));
        @unlink($path);
    }

    Livewire::actingAs($actor)->test(Index::class)
        ->assertSee('january_tasks.xlsx')->assertSee('february-tasks.xlsx')
        ->assertDontSee('Filter import type')->assertDontSee('Filter state')->assertDontSee('Contract')
        ->assertSeeInOrder(['Note:', 'Only the ID column is required', 'cannot be changed'])
        ->set('search', 'JANUARY')
        ->assertSee('january_tasks.xlsx')->assertDontSee('february-tasks.xlsx')
        ->set('search', '%')
        ->assertDontSee('january_tasks.xlsx');
});

test('the review summary shows plain upload details without technical fingerprints', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'Synthetic Person']])), 'january_tasks.xlsx');
    $batch = ImportBatch::query()->sole();

    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])
        ->set('tab', 'summary')
        ->assertSeeInOrder(['Excel File Name', 'january_tasks.xlsx', 'Assignment', $batch->assignment->name, 'Uploaded by', $actor->name])
        ->assertSee('Next step: open Column mapping')
        ->assertDontSee('task-v1')
        ->assertDontSee('fingerprint')
        ->assertDontSee('Malware scan')
        ->assertDontSee($batch->content_sha256);
});

test('the review explains suggestions and shows audit as a timeline without errors or remapping controls', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'Synthetic Person']])));
    $batch = ImportBatch::query()->sole();
    session()->flush();

    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])
        ->assertDontSeeHtml('Errors</button>')
        ->assertSeeInOrder(['Exact name:', 'Known alias:', 'Chosen manually:', 'Choose a field:'])
        ->assertDontSee('Auto-map columns')
        ->assertDontSee('Worksheet')
        ->assertDontSee('Each target can appear once')
        ->set('tab', 'rows')
        ->assertDontSee('Download redacted errors CSV')
        ->set('tab', 'audit')
        ->assertSee('Import uploaded')
        ->assertSee($actor->name);
});

test('row preview lists key task fields on one line and keeps the rest masked behind view all', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_name', 'postcode'], ['FG001', 'ACC-998877', 'Synthetic Person', '40100']])));
    $batch = ImportBatch::query()->sole();
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));

    $page = Livewire::actingAs($actor)->test(Review::class, ['import' => $batch->refresh()])
        ->set('tab', 'rows')
        ->assertSeeInOrder(['Row', 'Status', 'Task ID', 'Account No', 'Customer', 'Outstanding', 'Validation', 'View all', 'Customer Reference', 'Postcode'])
        ->assertDontSee('Masked before')
        ->assertDontSee('ACC-998877')
        ->assertDontSee('Synthetic Person')
        ->assertDontSee('40100');

    expect($page->html())->toContain('AC•••77', 'Sy•••on', '40•••00');
});

test('review actions use the app dialog instead of a browser confirm', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'Synthetic Person']])));
    $batch = ImportBatch::query()->sole();
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));

    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch->refresh()])
        ->assertSee('Confirm ticked rows?')
        ->assertSee('Cancel this import?')
        ->assertDontSeeHtml('wire:confirm');
});

test('a commit with failed rows warns instead of reporting success and a retry confirms it was queued', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'Synthetic Person']])));
    $batch = ImportBatch::query()->sole();
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    Task::factory()->create(['assignment_batch_id' => $batch->assignment_batch_id, 'source_task_number' => 1]);
    session()->flush();

    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch->refresh()])
        ->call('confirm')
        ->assertSee('Needs attention')
        ->assertSee('0 tasks created. 1 row failed. See Row preview.')
        ->assertDontSeeHtml('feedback-title')
        ->call('retry')
        ->assertSee('Retry queued with the same column mapping.');
});

test('committing on the sync queue creates the tasks and reports how many', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'Synthetic Person']])));
    $batch = ImportBatch::query()->sole();
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));

    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch->refresh()])->call('confirm')->assertHasNoErrors()->assertSee('1 task created.');

    expect($batch->refresh()->status)->toBe('completed');
    $this->assertDatabaseCount('tasks', 1);
});

test('a repeated new customer only needs its name on the first row', function (): void {
    $actor = staffManager();
    $batch = scannedTaskImport($actor, [
        ['task_id', 'account_number', 'customer_reference', 'customer_name'],
        ['FG001', 'NEW-A', 'REF-NEW', 'Synthetic First'],
        ['FG002', 'NEW-B', 'REF-NEW', ''],
        ['FG003', 'NEW-C', 'REF-OTHER', ''],
    ]);
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    expect($batch->refresh()->accepted_count)->toBe(2)->and($batch->rejected_count)->toBe(1);
    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);

    expect($batch->refresh()->processed_count)->toBe(2)
        ->and(Debtor::query()->where('customer_reference', 'REF-NEW')->sole()->display_name_ciphertext)->toBe('Synthetic First');
    $this->assertDatabaseCount('tasks', 2);
});

test('the template matches the published task contract and has no rows that could become tasks', function (): void {
    $path = app(TaskUploadTemplate::class)->write();
    try {
        $info = app(WorkbookReader::class)->inspect($path);
        $headers = app(WorkbookReader::class)->read($path, 'Tasks', 1)[1];
    } finally {
        @unlink($path);
    }
    $template = ImportTemplate::query()->where('kind', 'task')->where('is_active', true)->orderByDesc('version')->firstOrFail();
    $fields = collect($template->schema_definition['field_ids'])->map(fn (int $id): string => ImportField::query()->findOrFail($id)->canonical_field);

    expect(collect($info)->pluck('worksheetName')->all())->toBe(['Tasks', 'Guide'])
        ->and($info[0]['totalRows'])->toBe(1)
        ->and(array_values($headers))->toBe(TaskUploadTemplate::COLUMNS)
        ->and($fields->map(fn (string $field): string => $field === 'task_id' ? 'ID' : $field)->all())->toBe(TaskUploadTemplate::COLUMNS)
        ->and($template->schema_definition['required'])->toBe(['task_id'])
        ->and(TaskUploadTemplate::REQUIRED)->toBe(['ID']);
});

test('a filled-in template uploads and creates tasks with its leading zeros intact', function (): void {
    $actor = staffManager();
    $path = app(TaskUploadTemplate::class)->write();
    $book = IOFactory::load($path);
    $book->setActiveSheetIndexByName('Tasks');
    $values = ['ID' => 'FG001', 'bill no' => '000123', 'New SAN' => '0001234567', 'Owner1' => 'Synthetic Person', "Customer's Mobile No" => '0123456789', "Customer's Email" => 'person@example.test', 'Total Payable Amount' => '1,234.50', 'Prop Addr1' => '1 Road', 'Post Code' => '00501', 'State' => 'Kuala Lumpur', "IWK's Special Instruction" => 'Call first', 'Owner1 NRIC' => '011122334455'];
    $book->getActiveSheet()->fromArray(array_map(fn (string $column): ?string => $values[$column] ?? null, TaskUploadTemplate::COLUMNS), null, 'A2');
    (new Xlsx($book))->save($path);
    $book->disconnectWorksheets();
    config(['imports.disk' => 'local', 'imports.scan_required' => false]);
    Storage::fake('local');
    $file = UploadedFile::fake()->createWithContent(TaskUploadTemplate::FILE_NAME, file_get_contents($path));
    @unlink($path);

    Livewire::actingAs($actor)->test(Index::class)
        ->set('data.assignment_batch_id', (string) AssignmentBatch::factory()->create()->id)
        ->set('file', $file)
        ->call('uploadWorkbook')
        ->assertHasNoErrors();
    $batch = ImportBatch::query()->sole();
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    app(ImportWorkflow::class)->confirm($actor, $batch->refresh(), $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);

    $task = Task::query()->sole();
    expect($task->source_task_id)->toBe('FG001')
        ->and($task->account->account_number)->toBe('000123')
        ->and($task->account->property->postcode)->toBe('00501')
        ->and($task->account->property->state_code)->toBe('kuala_lumpur')
        ->and($task->special_instruction_ciphertext)->toBe('Call first')
        ->and($task->importedDetails()['meter_number'])->toBe('0001234567')
        ->and($task->importedDetails()['source_columns']['Owner1 NRIC'])->toBe('011122334455')
        ->and($task->latestBalance->outstandingCents())->toBe(123450)
        ->and($task->latestBalance->source_code)->toBe('import')
        ->and($task->customer->contacts()->pluck('kind_code')->sort()->values()->all())->toBe(['email', 'mobile']);
    expect(DB::table('financial_snapshots')->value('outstanding_balance_ciphertext'))->not->toContain('1234');
});

test('admins who can upload can download the template and others cannot', function (): void {
    Livewire::actingAs(staffManager())->test(Index::class)
        ->assertSee('Download Excel template')
        ->call('downloadTemplate')
        ->assertFileDownloaded(TaskUploadTemplate::FILE_NAME);

    $viewer = User::factory()->create();
    $viewer->givePermissionTo(['admin.access', 'imports.view']);
    Livewire::actingAs($viewer)->test(Index::class)->assertDontSee('Download Excel template')->call('downloadTemplate')->assertForbidden();
});

test('upload task requires an assignment', function (): void {
    Livewire::actingAs(staffManager())->test(Index::class)->call('uploadWorkbook')->assertHasErrors(['data.assignment_batch_id', 'file']);
});

test('workbooks can use encrypted local storage and skip the scan when it is not required', function (): void {
    config(['imports.disk' => 'local', 'imports.scan_required' => false]);
    Storage::fake('local');
    $scanner = Mockery::mock(MalwareScanner::class);
    $scanner->shouldNotReceive('scan');
    app()->instance(MalwareScanner::class, $scanner);
    $batch = stagedImport(staffManager(), [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['A1', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    expect($batch->source->disk)->toBe('local')
        ->and($batch->source->scan_status)->toBe('skipped')
        ->and(Storage::disk('local')->get($batch->source->object_key))->not->toContain('Synthetic');
});

test('production always scans workbooks even when the scan is configured as optional', function (): void {
    config(['imports.disk' => 'local', 'imports.scan_required' => false]);
    Storage::fake('local');
    $scanner = Mockery::mock(MalwareScanner::class);
    $scanner->shouldReceive('scan')->once()->andReturnNull();
    app()->instance(MalwareScanner::class, $scanner);
    app()->detectEnvironment(fn (): string => 'production');
    $batch = stagedImport(staffManager(), [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['A1', 'Synthetic Person', 'domestic_dr', '2026-10-01', '2026-10-31']]);
    expect($batch->source->scan_status)->toBe('clean');
});

function scannedTaskImport(User $actor, array $rows): ImportBatch
{
    $file = importFile(withBalance($rows));
    try {
        $batch = app(ImportWorkflow::class)->upload($actor, ['kind' => 'task', 'template_id' => ImportTemplate::query()->where('kind', 'task')->firstOrFail()->id, 'assignment_batch_id' => AssignmentBatch::factory()->create()->id], $file);
    } finally {
        @unlink($file->getRealPath());
    }
    app(ImportWorkflow::class)->scan($batch->id);

    return $batch->refresh();
}

function taskFieldId(string $name): int
{
    return ImportField::query()->where('module', 'task')->where('canonical_field', $name)->value('id');
}

test('the scan detects mappings from normalized exact headers and aliases without calling any external service', function (): void {
    Http::fake();
    $batch = scannedTaskImport(staffManager(), [['ACCOUNT-NO', ' customer_ref ', 'Priority_Code', 'special   instructions', 'Mystery Column'], ['A1', 'C1', 'high', 'Note', 'x']]);
    $mappings = $batch->mappings()->orderBy('source_column_index')->get();
    expect($batch->status)->toBe('mapping')
        ->and($mappings->pluck('field_id')->all())->toBe([taskFieldId('account_number'), taskFieldId('customer_reference'), taskFieldId('priority_code'), taskFieldId('instructions'), null, taskFieldId('outstanding_balance')])
        ->and($mappings->pluck('match_method')->all())->toBe(['alias', 'alias', 'canonical', 'alias', 'unmatched', 'canonical']);
    Http::assertNothingSent();
});

test('exact headers outrank aliases and aliases competing for a field are left for review', function (): void {
    $batch = scannedTaskImport(staffManager(), [['Acc No', 'account_number', 'Customer Ref', 'Cust No'], ['A1', 'A2', 'C1', 'C2']]);
    $mappings = $batch->mappings()->orderBy('source_column_index')->get();
    expect($mappings->pluck('field_id')->all())->toBe([null, taskFieldId('account_number'), null, null, taskFieldId('outstanding_balance')])
        ->and($mappings->pluck('match_method')->all())->toBe(['unmatched', 'canonical', 'unmatched', 'unmatched', 'canonical'])
        ->and($mappings[0]->matched_rule_snapshot['ambiguous'])->toBeTrue()
        ->and($mappings[2]->matched_rule_snapshot['ambiguous'])->toBeTrue();
});

test('no alias suggests two fields within one import type', function (): void {
    foreach (config('imports.aliases') as $fields) {
        $aliases = collect($fields)->flatten()->map(fn (string $alias): string => ImportWorkflow::normalize($alias));
        expect($aliases->duplicates())->toBeEmpty();
    }
});

test('admins can map an unmatched column manually and the review screen shows detected mappings', function (): void {
    $actor = staffManager();
    $party = AccountParty::factory()->create();
    $batch = scannedTaskImport($actor, [['task_id', 'account_number', 'Kod Khas'], ['FG001', $party->account->account_number, $party->customer->customer_reference]]);
    $component = Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->assertSet('tab', 'mapping')->assertSee('Exact name')->assertSee('Choose a field');
    $unmatched = $batch->mappings()->where('match_method', 'unmatched')->sole();
    $component->set("selections.{$unmatched->id}.field_id", (string) taskFieldId('customer_reference'))->call('preview')->assertHasNoErrors();
    expect($unmatched->refresh()->match_method)->toBe('manual')->and($batch->refresh()->accepted_count)->toBe(1);
});

test('preview rejects missing required values unknown records invalid values and duplicates with specific codes', function (): void {
    $actor = staffManager();
    $party = AccountParty::factory()->create();
    $account = $party->account->account_number;
    $customer = $party->customer->customer_reference;
    $linked = AccountParty::factory()->create();
    $batch = scannedTaskImport($actor, [
        ['task_id', 'account_number', 'customer_reference', 'priority_code'],
        ['FG001', $account, $customer, 'HIGH'],
        ['FG002', $account, $customer, 'high'],
        ['FG003', '', $customer, ''],
        ['FG004', 'NEW-ACCOUNT', 'NEW-CUSTOMER', ''],
        ['FG005', AccountParty::factory()->create()->account->account_number, 'NO-SUCH-CUSTOMER', ''],
        ['FG006', $linked->account->account_number, $linked->customer->customer_reference, 'very urgent'],
    ]);
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    $rows = $batch->rows()->orderBy('row_number')->get();
    expect($rows->pluck('state')->all())->toBe(['accepted', 'duplicate', 'rejected', 'rejected', 'rejected', 'rejected'])
        ->and($rows[2]->validation_errors)->toEqual([['field' => 'account_number', 'code' => 'required']])
        ->and($rows[3]->validation_errors)->toEqual([['field' => 'customer_name', 'code' => 'required']])
        ->and($rows[4]->validation_errors)->toEqual([['field' => 'customer_name', 'code' => 'required']])
        ->and($rows[5]->validation_errors)->toEqual([['field' => 'data.priority_code', 'code' => 'invalid_value']]);
    $this->assertDatabaseCount('tasks', 0);
});

test('task rows create new customers and accounts on commit but nothing during preview', function (): void {
    $actor = staffManager();
    $batch = scannedTaskImport($actor, [
        ['task_id', 'account_number', 'customer_reference', 'customer_name', 'address', 'postcode', 'state_code'],
        ['FG001', 'NEW-ACC-1', 'NEW-REF-1', 'Synthetic First', '1 Synthetic Road', '10000', 'Kuala Lumpur'],
        ['FG002', 'NEW-ACC-2', 'NEW-REF-1', 'Synthetic First', '2 Synthetic Road', '', ''],
    ]);
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    $batch->refresh();
    expect($batch->accepted_count)->toBe(2);
    $this->assertDatabaseCount('debtors', 0);
    $this->assertDatabaseCount('debt_accounts', 0);
    app(ImportWorkflow::class)->confirm($actor, $batch, $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);
    expect($batch->refresh()->status)->toBe('completed')->and($batch->processed_count)->toBe(2);
    $customer = Debtor::query()->sole();
    $account = DebtAccount::query()->where('account_number', 'NEW-ACC-1')->sole();
    expect($customer->customer_reference)->toBe('NEW-REF-1')
        ->and($customer->display_name_ciphertext)->toBe('Synthetic First')
        ->and($account->property->address_lines_ciphertext)->toBe('1 Synthetic Road')
        ->and($account->property->state_code)->toBe('kuala_lumpur');
    $this->assertDatabaseCount('tasks', 2);
});

test('task rows need a numbered id that is unique within the assignment and workbook', function (): void {
    $actor = staffManager();
    $party = AccountParty::factory()->create();
    $second = AccountParty::factory()->create();
    $third = AccountParty::factory()->create();
    $batch = scannedTaskImport($actor, [
        ['task_id', 'account_number', 'customer_reference'],
        ['FG001', $party->account->account_number, $party->customer->customer_reference],
        ['DT1', $second->account->account_number, $second->customer->customer_reference],
        ['NODIGITS', $third->account->account_number, $third->customer->customer_reference],
    ]);
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    $rows = $batch->rows()->orderBy('row_number')->get();
    expect($rows->pluck('state')->all())->toBe(['accepted', 'duplicate', 'rejected'])
        ->and($rows[2]->validation_errors[0]['code'])->toBe('invalid_task_id');
    Task::factory()->create(['assignment_batch_id' => $batch->assignment_batch_id, 'source_task_id' => 'FG001', 'source_task_number' => 1]);
    expect(fn () => app(ImportTargets::class)->prepare($actor, $batch, ['task_id' => 'XX001', 'outstanding_balance' => '100.00', 'account_number' => $third->account->account_number, 'customer_reference' => $third->customer->customer_reference]))
        ->toThrow(ValidationException::class);
});

test('the customer import type is gone', function (): void {
    expect(ImportTemplate::query()->where('kind', 'customer')->exists())->toBeFalse()
        ->and(ImportField::query()->where('module', 'customer')->exists())->toBeFalse();
    $file = importFile([['customer_reference'], ['A1']]);
    try {
        expect(fn () => app(ImportWorkflow::class)->upload(staffManager(), ['kind' => 'customer', 'template_id' => 1], $file))->toThrow(ValidationException::class);
    } finally {
        @unlink($file->getRealPath());
    }
});

test('date fields reject values that are not real calendar dates', function (): void {
    $batch = readyImport(staffManager(), [['external_reference', 'name', 'type_code', 'start_date', 'due_date'], ['000001', 'Synthetic Batch', 'domestic_dr', '2026-02-31', '2026-10-31']], 'assignment_batch');
    expect($batch->rows()->sole()->validation_errors)->toEqual([['field' => 'start_date', 'code' => 'invalid_date']]);
});

test('an excel file name can only be uploaded once across all assignments', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'Synthetic Person']])), 'january.xlsx')
        ->assertHasNoErrors();

    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG002', 'A2', 'C2', 'Other Person']])), 'JANUARY.xlsx')
        ->assertHasErrors(['file' => 'An Excel file named JANUARY.xlsx was already uploaded. Rename the file before uploading it again.']);

    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG002', 'A2', 'C2', 'Other Person']])), 'february.xlsx')
        ->assertHasNoErrors();
    expect(ImportBatch::query()->count())->toBe(2);
});

test('row preview ticks every accepted row and imports only the ticked ones', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'First Person'], ['FG002', 'A2', 'C2', 'Second Person']])));
    $batch = ImportBatch::query()->sole();
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    $second = $batch->rows()->where('row_number', 3)->value('public_id');

    $page = Livewire::actingAs($actor)->test(Review::class, ['import' => $batch->refresh()])->set('tab', 'rows')
        ->assertSee('Select all')->assertSee('Confirm 2 ticked rows')
        ->call('toggleAllRows')->assertSee('Confirm 0 ticked rows')
        ->call('confirm')->assertHasErrors(['confirmation' => 'Tick at least one accepted row to import.'])
        ->call('toggleAllRows')->assertSet('excludedRows', [])
        ->call('toggleRow', $second)->assertSee('Confirm 1 ticked row');
    $page->call('confirm')->assertHasNoErrors()->assertSee('1 task created.');

    expect($batch->refresh()->status)->toBe('completed')
        ->and($batch->processed_count)->toBe(1)->and($batch->rejected_count)->toBe(1)
        ->and($batch->rows()->where('public_id', $second)->value('state'))->toBe('rejected');
    $this->assertDatabaseCount('tasks', 1);
});

test('the import audit is shown without a separate audit permission', function (): void {
    $actor = staffManager();
    uploadToPage($actor, iwk(withBalance([['task_id', 'account_number', 'customer_reference', 'customer_name'], ['FG001', 'A1', 'C1', 'Synthetic Person']])));

    Livewire::actingAs($actor)->test(Review::class, ['import' => ImportBatch::query()->sole()])->set('tab', 'audit')
        ->assertSee('Import audit trail')->assertSee('Import uploaded')->assertDontSee('Audit permission is required');
});

/** Uploads a two-row IWK task file through the page and returns its import, ready for review. */
function fillInImport(User $actor): ImportBatch
{
    uploadToPage($actor, [['ID', 'Owner1', 'bill no', 'Total Payable Amount'], ['FG001', 'Synthetic First', 'BX000001', '10.00'], ['FG002', 'Synthetic Second', 'BX000002', '20.00']], 'fill-in-'.Str::random(6).'.xlsx');

    return ImportBatch::query()->latest('id')->firstOrFail();
}

/** Previews, confirms and processes an import, then returns its tasks keyed by task ID. */
function importTasks(User $actor, ImportBatch $batch): Collection
{
    app(ImportWorkflow::class)->preview($actor, $batch->refresh(), mappedSelections($batch));
    app(ImportWorkflow::class)->confirm($actor, $batch->refresh(), $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);

    return Task::query()->with('account.property')->where('import_batch_id', $batch->id)->orWhereIn('source_import_row_id', $batch->rows()->select('id'))->get()->keyBy('source_task_id');
}

test('columns the file does not have are listed and adding one is optional', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $missing = app(FillMissingColumns::class)->missingColumns($batch);

    expect($missing)->toContain('DCA Name', 'New SAN', 'Remarks')
        ->not->toContain('ID', 'Owner1', 'bill no', 'Total Payable Amount')
        ->and($missing)->toHaveCount(count(TaskUploadTemplate::COLUMNS) - 4)
        ->and(importTasks($actor, $batch))->toHaveCount(2);
});

test('an added column gives every row its value unless a row has its own, and blank stays blank', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $fill = app(FillMissingColumns::class);
    $fill->add($actor, $batch, 'DCA Name', 'Synthetic Agency');
    $fill->add($actor, $batch, 'Remarks', 'Call first');
    $second = $batch->rows()->where('source_key', 'FG002')->sole();
    $fill->fillRow($actor, $batch, $second->public_id, ['DCA Name' => 'Other Agency', 'Remarks' => '', 'Owner1' => 'Not an added column']);

    $tasks = importTasks($actor, $batch);

    expect($tasks['FG001']->importedDetails()['source_columns'])->toMatchArray(['DCA Name' => 'Synthetic Agency', 'Remarks' => 'Call first', 'Owner1' => 'Synthetic First'])
        ->and($tasks['FG002']->importedDetails()['source_columns'])->toMatchArray(['DCA Name' => 'Other Agency', 'Remarks' => '', 'Owner1' => 'Synthetic Second'])
        ->and($fill->missingColumns($batch->refresh()))->not->toContain('DCA Name')
        ->and(AuditLog::query()->where('entity_id', $batch->public_id)->pluck('action')->all())->toContain('import_column_added', 'import_row_filled');
});

test('an added column that fills a Nexora field is used for that field', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    app(FillMissingColumns::class)->add($actor, $batch, 'New SAN', '000123');

    expect(importTasks($actor, $batch)['FG001']->importedDetails()['meter_number'])->toBe('000123');
});

test('changing added values after a preview sends the import back to validate before confirming', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    app(ImportWorkflow::class)->preview($actor, $batch, mappedSelections($batch));
    $digest = $batch->refresh()->mapping_digest;
    expect($batch->status)->toBe('ready');

    app(FillMissingColumns::class)->add($actor, $batch, 'DCA Name', 'Synthetic Agency');

    expect($batch->refresh()->status)->toBe('mapping')->and($batch->mapping_digest)->toBeNull();
    expect(fn () => app(ImportWorkflow::class)->confirm($actor, $batch, $digest))->toThrow(ValidationException::class);
    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->assertSee('Values changed since the last preview.');
});

test('a column cannot be both mapped from the file and added', function (): void {
    $actor = staffManager();
    uploadToPage($actor, [['ID', 'Owner1', 'Something'], ['FG001', 'Synthetic Person', 'Synthetic Agency']]);
    $batch = ImportBatch::query()->sole();
    app(FillMissingColumns::class)->add($actor, $batch, 'DCA Name', 'Synthetic Agency');
    $selections = mappedSelections($batch);
    $selections[$batch->mappings()->where('source_column_index', 3)->sole()->id] = ['field_id' => (string) taskFieldId('DCA Name'), 'transform' => 'exact'];

    expect(fn () => app(ImportWorkflow::class)->preview($actor, $batch->refresh(), $selections))->toThrow(ValidationException::class, 'DCA Name is now mapped from the file and also added.');
    expect(fn () => app(FillMissingColumns::class)->add($actor, $batch, 'Owner1', 'x'))->toThrow(ValidationException::class);
});

test('removing an added column also removes the values filled in for it', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $fill = app(FillMissingColumns::class);
    $fill->add($actor, $batch, 'DCA Name', 'Synthetic Agency');
    $row = $batch->rows()->where('source_key', 'FG001')->sole();
    $fill->fillRow($actor, $batch, $row->public_id, ['DCA Name' => 'Own value']);

    $fill->remove($actor, $batch, 'DCA Name');

    expect($row->refresh()->filled_values_ciphertext)->toBeNull()
        ->and($fill->addedColumns($batch->refresh()))->toBe([])
        ->and(importTasks($actor, $batch)['FG001']->importedDetails()['source_columns'])->not->toHaveKey('DCA Name');
});

test('uploading a fill-in sheet fills rows by ID and adds a missing column it finds', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $fill = app(FillMissingColumns::class);
    $fill->add($actor, $batch, 'DCA Name', 'Synthetic Agency');

    $filled = importFile([['ID', 'DCA Name', 'Remarks', 'Owner1', 'Unknown header'], ['FG002', 'Second Agency', 'Gate locked', 'Ignored', 'x'], ['FG999', 'Nobody', '', '', '']])->getRealPath();
    $summary = $fill->applyFillInSheet($actor, $batch, $filled);
    @unlink($filled);

    expect($summary)->toBe(['rows' => 1, 'columns' => ['DCA Name', 'Remarks'], 'unmatched' => 1, 'skipped' => ['Owner1', 'Unknown header']]);
    $tasks = importTasks($actor, $batch);
    expect($tasks['FG001']->importedDetails()['source_columns'])->toMatchArray(['DCA Name' => 'Synthetic Agency', 'Remarks' => ''])
        ->and($tasks['FG002']->importedDetails()['source_columns'])->toMatchArray(['DCA Name' => 'Second Agency', 'Remarks' => 'Gate locked', 'Owner1' => 'Synthetic Second']);
});

test('a fill-in sheet without an ID column or a missing column is refused', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $noId = importFile([['DCA Name'], ['Synthetic Agency']])->getRealPath();
    $nothingMissing = importFile([['ID', 'Owner1'], ['FG001', 'Synthetic']])->getRealPath();

    expect(fn () => app(FillMissingColumns::class)->applyFillInSheet($actor, $batch, $noId))->toThrow(ValidationException::class, 'needs an ID column')
        ->and(fn () => app(FillMissingColumns::class)->applyFillInSheet($actor, $batch, $nothingMissing))->toThrow(ValidationException::class, 'no column this file is missing');
    @unlink($noId);
    @unlink($nothingMissing);
});

test('read only users cannot add columns or fill rows', function (): void {
    $batch = fillInImport(staffManager());
    $viewer = User::factory()->for(Staff::factory()->create())->create();

    expect(fn () => app(FillMissingColumns::class)->add($viewer, $batch, 'DCA Name', 'x'))->toThrow(AuthorizationException::class);
});

test('the review page adds a column, finds a row by ID and saves values for that row only', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $position = array_search('DCA Name', TaskUploadTemplate::COLUMNS, true);
    $second = $batch->rows()->where('source_key', 'FG002')->sole();

    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])
        ->assertSee('Add New Column')->assertSee('Optional.')
        ->set('newColumn', 'Owner1')->call('addColumn')->assertHasErrors('newColumn')
        ->set('newColumn', '!!')->call('addColumn')->assertHasErrors('newColumn')
        ->set('newColumn', 'dca  name')->set('newColumnValue', 'Synthetic Agency')->call('addColumn')
        ->assertHasNoErrors()->assertSet("everyRowValues.{$position}", 'Synthetic Agency')
        ->set('tab', 'rows')->assertSee('Upload fill-in sheet')->assertSee('Download fill-in sheet')
        ->set('search', 'FG002')->assertSeeHtml('row-'.$second->public_id)->assertDontSeeHtml('row-'.$batch->rows()->where('source_key', 'FG001')->value('public_id'))
        ->call('editRow', $second->public_id)->assertSet("rowValues.{$position}", 'Synthetic Agency')
        ->set("rowValues.{$position}", 'Row Agency')->call('saveRow')->assertHasNoErrors()->assertSet('editingRow', null);

    expect($second->refresh()->filled_values_ciphertext)->toBe(['DCA Name' => 'Row Agency'])
        ->and($batch->rows()->where('source_key', 'FG001')->sole()->filled_values_ciphertext)->toBeNull();
});

test('admins can correct IWK details after import while the imported values stay in the source record', function (): void {
    $actor = staffManager();
    $task = Task::query()->findOrFail(importTasks($actor, fillInImport($actor))['FG001']->id);
    $dca = array_search('DCA Name', TaskUploadTemplate::COLUMNS, true);
    $owner = array_search('Owner1', TaskUploadTemplate::COLUMNS, true);

    Livewire::actingAs($actor)->test(Editor::class, ['task' => $task])
        ->assertSee('IWK details')->assertSet("iwk.{$owner}", 'Synthetic First')
        ->set("iwk.{$dca}", 'Corrected Agency')->call('save')->assertHasNoErrors();

    $task->refresh();
    expect($task->iwkDetails())->toMatchArray(['DCA Name' => 'Corrected Agency', 'Owner1' => 'Synthetic First'])
        ->and($task->importedDetails()['source_columns'])->not->toHaveKey('DCA Name')
        ->and($task->iwk_details_ciphertext)->toBe(['DCA Name' => 'Corrected Agency'])
        ->and(AuditLog::query()->where('action', 'task_iwk_details_updated')->where('entity_id', $task->public_id)->exists())->toBeTrue();

    Livewire::actingAs($actor)->test(Editor::class, ['task' => $task])->set("iwk.{$dca}", '')->call('save')->assertHasNoErrors();
    expect($task->refresh()->iwk_details_ciphertext)->toBeNull();
});

test('a sheet uploaded after import updates the IWK details of every task from the file by ID', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $tasks = importTasks($actor, $batch);
    $versions = $tasks->map(fn (Task $task): int => $task->lock_version);
    $sheet = importFile([['ID', 'DCA Name', 'Remarks', 'Unknown header'], ['FG001', 'Later Agency', 'Gate locked', 'x'], ['2', 'Second Agency', '', 'x'], ['FG999', 'Nobody', '', '']])->getRealPath();

    $summary = app(UpdateTaskDetailsFromSheet::class)->handle($actor, $batch->refresh(), $sheet);
    @unlink($sheet);

    expect($summary)->toBe(['updated' => 2, 'unchanged' => 0, 'read_only' => 0, 'unmatched' => 1, 'columns' => ['DCA Name', 'Remarks'], 'skipped' => ['Unknown header']]);
    $first = Task::query()->findOrFail($tasks['FG001']->id);
    $second = Task::query()->findOrFail($tasks['FG002']->id);
    expect($first->iwkDetails())->toMatchArray(['DCA Name' => 'Later Agency', 'Remarks' => 'Gate locked', 'Owner1' => 'Synthetic First'])
        ->and($second->iwkDetails())->toMatchArray(['DCA Name' => 'Second Agency', 'Remarks' => ''])
        ->and($first->importedColumns())->not->toHaveKey('DCA Name')
        ->and($first->lock_version)->toBe($versions['FG001'] + 1)
        ->and(AuditLog::query()->where('action', 'task_iwk_details_updated')->count())->toBe(2);
});

test('the later sheet leaves read only tasks alone and needs task edit access', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $tasks = importTasks($actor, $batch);
    Task::query()->whereKey($tasks['FG002']->id)->update(['work_status' => 'submitted', 'review_status' => 'pending', 'submitted_at' => now()]);
    $sheet = importFile([['ID', 'DCA Name'], ['FG001', 'Later Agency'], ['FG002', 'Later Agency']])->getRealPath();
    $viewer = User::factory()->for(Staff::factory()->create())->create();

    expect(fn () => app(UpdateTaskDetailsFromSheet::class)->handle($viewer, $batch, $sheet))->toThrow(HttpException::class);
    $summary = app(UpdateTaskDetailsFromSheet::class)->handle($actor, $batch->refresh(), $sheet);
    @unlink($sheet);

    expect($summary['updated'])->toBe(1)->and($summary['read_only'])->toBe(1)
        ->and(Task::query()->findOrFail($tasks['FG002']->id)->iwk_details_ciphertext)->toBeNull();
});

test('the review summary offers the later sheet once the file has created tasks', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->assertDontSee('Update details of the created tasks');
    importTasks($actor, $batch);
    $path = importFile([['ID', 'DCA Name'], ['FG001', 'Later Agency']])->getRealPath();
    $file = UploadedFile::fake()->createWithContent('details.xlsx', file_get_contents($path));
    @unlink($path);

    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch->refresh()])
        ->assertSee('Update details of the created tasks')
        ->set('detailsSheet', $file)->call('uploadDetailsSheet')->assertHasNoErrors()
        ->assertSee('1 task updated for DCA Name.');
});

test('the upload page has no custom columns section and custom column names must be new and not IWK columns', function (): void {
    $actor = staffManager();
    Livewire::actingAs($actor)->test(Index::class)->assertOk()->assertDontSee('Custom columns');
    $columns = app(ManageCustomColumns::class);
    $zone = $columns->create($actor, '  Zone  ');
    expect(fn () => $columns->create($actor, 'zone'))->toThrow(ValidationException::class);
    expect(fn () => $columns->create($actor, 'dca name'))->toThrow(ValidationException::class);
    $columns->setActive($actor, $zone, false);

    expect($zone->refresh()->name)->toBe('Zone')->and($zone->is_active)->toBeFalse()
        ->and(TaskDetailColumns::activeCustom())->toBe([])
        ->and(fn () => app(ManageCustomColumns::class)->create(User::factory()->for(Staff::factory()->create())->create(), 'Other'))->toThrow(HttpException::class);
});

test('a workbook column named like a custom column is kept as it and the Rider sees the value', function (): void {
    $actor = staffManager();
    TaskCustomColumn::factory()->create(['name' => 'Zone', 'normalized_name' => 'zone']);
    uploadToPage($actor, [['ID', 'Owner1', 'bill no', 'ZONE'], ['FG001', 'Synthetic First', 'BX000001', 'North']], 'zone-file.xlsx');
    $batch = ImportBatch::query()->sole();
    $zoneMapping = $batch->mappings()->where('source_column_index', 4)->sole();

    expect($zoneMapping->customColumn())->toBe('Zone')->and(app(FillMissingColumns::class)->missingColumns($batch))->not->toContain('Zone');
    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->assertSet("selections.{$zoneMapping->id}.field_id", 'custom:Zone')->assertSee('Custom columns');
    $task = Task::query()->findOrFail(importTasks($actor, $batch)['FG001']->id);

    expect($task->customDetails())->toBe(['Zone' => 'North']);
    $rider = User::factory()->for(Staff::factory()->create())->create();
    $rider->assignRole('Rider');
    TaskAllocation::factory()->create(['task_id' => $task->id, 'collector_id' => $rider->staff_id]);
    Livewire::actingAs($rider)->test(Show::class, ['task' => $task])->set('section', 'customer')->assertSee('Zone')->assertSee('North');
});

test('an unmatched workbook column can be kept as a custom column during review', function (): void {
    $actor = staffManager();
    TaskCustomColumn::factory()->create(['name' => 'Zone', 'normalized_name' => 'zone']);
    uploadToPage($actor, [['ID', 'Owner1', 'Area'], ['FG001', 'Synthetic First', 'South']], 'area-file.xlsx');
    $batch = ImportBatch::query()->sole();
    $selections = mappedSelections($batch);
    $selections[$batch->mappings()->where('source_column_index', 3)->sole()->id] = ['field_id' => 'custom:Zone', 'transform' => 'exact'];
    app(ImportWorkflow::class)->preview($actor, $batch, $selections);
    app(ImportWorkflow::class)->confirm($actor, $batch->refresh(), $batch->mapping_digest);
    app(ImportWorkflow::class)->process($batch->id);

    expect(Task::query()->sole()->customDetails())->toBe(['Zone' => 'South']);
});

test('a custom column can be added during review and filled later for every task', function (): void {
    $actor = staffManager();
    TaskCustomColumn::factory()->create(['name' => 'Zone', 'normalized_name' => 'zone']);
    $batch = fillInImport($actor);
    expect(app(FillMissingColumns::class)->missingColumns($batch))->toContain('Zone');
    app(FillMissingColumns::class)->add($actor, $batch, 'Zone', 'East');
    $tasks = importTasks($actor, $batch);
    expect(Task::query()->findOrFail($tasks['FG001']->id)->customDetails())->toBe(['Zone' => 'East']);

    $sheet = importFile([['ID', 'zone'], ['FG002', 'West']])->getRealPath();
    $summary = app(UpdateTaskDetailsFromSheet::class)->handle($actor, $batch->refresh(), $sheet);
    @unlink($sheet);

    expect($summary['columns'])->toBe(['Zone'])
        ->and(Task::query()->findOrFail($tasks['FG002']->id)->customDetails())->toBe(['Zone' => 'West'])
        ->and(Task::query()->findOrFail($tasks['FG001']->id)->customDetails())->toBe(['Zone' => 'East']);
});

test('custom columns are edited on Edit task and a switched off column is hidden but kept', function (): void {
    $actor = staffManager();
    $zone = TaskCustomColumn::factory()->create(['name' => 'Zone', 'normalized_name' => 'zone']);
    $task = Task::query()->findOrFail(importTasks($actor, fillInImport($actor))['FG001']->id);
    $position = array_search('Zone', TaskDetailColumns::positions(), true);

    Livewire::actingAs($actor)->test(Editor::class, ['task' => $task])->assertSee('Custom columns')->assertSee('Shown to the Rider')
        ->set("iwk.{$position}", 'Central')->call('save')->assertHasNoErrors();
    expect($task->refresh()->customDetails())->toBe(['Zone' => 'Central']);

    app(ManageCustomColumns::class)->setActive($actor, $zone, false);
    expect($task->refresh()->customDetails())->toBe([])
        ->and($task->iwk_details_ciphertext)->toBe(['Zone' => 'Central']);
});

test('the Excel template lists custom columns in use after the IWK columns', function (): void {
    TaskCustomColumn::factory()->create(['name' => 'Zone', 'normalized_name' => 'zone']);
    TaskCustomColumn::factory()->inactive()->create(['name' => 'Old', 'normalized_name' => 'old']);
    $path = app(TaskUploadTemplate::class)->write();
    $headers = IOFactory::load($path)->getSheetByName('Tasks')->toArray()[0];
    @unlink($path);

    expect($headers)->toBe([...TaskUploadTemplate::COLUMNS, 'Zone']);
});

test('the Add New Column panel adds a listed column or a typed new one even when the file has every IWK column', function (): void {
    $actor = staffManager();
    uploadToPage($actor, [TaskUploadTemplate::COLUMNS, ['FG001', ...array_fill(0, count(TaskUploadTemplate::COLUMNS) - 1, '')]], 'full-file.xlsx');
    $full = ImportBatch::query()->sole();
    $page = Livewire::actingAs($actor)->test(Review::class, ['import' => $full])
        ->assertSee('Add New Column')->assertSee('This file has every template column.')
        ->set('newColumn', 'Permit No')->call('addColumn')->assertHasNoErrors()->assertSee('Download fill-in sheet');
    expect(app(FillMissingColumns::class)->addedColumns($full->refresh()))->toBe(['Permit No' => ''])
        ->and(TaskDetailColumns::activeCustom())->toBe(['Permit No']);

    $batch = fillInImport($actor);
    $positions = array_flip(TaskDetailColumns::positions());
    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->assertSee('Custom column')
        ->call('addMissing', $positions['Remarks'])->assertHasNoErrors()
        ->call('switchOffColumn', $positions['Permit No'])->assertHasNoErrors();
    expect(app(FillMissingColumns::class)->addedColumns($batch->refresh()))->toBe(['Remarks' => ''])
        ->and(TaskDetailColumns::activeCustom())->toBe([]);

    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->set('newColumn', 'permit no')->call('addColumn')->assertHasNoErrors();
    expect(TaskDetailColumns::activeCustom())->toBe(['Permit No'])->and(TaskCustomColumn::query()->count())->toBe(1);
});

test('the downloaded fill-in sheet can be filled in and uploaded back', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $fill = app(FillMissingColumns::class);
    $fill->add($actor, $batch, 'LA_Name', '=1+1');
    $fill->add($actor, $batch, 'LA Name', '0012');
    $path = $fill->writeFillInSheet($actor, $batch->refresh());
    $book = IOFactory::load($path);
    $sheet = $book->getActiveSheet();
    expect($sheet->toArray())->toBe([['ID', 'LA Name', 'LA_Name'], ['FG001', '0012', '=1+1'], ['FG002', '0012', '=1+1']]);
    $sheet->setCellValueExplicit('C3', 'Second owner', 's');
    (new Xlsx($book))->save($path);

    $summary = $fill->applyFillInSheet($actor, $batch, $path);
    @unlink($path);
    $tasks = importTasks($actor, $batch);

    expect($summary)->toMatchArray(['rows' => 2, 'columns' => ['LA Name', 'LA_Name'], 'unmatched' => 0, 'skipped' => []])
        ->and($tasks['FG002']->importedColumns())->toMatchArray(['LA Name' => '0012', 'LA_Name' => 'Second owner'])
        ->and($tasks['FG001']->importedColumns())->toMatchArray(['LA_Name' => '=1+1']);
    Livewire::actingAs($actor)->test(Review::class, ['import' => fillInImport($actor)])->call('addMissing', 1)->call('downloadFillSheet')->assertFileDownloaded('fill-in-sheet.xlsx');
});

test('a rejected row can be corrected in Row preview without changing the file values', function (): void {
    $actor = staffManager();
    uploadToPage($actor, [['ID', 'Owner1', 'bill no', 'Total Payable Amount'], ['FG001', 'Synthetic First', 'BX000001', '10.00'], ['NONUMBER', 'Synthetic Second', 'BX000002', 'abc']], 'wrong-file.xlsx');
    $batch = ImportBatch::query()->sole();
    $page = Livewire::actingAs($actor)->test(Review::class, ['import' => $batch])->call('preview');
    [$good, $bad] = $batch->rows()->orderBy('row_number')->get();
    expect($good->state)->toBe('accepted')->and($bad->state)->toBe('rejected');
    $amount = array_search('Total Payable Amount', TaskDetailColumns::positions(), true);

    $page->call('editRow', $good->public_id)->assertSet('rowValues', [])
        ->call('editRow', $bad->public_id)->assertSet('rowValues.0', 'NONUMBER')->assertSet("rowValues.{$amount}", 'abc')
        ->set('rowValues.0', 'FG002')->set("rowValues.{$amount}", '20.00')->call('saveRow')->assertHasNoErrors()
        ->assertSee('Validate & preview again')->set('tab', 'audit')->assertSee('Total Payable Amount on row 3')
        ->call('preview')->assertHasNoErrors();

    expect($bad->refresh()->state)->toBe('accepted')->and($bad->source_key)->toBe('FG002')
        ->and($bad->raw_payload_ciphertext)->toContain('NONUMBER', 'abc')
        ->and(importTasks($actor, $batch->refresh())['FG002']->importedColumns())->toMatchArray(['ID' => 'FG002', 'Total Payable Amount' => '20.00']);

    $viewer = User::factory()->for(Staff::factory()->create())->create();
    expect(fn () => app(FillMissingColumns::class)->openRow($viewer, $batch, $bad))->toThrow(AuthorizationException::class);
});

test('a new column can be created after the tasks exist and filled for all of them by sheet', function (): void {
    $actor = staffManager();
    $batch = fillInImport($actor);
    $tasks = importTasks($actor, $batch);
    Task::query()->whereKey($tasks['FG002']->id)->update(['work_status' => 'submitted', 'review_status' => 'pending', 'submitted_at' => now()]);
    Livewire::actingAs($actor)->test(Review::class, ['import' => $batch->refresh()])
        ->call('downloadDetailsSheet')->assertHasErrors('sheetColumn')
        ->set('sheetColumn', 'Permit No')->call('addSheetColumn')->assertHasNoErrors()
        ->set('sheetColumn', 'owner1')->call('addSheetColumn')->assertSet('sheetColumns', ['Permit No', 'Owner1'])
        ->call('downloadDetailsSheet')->assertFileDownloaded('task-details-sheet.xlsx');

    $update = app(UpdateTaskDetailsFromSheet::class);
    $path = $update->writeSheet($actor, $batch, ['Permit No', 'Owner1']);
    $book = IOFactory::load($path);
    expect($book->getActiveSheet()->toArray())->toBe([['ID', 'Owner1', 'Permit No'], ['FG001', 'Synthetic First', null]]);
    $book->getActiveSheet()->setCellValueExplicit('C2', '000777', 's');
    (new Xlsx($book))->save($path);
    $summary = $update->handle($actor, $batch, $path);
    @unlink($path);

    expect($summary)->toMatchArray(['updated' => 1, 'columns' => ['Owner1', 'Permit No'], 'skipped' => []])
        ->and(Task::query()->findOrFail($tasks['FG001']->id)->customDetails())->toBe(['Permit No' => '000777']);
    $viewer = User::factory()->for(Staff::factory()->create())->create();
    expect(fn () => $update->writeSheet($viewer, $batch, ['Permit No']))->toThrow(HttpException::class);
});
