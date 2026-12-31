<?php

namespace App\Services\Tasks;

use App\Models\CollectionActivity;
use App\Models\ReferenceValue;
use App\Models\Task;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * M06: the Task info a Rider sees and updates. The customer's file details are shown only; the visit findings are
 * entered by the Rider and saved to the same IWK columns the Admin corrects, apart from the imported values.
 */
class RiderTaskDetails
{
    /**
     * File details in display order: section => label => IWK column.
     *
     * @var array<string, array<string, string>>
     */
    private const FILE_DETAILS = [
        'Task file' => [
            'Exclude' => 'Exclude', 'IWK Special Instruction' => 'IWK\'s Special Instruction', 'DCA File Type' => 'DCA File type', 'DCA Name' => 'DCA Name',
            'DCA Code' => 'DCA Code', 'State' => 'State', 'Cost State' => 'Cost code', 'UO' => 'UO', 'LA Name' => 'LA Name', 'Bil No' => 'bill no', 'SAN' => 'New SAN', 'Range Due' => 'Range',
        ],
        'Customer and owner' => [
            'Customer Telephone Number' => 'Customer\'s Telephone No', 'Customer Mobile Number' => 'Customer\'s Mobile No', 'Customer Email' => 'Customer\'s Email', 'Owner 1' => 'Owner1', 'Owner 2' => 'Owner2',
        ],
        'Property address' => [
            'Prop Address 1' => 'Prop Addr1', 'Prop Address 2' => 'Prop Addr2', 'Prop Address 3' => 'Prop Addr3', 'Prop Address 4' => 'Prop Addr4', 'Prop Address 5' => 'Prop Addr5',
            'Building' => 'Building', 'Building ID' => 'Building ID', 'Road Name' => 'Roadname', 'Taman' => 'Taman', 'Postcode' => 'Post Code', 'Suburb' => 'Suburb',
        ],
        'Mailing address' => [
            'Mail Name 1 Bill' => 'MailName1', 'Mail Name 2 Bill' => 'MailName2', 'Mail Address 1 Bill' => 'Mail Add1', 'Mail Address 2 Bill' => 'Mail Add2', 'Mail Address 3 Bill' => 'Mail Add3', 'Mail Address 4 Bill' => 'Mail Add4',
        ],
        'Balance' => [
            'Balance Amount At Date' => 'Balance as at 25/10/2026', 'Balance Amount As Copy Bill' => 'Balance as per copy bill',
            'Difference Between Balance As Copy Bill And Balance At Date' => 'Diff between bal as per copy bill & bal@25/10/2026',
        ],
    ];

