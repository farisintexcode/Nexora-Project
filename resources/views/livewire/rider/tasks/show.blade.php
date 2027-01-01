<section class="rider-page rider-task-detail">
<x-feedback />
<a href="{{ route('rider.tasks.index') }}" class="rider-back-link"><x-icon name="arrow-left" class="size-4" />My Tasks</a>
<div class="surface rider-task-summary grid gap-4 p-5"><div class="flex flex-wrap gap-2"><x-badge tone="brand">{{ $task->work_status==='submitted'?'Completed · awaiting verification':ucfirst(str_replace('_',' ',$task->work_status)) }}</x-badge><x-badge>{{ ucfirst($task->priority_code) }}</x-badge></div><h1 class="text-2xl font-semibold tracking-tight">Task details</h1><p class="text-lg font-medium">{{ $task->source_task_id ?: $task->public_id }} · {{ ($task->importedDetails()['customer_name'] ?? $task->customer->display_name_ciphertext) }}</p><p class="text-sm text-ink-600">Account {{ $task->account->account_number }} · {{ $task->batch->assignment_code }} - {{ $task->batch->name }}</p><p class="text-xs text-ink-500">Due {{ $task->effectiveDue()->timezone(config('dcms.business_timezone'))->format('d M Y · H:i') }} MYT</p>
<div class="grid gap-3 border-t border-ink-100 pt-3 text-sm"><div><p class="text-xs text-ink-500">Location / Address</p><p class="mt-1 whitespace-pre-line">{{ ($task->importedDetails()['address'] ?? null) ?: 'No address supplied.' }}</p></div>@if($task->special_instruction_ciphertext)<div><p class="text-xs text-ink-500">Special Instructions</p><p class="mt-1 whitespace-pre-line">{{ $task->special_instruction_ciphertext }}</p></div>@endif</div>
<dl class="grid gap-3 border-t border-ink-100 pt-3 text-sm sm:grid-cols-3"><div><dt class="text-xs text-ink-500">Outstanding balance</dt><dd class="mt-1 text-xl font-semibold">{{ \App\Support\Money::format($task->latestBalance?->outstandingCents()) }}</dd></div><div><dt class="text-xs text-ink-500">Monthly charge</dt><dd class="mt-1">{{ \App\Support\Money::format($task->latestBalance?->monthlyCents()) }}</dd></div><div><dt class="text-xs text-ink-500">Balance date</dt><dd class="mt-1">{{ $task->latestBalance?->balance_date?->format('d M Y') ?? 'Not provided' }}</dd></div></dl>
@if($task->review_status==='returned')<div role="status" class="rounded-xl bg-red-50 p-4 text-sm text-red-900"><strong>Returned for correction</strong><p class="mt-2 whitespace-pre-line">{{ $returnReason??'Review the correction instructions with your Admin.' }}</p></div>@endif
@if($task->work_status==='unstarted'||$task->review_status==='returned')
@can('execute',$task)<x-button type="button" wire:click="start" wire:loading.attr="disabled">{{ $task->review_status==='returned'?'Start correction':'Start Task' }}</x-button>@endcan
@endif
@if($canEditSubmission)
<x-confirm-action variant="secondary" label="Edit submitted task" title="Edit this submitted task?" message="The task goes back to In progress until you submit it again. Your earlier submission stays in History." action="editSubmission" confirm-label="Edit task" />
@endif
@if($task->lock_version!==$version)<p role="alert" class="text-sm text-red-800">This task changed. <a href="{{ route('rider.tasks.show',$task) }}" class="underline">Reload before saving</a>. Your input is still shown here.</p>@endif
</div>
<nav aria-label="Task sections" class="rider-task-sections">
@foreach(['task'=>'Task','history'=>'History'] as $key=>$label)
<button type="button" wire:click="$set('section','{{ $key }}')" @class(['btn shrink-0 text-xs','btn-primary'=>$section===$key,'btn-secondary'=>$section!==$key]) @if($section===$key) aria-current="page" @endif>{{ $label }}</button>
@endforeach</nav>
@if($section==='task')
@include('livewire.rider.tasks.photos')
@include('livewire.rider.tasks.task-info')
@if($editable)
<form wire:submit="submitTask" class="surface grid gap-4 p-5"><h2 class="text-lg font-semibold">3. Task completed verification</h2>
@if($review['issues'])<div class="rounded-xl bg-amber-50 p-4 text-sm text-amber-950"><p class="font-semibold">Still needed before you can submit</p><ul class="mt-2 grid list-disc gap-1.5 pl-5">@foreach($review['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul></div>@endif
<p class="text-sm">Please click the verification checkbox to submit the complete task.</p>
<label class="flex min-h-11 items-start gap-3 text-sm"><input type="checkbox" wire:model.live="verified" class="mt-0.5 size-5 shrink-0 accent-brand-primary" @disabled((bool) $review['issues']) /><span>I have checked the photos and Task info. This task is complete.</span></label>
@error('verified')<p role="alert" class="text-sm text-red-700">{{ $message }}</p>@enderror
<x-button type="submit" :disabled="!$verified || (bool) $review['issues']" wire:loading.attr="disabled" class="w-full">Submit</x-button>
</form>
@endif
@else
<div class="surface grid gap-4 p-5"><h2 class="text-lg font-semibold">Your task history</h2>@foreach($submissions as $submission)<a href="{{ route('rider.tasks.history',$submission) }}" class="grid gap-2 rounded-xl bg-brand-soft p-4 text-sm"><strong>Submission {{ $submission->submission_version }} · immutable</strong><span class="break-all text-xs">{{ $submission->public_id }}</span><span>{{ $submission->submitted_at->timezone(config('dcms.business_timezone'))->format('d M Y · H:i') }} MYT</span></a>@endforeach
@forelse($visits as $visit)<article class="grid gap-2 border-b border-ink-100 py-3 text-sm"><strong>Site visit{{ ($result = $visit->outcome_code ?? $visit->inspection?->dr_code) ? ' · '.$result : '' }}</strong><span class="text-xs text-ink-500">{{ $visit->occurred_at->timezone(config('dcms.business_timezone'))->format('d M Y · H:i') }} MYT</span><p class="whitespace-pre-line">{{ $visit->visit_remarks_ciphertext }}</p></article>@empty<p class="text-sm text-ink-500">No visits recorded by you.</p>@endforelse<p class="text-xs text-ink-500">Showing your latest 30 visits and 20 submissions. Previous versions remain stored.</p></div>
@endif
</section>
