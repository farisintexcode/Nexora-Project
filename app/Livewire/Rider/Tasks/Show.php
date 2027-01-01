<?php

namespace App\Livewire\Rider\Tasks;

use App\Actions\Tasks\RiderWork;
use App\Actions\Tasks\TaskProof;
use App\Enums\BatchStatus;
use App\Models\ReferenceValue;
use App\Models\Task;
use App\Services\Tasks\CompletionChecklist;
use App\Services\Tasks\RiderAccess;
use App\Services\Tasks\RiderTaskDetails;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/** M06 / UI22–23, UI49–51: one page from photos to Task info, Update, verification and Submit. */
#[Layout('layouts.rider')]
class Show extends Component
{
    use WithFileUploads;

    /** Image types in the order the Rider takes them. Payment Evidence joins them for a payment claim. */
    private const IMAGE_TYPES = ['street_sign', 'premise_1', 'premise_2', 'meter'];

    #[Locked]
    public int $taskId;

    #[Locked]
    public int $version;

    #[Locked]
    public string $submissionKey;

    #[Locked]
    public string $digest = '';

    #[Url]
    public string $section = 'task';

    /** @var array<string, string> RiderTaskDetails::FIELDS key => value */
    public array $details = [];

    /** @var array<string, string> the details as last loaded or updated */
    #[Locked]
    public array $savedDetails = [];

    public bool $verified = false;

    public array $photos = [];

    public array $scanValues = [];

    #[Locked]
    public array $scanResults = [];

    #[Locked]
    public array $confirmedScans = [];

    public $camera;

    public string $category = '';

    public function mount(Task $task): void
    {
        abort_unless(app(RiderAccess::class)->current(Auth::user(), $task), 404);
        $this->taskId = $task->id;
        $this->version = $task->lock_version;
        $this->submissionKey = (string) Str::uuid7();
        $this->loadDetails($task);
    }

    private function loadDetails(Task $task): void
    {
        $visit = $task->activities()->where('activity_type_code', 'visit')->where('performed_by', Auth::id())->latest('id')->first();
        $this->details = $this->savedDetails = app(RiderTaskDetails::class)->form($task, $visit);
    }

    private function task(): Task
    {
        $task = Task::query()->findOrFail($this->taskId);
        abort_unless(app(RiderAccess::class)->current(Auth::user(), $task), 404);

        return $task;
    }

    public function start(RiderWork $work): void
    {
        $task = $work->start(Auth::user(), $this->task(), $this->version);
        $this->version = $task->lock_version;
        session()->flash('status', 'Task started. Upload your photos, then fill in Task info.');
        $this->section = 'task';
        $this->submissionKey = (string) Str::uuid7();
        $this->clearVerification();
    }

    /** Opens a submitted task again with its photos and Task info, until the Rider submits it once more. */
    public function editSubmission(RiderWork $work): void
    {
        $this->resetErrorBag();
        $task = $work->editSubmission(Auth::user(), $this->task(), $this->version);
        $this->version = $task->lock_version;
        $this->submissionKey = (string) Str::uuid7();
        $this->loadDetails($task);
        $this->section = 'task';
        $this->clearVerification();
        session()->flash('status', 'You can now edit the photos and Task info. Submit again when you finish.');
    }

    public function updateDetails(RiderWork $work): void
    {
        $this->resetErrorBag();
        try {
            $work->updateDetails(Auth::user(), $this->task(), $this->version, $this->details);
        } catch (ValidationException $error) {
            throw ValidationException::withMessages(collect($error->errors())->mapWithKeys(fn (array $messages, string $key): array => [isset(RiderTaskDetails::FIELDS[$key]) ? 'details.'.$key : $key => $messages])->all());
        }
        $task = $this->task();
        $this->version = $task->lock_version;
        $this->loadDetails($task);
        $this->clearVerification();
        session()->flash('status', 'Task info updated.');
    }