    /**
     * Fields the Rider fills in, in display order. `lookup` offers a reference code list.
     *
     * @var array<string, array{label: string, column: string, type: string, options?: list<string>, lookup?: string}>
     */
    public const FIELDS = [
        'customer_fax' => ['label' => 'Customer Fax Number', 'column' => 'Customer\'s Fax No', 'type' => 'tel'],
        'visit_date' => ['label' => 'Visit Date', 'column' => '1st visit-Date of Bill & Notice/LOD was served', 'type' => 'date'],
        'reminder_date' => ['label' => 'Up Date Reminder', 'column' => 'F/UP-Date of Reminder Notice/LOD was served', 'type' => 'date'],
        'occupier' => ['label' => 'Occupier', 'column' => 'Occupier (Owner/Tenant)', 'type' => 'select', 'options' => ['Owner', 'Tenant']],
        'owner_correct' => ['label' => 'Correct Owner Name', 'column' => 'Ownername correct (Yes/No)', 'type' => 'select', 'options' => ['Yes', 'No']],
        'owner_name' => ['label' => 'Specify Correct Owner Name', 'column' => 'Please specify correct ownername', 'type' => 'text'],
        'owner_phone' => ['label' => 'Owner Telephone Number', 'column' => 'Owner\'s tel no', 'type' => 'tel'],
        'owner_mobile' => ['label' => 'Owner Mobile Number', 'column' => 'Owner\'s mobile no', 'type' => 'tel'],
        'owner_fax' => ['label' => 'Owner Fax Number', 'column' => 'Owner\'s fax no', 'type' => 'tel'],
        'owner_email' => ['label' => 'Owner Email', 'column' => 'Owner\'s email', 'type' => 'email'],
        'tenant_name' => ['label' => 'Tenant Name', 'column' => 'Tenant\'s name', 'type' => 'text'],
        'tenant_fax' => ['label' => 'Tenant Fax Number', 'column' => 'Tenant\'s fax no', 'type' => 'tel'],
        'tenant_email' => ['label' => 'Tenant Email', 'column' => 'Tenant\'s email', 'type' => 'email'],
        'nationality' => ['label' => 'Occupier Nationality', 'column' => 'Occupier Nationality', 'type' => 'text'],
        'visit_count' => ['label' => 'Number Of Visitation', 'column' => 'Number of visitation', 'type' => 'number'],
        'follow_up_count' => ['label' => 'Number Of Follow Up', 'column' => 'Number of follow-up calls', 'type' => 'number'],
        'usage' => ['label' => 'Property Usage', 'column' => 'Property usage', 'type' => 'text'],
        'property_type' => ['label' => 'Type Of Property', 'column' => 'Property type', 'type' => 'select', 'lookup' => 'property_type'],
        'shop_name' => ['label' => 'Name Of Shop Company', 'column' => 'Name of shop/company', 'type' => 'text'],
        'business_nature' => ['label' => 'Nature Of Business', 'column' => 'Nature of business', 'type' => 'select', 'lookup' => 'business_nature'],
        'dr_code' => ['label' => 'DR Code', 'column' => 'DR Code', 'type' => 'select', 'lookup' => 'dr_code'],
        'paid_amount' => ['label' => 'Amount the customer paid (RM)', 'column' => 'Amount customer paid (RM)', 'type' => 'money'],
        'follow_up_due' => ['label' => 'Follow-up due (MYT)', 'column' => 'Follow-up due', 'type' => 'datetime'],
        'black_area' => ['label' => 'Black Area', 'column' => 'Black Area', 'type' => 'select', 'options' => ['Yes', 'No']],
        'customer_reason' => ['label' => 'Reason Customer', 'column' => 'Reason customer refuse to pay IWK bill', 'type' => 'textarea'],
        'business_closed' => ['label' => 'Business Close Down', 'column' => 'Business Close Down', 'type' => 'select', 'options' => ['Yes', 'No']],
        'remarks' => ['label' => 'Remark', 'column' => 'Remarks', 'type' => 'textarea'],
    ];

    /**
     * Rider columns the IWK task file does not have. They are kept with the task's other details.
     *
     * @return list<string>
     */
    public static function extraColumns(): array
    {
        return array_values(array_diff(array_column(self::FIELDS, 'column'), TaskDetailColumns::iwk()));
    }

    /**
     * The read-only details, with the task's own records standing in where the file has no value.
     *
     * @return array<string, array<string, string>>
     */
    public function fileDetails(Task $task): array
    {
        $details = $task->iwkDetails();
        $imported = $task->importedDetails();
        $contact = fn (string $kind): string => (string) $task->customer->contacts->first(fn ($contact): bool => $contact->kind_code === $kind && $contact->valid_from <= now() && (! $contact->valid_to || $contact->valid_to > now()))?->value_ciphertext;
        $hasAddress = collect(['Prop Addr1', 'Prop Addr2', 'Prop Addr3', 'Prop Addr4', 'Prop Addr5'])->contains(fn (string $column): bool => filled($details[$column]));
        $fallbacks = [
            'DCA Code' => 'SEN', 'bill no' => $task->account->account_number, 'New SAN' => $details['Old SAN'] ?: ($imported['meter_number'] ?? ''), 'State' => $imported['state_code'] ?? '',
            'Owner1' => $imported['customer_name'] ?? $task->customer->display_name_ciphertext, 'Prop Addr1' => $hasAddress ? '' : ($imported['address'] ?? ''),
            'Building' => $imported['building'] ?? '', 'Post Code' => $imported['postcode'] ?? '', 'Customer\'s Telephone No' => $contact('telephone'),
            'Customer\'s Mobile No' => $imported['phone'] ?? $contact('mobile'), 'Customer\'s Email' => $imported['email'] ?? $contact('email'),
        ];
        $sections = array_map(fn (array $fields): array => array_map(fn (string $column): string => filled($details[$column]) ? $details[$column] : (string) ($fallbacks[$column] ?? ''), $fields), self::FILE_DETAILS);
        $additional = array_filter(['Permit Number' => (string) ($imported['permit_number'] ?? '')] + $task->customDetails(), filled(...));

        return $additional === [] ? $sections : $sections + ['Additional information' => $additional];
    }

