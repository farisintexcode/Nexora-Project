<div class="grid gap-4">
    <fieldset class="grid gap-3 sm:grid-cols-2"><legend class="sr-only">When should the campaign start?</legend>
        <label class="cc-choice"><input type="radio" name="cc-when" value="now" x-model="form.when"><span><span class="font-semibold">Start immediately</span><span class="mt-1 block text-xs leading-5 text-ink-600">Begins as soon as you launch.</span></span></label>
        <label class="cc-choice"><input type="radio" name="cc-when" value="later" x-model="form.when"><span><span class="font-semibold">Schedule for later</span><span class="mt-1 block text-xs leading-5 text-ink-600">Choose a date and start time.</span></span></label>
    </fieldset>
    <div x-show="form.when === 'later'" x-cloak class="grid gap-2 sm:max-w-sm"><x-date-time name="cc-schedule" label="Schedule date and time" model="scheduleAt" :min="now()->timezone(config('dcms.business_timezone'))->toDateString()" /><x-call-centre.form.error field="schedule" /></div>
</div>
