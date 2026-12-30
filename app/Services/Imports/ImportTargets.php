<?php

namespace App\Services\Imports;

use App\Actions\Assignments\SaveAssignmentBatch;
use App\Actions\Tasks\ResolveTaskSource;
use App\Actions\Tasks\SaveTask;
use App\Models\AssignmentBatch;
use App\Models\DebtAccount;
use App\Models\Debtor;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** M04 → M03/M05: exact portfolio identity, existing writers, optimistic concurrency. */
class ImportTargets
{
    public function completeTaskValues(array $values, array $sourceColumns): array
    {
        $source = [];
        foreach ($sourceColumns as $header => $value) {
            $source[self::normalizeHeader((string) $header)] = trim((string) $value);
        }
        $first = function (array $headers) use ($source): string {
            foreach ($headers as $header) {
                $value = $source[self::normalizeHeader($header)] ?? '';
                if ($value !== '') {
                    return $value;
                }
            }

            return '';
        };

        $taskId = trim((string) ($values['task_id'] ?? $first(['ID', 'Task', 'Task No'])));
        $sourceAccountNumber = $first(['bill no', 'New SAN', 'Old SAN', 'Account No']);
        $accountNumber = $sourceAccountNumber !== ''
            ? $sourceAccountNumber
            : (array_key_exists('account_number', $values)
            ? trim((string) $values['account_number'])
            : '');
        if ($accountNumber === '' && ! array_key_exists('account_number', $values)) {
            $accountNumber = $taskId !== '' ? 'TASK-'.$taskId : '';
        }
        $customerReference = array_key_exists('customer_reference', $values)
            ? trim((string) $values['customer_reference'])
            : ($accountNumber !== '' ? $accountNumber : ($taskId !== '' ? 'CUSTOMER-'.$taskId : ''));
        if ($customerReference === '' && ! array_key_exists('customer_reference', $values)) {
            $customerReference = $taskId !== '' ? 'CUSTOMER-'.$taskId : '';
        }
        $customerName = trim((string) ($values['customer_name'] ?? $first(['Owner1', 'Customer Name', 'MailName1', 'EGHL_Customer Name', 'Water_Name', 'LA_Name'])));
        $addressParts = [];
        foreach (['Prop Addr1', 'Prop Addr2', 'Prop Addr3', 'Prop Addr4', 'Prop Addr5', 'Address', 'Service Address'] as $header) {
            $part = $first([$header]);
            if ($part !== '') {
                $addressParts[] = $part;
            }
        }
        $address = trim((string) ($values['address'] ?? implode(', ', array_unique($addressParts))));
        $outstanding = trim((string) ($values['outstanding_balance'] ?? $first(['Total Payable Amount', 'Outstanding Balance', 'Current Balance', 'Arrears'])));
        $outstanding = str_replace(',', '', $outstanding);
        if ($outstanding === '') {
            $outstanding = '0';
        }

        return array_merge($values, [
            'task_id' => $taskId,
            'account_number' => $accountNumber,
            'customer_reference' => $customerReference,
            'customer_name' => $customerName,
            'phone' => trim((string) ($values['phone'] ?? $first(["Customer's Mobile No", "Customer's Telephone No", 'Ebill Mobile No', 'EGHL_Customer Phone', 'Jompay_Customer Phone', 'Mobile No']))),
            'email' => trim((string) ($values['email'] ?? $first(["Customer's Email", 'Ebill Email', 'EGHL_Customer Email', 'Jompay_Customer Email', 'Email Address']))),
            'outstanding_balance' => $outstanding,
            'monthly_charge' => trim((string) ($values['monthly_charge'] ?? $first(['Monthly Charge', 'Monthly Bill']))),
            'balance_date' => trim((string) ($values['balance_date'] ?? '')),
            'address' => $address,
            'building' => trim((string) ($values['building'] ?? $first(['Building']))),
            'postcode' => trim((string) ($values['postcode'] ?? $first(['Post Code', 'Postcode']))),
            'state_code' => trim((string) ($values['state_code'] ?? $first(['State']))),
            'priority_code' => trim((string) ($values['priority_code'] ?? '')) ?: 'normal',
            'meter_number' => trim((string) ($values['meter_number'] ?? $first(['New SAN', 'Old SAN']))),
            'permit_number' => trim((string) ($values['permit_number'] ?? '')),
            'instructions' => trim((string) ($values['instructions'] ?? $first(["IWK's Special Instruction", 'IWK Special Instruction', 'Special Instruction', 'Remarks']))),
        ]);
    }