    /**
     * What the form opens with. A blank field falls back to what this Rider recorded on their latest visit.
     *
     * @return array<string, string>
     */
    public function form(Task $task, ?CollectionActivity $visit): array
    {
        $values = $this->stored($task);
        $inspection = $visit?->inspection;
        $previous = [
            'dr_code' => $inspection?->dr_code, 'property_type' => $inspection?->property_type_code, 'shop_name' => $inspection?->shop_company_ciphertext,
            'usage' => $inspection?->usage_other, 'paid_amount' => $visit?->paid_amount_ciphertext, 'remarks' => $visit?->visit_remarks_ciphertext,
        ];
        foreach ($previous as $key => $value) {
            if ($values[$key] === '') {
                $values[$key] = (string) $value;
            }
        }

        return $values;
    }

    /**
     * The options of every dropdown. A stored value outside the list stays selectable, so opening the form never loses it.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array<string, string>>
     */
    public function options(array $values = []): array
    {
        $lookups = $this->lookups();
        $options = [];
        foreach (self::FIELDS as $key => $field) {
            if ($field['type'] !== 'select') {
                continue;
            }
            $options[$key] = isset($field['lookup']) ? $lookups->get($field['lookup'], collect())->mapWithKeys(fn (ReferenceValue $value): array => [$value->code => $value->code.' - '.$value->label])->all() : array_combine($field['options'], $field['options']);
            $current = $values[$key] ?? '';
            if (is_string($current) && $current !== '' && ! isset($options[$key][$current])) {
                $options[$key][$current] = $current;
            }
        }

        return $options;
    }

    /**
     * Checks the form and returns every field as text. A field left as stored is not checked again, so an odd imported
     * value never stops the Rider.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    public function validate(Task $task, array $input): array
    {
        $stored = $this->stored($task);
        $options = $this->options();
        $data = $rules = [];
        foreach (self::FIELDS as $key => $field) {
            $value = $input[$key] ?? '';
            $data[$key] = is_scalar($value) ? trim((string) $value) : $value;
            if ($data[$key] === $stored[$key]) {
                continue;
            }
            $rules[$key] = ['nullable', 'string', ...match ($field['type']) {
                'date' => ['date_format:Y-m-d'],
                'datetime' => ['date_format:Y-m-d\TH:i'],
                'email' => ['email', 'max:254'],
                'tel' => ['max:50', 'regex:/^[0-9+()\/ .,-]+$/'],
                'number' => ['regex:/^\d{1,4}$/'],
                'textarea' => ['max:5000'],
                'select' => [fn (string $attribute, mixed $value, \Closure $fail) => isset($options[$key][$value]) ?: $fail('Choose an option from the list.')],
                'money' => [fn (string $attribute, mixed $value, \Closure $fail) => Money::cents($value) ?: $fail('Enter the amount paid, for example 1234.50.')],
                default => ['max:255'],
            }];
        }
        Validator::make($data, $rules, ['*.regex' => 'Enter a valid :attribute.'], array_map(fn (array $field): string => $field['label'], self::FIELDS))->validate();
        $data = array_map(strval(...), $data);
        if ($data['dr_code'] !== 'DR01') {
            $data['paid_amount'] = '';
        }
        if ($data['dr_code'] !== 'DR02') {
            $data['follow_up_due'] = '';
        }
        $errors = array_filter([
            'visit_date' => $data['visit_date'] !== '' && $data['visit_date'] > now(config('dcms.business_timezone'))->toDateString() ? 'Visit Date cannot be in the future.' : null,
            'owner_name' => $data['owner_correct'] === 'No' && $data['owner_name'] === '' ? 'Specify the correct owner name.' : null,
            'paid_amount' => $data['dr_code'] === 'DR01' && $data['paid_amount'] === '' ? 'Enter the amount the customer paid.' : null,
            'follow_up_due' => $data['dr_code'] === 'DR02' && $data['follow_up_due'] === '' ? 'Choose when to follow up on the promise to pay.' : null,
            'visit_count' => $data['dr_code'] === 'DR22' && $data['visit_count'] === '' ? 'DR22 needs the total in Number Of Visitation.' : null,
        ]);
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /**
     * The changed fields as column values, with codes written as "C1 - Single Storey Shop House" and dates as 31/12/2026.
     *
     * @param  array<string, string>  $data  validated form values
     * @return array<string, string>
     */
    public function columns(Task $task, array $data): array
    {
        $stored = $this->stored($task);
        $options = $this->options($data);
        $columns = [];
        foreach (self::FIELDS as $key => $field) {
            $value = $data[$key];
            if ($value === $stored[$key]) {
                continue;
            }
            $columns[$field['column']] = $value === '' ? '' : match ($field['type']) {
                'date' => CarbonImmutable::createFromFormat('!Y-m-d', $value)->format('d/m/Y'),
                'select' => $options[$key][$value],
                'money' => Money::plain(Money::cents($value)),
                default => $value,
            };
        }

        return $columns;
    }