    public function uploadProof(TaskProof $proof): void
    {
        $this->resetErrorBag();
        $this->validate([
            'category' => ['required', Rule::in($this->imageTypes())],
            'photos' => ['required', 'array', 'min:1', 'max:10'], 'photos.*' => ['required', 'file', 'max:'.config('task_execution.max_image_kib')],
        ], ['category.required' => 'Choose the image type first.', 'category.in' => 'Choose an image type from the list.']);
        foreach ($this->photos as $index => $photo) {
            if ($this->category === 'meter' && ! isset($this->confirmedScans[$index])) {
                throw ValidationException::withMessages(['proof' => 'Confirm the meter number on every selected photo before uploading.']);
            }
            try {
                $proof->upload(Auth::user(), $this->task(), $this->version, $photo, $this->category, null, $this->confirmedScans[$index] ?? null);
            } catch (ValidationException $error) {
                throw $error;
            } catch (\RuntimeException) {
                $this->addError('proof', 'Private upload is unavailable. Your selected files can be retried.');

                return;
            }
            $this->version = $this->task()->lock_version;
            $this->clearVerification();
            $this->discardPhoto($index);
        }
        $this->photos = [];
        $this->category = '';
        session()->flash('status', TaskProof::scanRequired() ? 'Photo saved privately. The scan is pending; only clean photos can be submitted.' : 'Photo saved privately.');
    }

    public function discardPhoto(int $index): void
    {
        unset($this->photos[$index], $this->scanResults[$index], $this->scanValues[$index], $this->confirmedScans[$index]);
    }

    public function updatedCamera(): void
    {
        if ($this->camera) {
            $this->photos[] = $this->camera;
            $this->camera = null;
            $this->updatedPhotos();
        }
    }

    /** A meter photo is read for its number, which the Rider confirms before it is saved. */
    public function updatedPhotos(): void
    {
        $this->validate(['photos' => ['array', 'max:10']]);
        if ($this->category !== 'meter') {
            return;
        }
        foreach ($this->photos as $index => $photo) {
            $hash = hash_file('sha256', $photo->getRealPath());
            if (($this->scanResults[$index]['file_hash'] ?? null) === $hash) {
                continue;
            }
            unset($this->confirmedScans[$index]);
            $this->scanResults[$index] = app(TaskProof::class)->scanIdentifier(Auth::user(), $this->task(), $photo, 'meter');
            $this->scanValues[$index] = $this->scanResults[$index]['detected'] ?? '';
        }
    }

    public function updatedCategory(): void
    {
        $this->scanResults = $this->confirmedScans = $this->scanValues = [];
        $this->updatedPhotos();
    }

    public function updatedScanValues(): void
    {
        $this->confirmedScans = [];
    }