    private static function normalizeHeader(string $header): string
    {
        return trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower(str_replace(["\xEF\xBB\xBF", "'", '’'], '', $header))));
    }

    public function prepare(User $actor, ImportBatch $batch, array $values): array
    {
        $target = null;
        $revision = null;
        if ($batch->kind !== 'task') {
            $reference = trim($values['external_reference'] ?? '');
            if ($reference === '') {
                throw ValidationException::withMessages(['external_reference' => 'required']);
            }
            $target = AssignmentBatch::query()->where('external_reference', $reference)->first();
            $revision = $target?->lock_version;
        }
        $payload = ['input' => $values, 'target_id' => $target?->id, 'revision' => $revision, 'operation' => $target ? 'update' : 'create', 'changes' => []];
        foreach ($values as $field => $value) {
            $payload['changes'][$field] = ['before' => $this->mask($target?->getAttribute($field)), 'after' => $this->mask($value)];
        }
        // Exercise the real writer under a savepoint; no customer, account, task, batch or audit survives preview.
        $level = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $this->write($actor, $batch, $payload);
        } finally {
            DB::rollBack($level);
        }

        return $payload;
    }

    public function write(User $actor, ImportBatch $batch, array $payload, ?ImportRow $row = null): AssignmentBatch|Task
    {
        if ($batch->kind === 'task') {
            Validator::make($payload['input'], ['meter_number' => ['nullable', 'string', 'max:100'], 'permit_number' => ['nullable', 'string', 'max:100']])->validate();
            [$customer, $account] = $this->taskSource($actor, $batch, $payload['input']);

            return app(SaveTask::class)->handle($actor, ['assignment_batch_id' => $batch->assignment_batch_id, 'task_id' => $payload['input']['task_id'] ?? null, 'customer_id' => $customer->id, 'debt_account_id' => $account->id, 'outstanding_balance' => $payload['input']['outstanding_balance'] ?? null, 'monthly_charge' => $payload['input']['monthly_charge'] ?? null, 'balance_date' => $payload['input']['balance_date'] ?? null, 'priority_code' => mb_strtolower(trim($payload['input']['priority_code'] ?? '')) ?: 'normal', 'instructions' => $payload['input']['instructions'] ?? null], source: $row);
        }
        $target = null;
        $current = AssignmentBatch::query()->where('external_reference', trim($payload['input']['external_reference']))->first();
        if ($payload['target_id'] === null && $current !== null) {
            throw ValidationException::withMessages(['revision' => 'target_changed']);
        }
        if ($payload['target_id'] !== null) {
            if (! $current || $current->id !== $payload['target_id']) {
                throw ValidationException::withMessages(['revision' => 'target_changed']);
            }
            $target = $current;
        }

        return app(SaveAssignmentBatch::class)->handle($actor, $payload['input'], $target, $payload['revision']);
    }

    /**
     * Resolves the customer and account a task row refers to, creating them when new; an account gets one open task per assignment.
     *
     * @param  array<string, string>  $values
     * @return array{0: Debtor, 1: DebtAccount}
     */
    private function taskSource(User $actor, ImportBatch $batch, array $values): array
    {
        $number = Task::numberFromId(trim($values['task_id'] ?? ''));
        if ($number === null) {
            throw ValidationException::withMessages(['task_id' => 'invalid_task_id']);
        }
        if (Task::query()->where('assignment_batch_id', $batch->assignment_batch_id)->where('source_task_number', $number)->exists()) {
            throw ValidationException::withMessages(['task_id' => 'task_id_exists']);
        }
        $account = DebtAccount::query()->where('account_number', trim($values['account_number'] ?? ''))->first();
        if ($account && Task::query()->where('assignment_batch_id', $batch->assignment_batch_id)->where('debt_account_id', $account->id)->where('work_status', '<>', 'cancelled')->exists()) {
            throw ValidationException::withMessages(['account_number' => 'task_exists']);
        }

        return app(ResolveTaskSource::class)->handle($actor, $values);
    }

    public function mask(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        $text = is_scalar($value) ? (string) $value : '';

        return mb_strlen($text) > 4 ? mb_substr($text, 0, 2).'•••'.mb_substr($text, -2) : '•••';
    }
}