    /**
     * Everything the Rider saw and entered, frozen with a submission.
     *
     * @return array<string, array<string, string>>
     */
    public function snapshot(Task $task): array
    {
        $details = $this->details($task);

        return $this->fileDetails($task) + ['Visit findings' => collect(self::FIELDS)->mapWithKeys(fn (array $field): array => [$field['label'] => $details[$field['column']]])->all()];
    }

    /**
     * Stored column values as form values: codes instead of labels, ISO dates.
     *
     * @return array<string, string>
     */
    public function stored(Task $task): array
    {
        $details = $this->details($task);
        $lookups = $this->lookups();

        return array_map(function (array $field) use ($details, $lookups): string {
            $value = trim($details[$field['column']]);

            return match (true) {
                $value === '' => '',
                $field['type'] === 'date' => $this->isoDate($value),
                isset($field['lookup']) => $this->code($value, $lookups->get($field['lookup'], collect())),
                isset($field['options']) => collect($field['options'])->first(fn (string $option): bool => in_array(mb_strtolower($value), [mb_strtolower($option), mb_strtolower($option[0])], true), $value),
                default => $value,
            };
        }, self::FIELDS);
    }

    /** @return array<string, string> */
    private function details(Task $task): array
    {
        return $task->iwkDetails() + $task->riderExtraDetails();
    }

    /** @return Collection<string, Collection<int, ReferenceValue>> */
    private function lookups(): Collection
    {
        return once(fn (): Collection => ReferenceValue::query()->whereIn('category', array_column(self::FIELDS, 'lookup'))->where('is_active', true)->orderBy('sort_order')->orderBy('code')->get()
            ->filter(fn (ReferenceValue $value): bool => $value->category !== 'business_nature' || str_starts_with($value->code, 'NB'))->groupBy('category'));
    }

    /** @param  Collection<int, ReferenceValue>  $choices */
    private function code(string $value, Collection $choices): string
    {
        $prefix = preg_match('/^([A-Z]{1,2}\d{1,3})\b/i', $value, $match) ? mb_strtoupper($match[1]) : null;
        $choice = $choices->firstWhere('code', $prefix) ?? $choices->first(fn (ReferenceValue $choice): bool => mb_strtolower($choice->label) === mb_strtolower($value));

        return $choice?->code ?? $value;
    }

    /** Blank when an imported date is not one of the usual forms; the imported text itself stays saved. */
    private function isoDate(string $value): string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd.m.Y', 'Y-m-d H:i:s'] as $format) {
            if (CarbonImmutable::hasFormat($value, $format)) {
                return CarbonImmutable::createFromFormat($format, $value)->toDateString();
            }
        }

        return '';
    }
}