    public function confirmScan(int $index): void
    {
        $task = $this->task();
        Gate::authorize('execute', $task);
        abort_unless(isset($this->photos[$index], $this->scanResults[$index]), 404);
        $this->validate(['scanValues.'.$index => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ._\/-]*$/']]);
        $result = $this->scanResults[$index];
        if ($result['file_hash'] !== hash_file('sha256', $this->photos[$index]->getRealPath())) {
            throw ValidationException::withMessages(['proof' => 'The selected photo changed. Scan and confirm it again.']);
        }
        $this->confirmedScans[$index] = $result + ['value' => trim($this->scanValues[$index]), 'confirmed' => true];
    }

    public function removeProof(string $reference, TaskProof $proof): void
    {
        $proof->remove(Auth::user(), $this->task(), $this->version, $reference);
        $this->version = $this->task()->lock_version;
        $this->clearVerification();
        session()->flash('status', 'Photo removed. Retained evidence history is unchanged.');
    }

    public function retryScan(string $reference, TaskProof $proof): void
    {
        $proof->retry(Auth::user(), $this->task(), $this->version, $reference);
        $this->version = $this->task()->lock_version;
        $this->clearVerification();
        session()->flash('status', 'Scan retry queued.');
    }

    /** Ticking the checkbox pins exactly what is saved now; a later change needs a new tick. */
    public function updatedVerified(CompletionChecklist $checklist): void
    {
        $this->resetErrorBag();
        $this->digest = '';
        if (! $this->verified || $this->hasUnsavedWork()) {
            return;
        }
        $task = $this->task();
        Gate::authorize('execute', $task);
        if ($this->version !== $task->lock_version) {
            $this->verified = false;
            $this->addError('version', 'This task changed. Reload and review before submitting.');

            return;
        }
        $this->digest = $checklist->review($task, Auth::user())['digest'];
    }

    public function updatedDetails(): void
    {
        if ($this->verified) {
            $this->hasUnsavedWork();
        }
    }

    public function submitTask(RiderWork $work): void
    {
        $this->resetErrorBag();
        if ($this->hasUnsavedWork()) {
            return;
        }
        if (! $this->verified) {
            throw ValidationException::withMessages(['verified' => 'Please click the verification checkbox to submit the complete task.']);
        }
        try {
            $submission = $work->submit(Auth::user(), $this->task(), $this->version, $this->submissionKey, $this->digest);
        } catch (ValidationException $error) {
            $this->clearVerification();
            throw $error;
        }
        $task = $this->task();
        $this->version = $task->lock_version;
        $this->clearVerification();
        $this->section = 'history';
        session()->flash('status', ($task->work_status === 'completed' ? 'Task completed and verified automatically · ' : 'Task completed and submitted. Awaiting Admin verification · ').$submission->public_id);
        $this->dispatch('rider-task-completed');
    }

    /** Unticks the verification and says what is not saved yet. */
    private function hasUnsavedWork(): bool
    {
        $message = match (true) {
            $this->details != $this->savedDetails => ['details', 'Press Update to save your changed Task info first.'],
            $this->photos !== [] => ['proof', 'Save or remove the selected photos first.'],
            default => null,
        };
        if ($message === null) {
            return false;
        }
        $this->clearVerification();
        $this->addError(...$message);

        return true;
    }

    private function clearVerification(): void
    {
        $this->verified = false;
        $this->digest = '';
    }

    /** @return list<string> */
    private function imageTypes(): array
    {
        return in_array('DR01', [$this->details['dr_code'] ?? '', $this->savedDetails['dr_code'] ?? ''], true) ? [...self::IMAGE_TYPES, 'payment_evidence'] : self::IMAGE_TYPES;
    }

    public function render(CompletionChecklist $checklist, RiderTaskDetails $details, RiderAccess $access): View
    {
        Gate::authorize('use-rider-interface');
        $task = $this->task()->load(['batch', 'customer.contacts', 'account.property', 'currentAllocation', 'latestBalance']);
        if ($this->section !== 'history') {
            $this->section = 'task';
        }
        $types = $this->imageTypes();
        $review = $checklist->review($task, Auth::user());
        $editable = Auth::user()->can('execute', $task) && $task->batch->status === BatchStatus::Active && $task->work_status === 'in_progress' && $task->review_status === 'none';

        return view('livewire.rider.tasks.show', [
            'task' => $task, 'review' => $review,
            'imageLabels' => ReferenceValue::query()->where('category', 'image_category')->pluck('label', 'code'),
            'imageTypes' => ReferenceValue::query()->where('category', 'image_category')->where('is_active', true)->whereIn('code', $types)->get()->sortBy(fn (ReferenceValue $type): int|false => array_search($type->code, $types, true)),
            'fileDetails' => $details->fileDetails($task), 'fields' => RiderTaskDetails::FIELDS, 'options' => $details->options($this->details),
            'editable' => $editable, 'canEditSubmission' => $access->canEditSubmission(Auth::user(), $task),
            'canRemovePhotos' => $editable && $review['visit'] && ! $checklist->submitted($task, $review['visit']),
            'visits' => $task->activities()->where('activity_type_code', 'visit')->where('performed_by', Auth::id())->with('inspection')->latest('id')->limit(30)->get(),
            'submissions' => $task->submissions()->where('submitted_by', Auth::id())->latest('submission_version')->limit(20)->get(),
            'returnReason' => $task->reviews()->where('decision', 'returned')->latest('submission_version')->first()?->reason ?? $task->history()->where('event_code', 'returned')->latest('id')->value('reason'),
        ]);
    }
}
