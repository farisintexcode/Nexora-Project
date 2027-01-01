{{-- Settings for the selected channel. --}}
<div class="grid min-w-0 gap-5">
    <template x-if="form.channel === 'email'">
        <div class="grid gap-5">
            <div class="grid gap-4 sm:grid-cols-2"><div class="grid content-start gap-2"><x-input name="cc-senderName" label="Sender name" x-model="config.senderName" maxlength="60" required /><x-call-centre.form.error field="senderName" /></div><x-input name="cc-senderEmail" label="Sender email" type="email" x-model="config.senderEmail" maxlength="100" /></div>
            <x-call-centre.form.template label="Email template" />
            <div class="grid gap-2"><x-input name="cc-subject" label="Email subject" x-model="config.subject" maxlength="150" required /><x-call-centre.form.error field="subject" /></div>
            <x-call-centre.form.editor field="body" label="Email content" rows="11" format="**" />
        </div>
    </template>
    <template x-if="form.channel === 'sms'">
        <div class="grid gap-5">
            <x-call-centre.form.template label="SMS template" />
            <x-call-centre.form.editor field="body" label="Message" rows="5" />
            <div class="grid gap-3 rounded-xl border border-ink-200 p-4 text-xs text-ink-600">
                <div class="flex flex-wrap justify-between gap-2 tabular-nums"><span x-text="`${smsInfo.length} characters after filling in placeholders`"></span><span x-text="`${smsInfo.length} / ${smsInfo.capacity}`"></span></div>
                <x-call-centre.progress value="Math.min(100, smsInfo.length / smsInfo.capacity * 100)" label="Message length" />
                <p><strong class="font-semibold tabular-nums" x-text="`${smsInfo.segments} SMS ${smsInfo.segments === 1 ? 'segment' : 'segments'}`"></strong> per customer, about <span class="tabular-nums" x-text="smsInfo.total"></span> in total. <span x-show="smsInfo.unicode">Special characters shorten each segment to 70 characters.</span></p>
            </div>
        </div>
    </template>
    <template x-if="form.channel === 'whatsapp'">
        <div class="grid gap-5">
            <x-call-centre.form.template label="WhatsApp template" />
            <x-call-centre.form.editor field="body" label="Message" rows="8" format="*" />
            <x-select name="cc-attachment" label="Media attachment (placeholder)" x-model="config.attachment"><option value="">No attachment</option><option value="account-statement.pdf">Document: account-statement.pdf</option><option value="payment-guide.jpg">Image: payment-guide.jpg</option></x-select>
        </div>
    </template>
    <template x-if="form.channel === 'smart-dialer'">
        <div class="grid gap-5">
            <fieldset class="grid gap-3"><legend class="field-label">Who handles answered calls?</legend><div class="mt-2 grid gap-3 sm:grid-cols-2">
                <label class="cc-choice"><input type="radio" name="cc-mode" value="ai-voice" x-model="config.mode"><span><span class="font-semibold">AI Voice Assistant</span><span class="mt-1 block text-xs leading-5 text-ink-600">Two-way conversation. The assistant responds to the customer.</span></span></label>
                <label class="cc-choice"><input type="radio" name="cc-mode" value="voice-messaging" x-model="config.mode"><span><span class="font-semibold">Voice Messaging</span><span class="mt-1 block text-xs leading-5 text-ink-600">One-way. The customer hears your recorded message.</span></span></label>
            </div></fieldset>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-select name="cc-concurrent" label="Maximum concurrent calls" x-model.number="config.concurrent">@foreach([1, 3, 5, 8, 10] as $lines)<option value="{{ $lines }}">{{ $lines }}</option>@endforeach</x-select>
                <x-select name="cc-interval" label="Calling interval" x-model.number="config.interval">@foreach([5, 10, 20, 30, 60] as $seconds)<option value="{{ $seconds }}">{{ $seconds }} seconds</option>@endforeach</x-select>
                <x-select name="cc-retries" label="Retry attempts" x-model.number="config.retries">@foreach([0, 1, 2, 3] as $retries)<option value="{{ $retries }}">{{ $retries }}</option>@endforeach</x-select>
                <x-select name="cc-retry-interval" label="Retry interval" x-model.number="config.retryInterval" x-bind:disabled="config.retries === 0">@foreach([15, 30, 60, 120] as $minutes)<option value="{{ $minutes }}">{{ $minutes }} minutes</option>@endforeach</x-select>
                <x-input name="cc-hours-from" label="Calling hours from" type="time" x-model="config.hoursFrom" />
                <x-input name="cc-hours-until" label="Calling hours until" type="time" x-model="config.hoursUntil" />
            </div>
            <x-call-centre.form.error field="hours" />
        </div>
    </template>
    <template x-if="usesAi"><x-call-centre.form.ai /></template>
    <template x-if="usesRecording"><x-call-centre.form.recording /></template>
    <template x-if="form.channel === 'ai-voice'"><x-select name="cc-pacing" label="Calling interval" x-model.number="config.interval">@foreach([15, 30, 60, 120] as $seconds)<option value="{{ $seconds }}">{{ $seconds }} seconds between calls</option>@endforeach</x-select></template>
    <template x-if="usesAi || usesRecording"><div class="grid gap-2"><x-input name="cc-officeNumber" label="Office contact number" type="tel" x-model="config.officeNumber" maxlength="20" required /><x-call-centre.form.error field="officeNumber" /></div></template>
</div>
