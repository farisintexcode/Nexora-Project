{{-- Daily limit and simulated test email. --}}
<div class="grid gap-5 md:grid-cols-2">
    <div class="grid content-start gap-3 rounded-xl border border-ink-200 p-4 text-xs text-ink-600">
        <div class="flex justify-between gap-2"><span class="font-semibold text-ink-700">Daily sending limit</span><span class="tabular-nums" x-text="`${emailLimit.limit.toLocaleString()} emails per day`"></span></div>
        <div class="flex h-2 gap-0.5 overflow-hidden rounded-full bg-ink-100" aria-hidden="true"><div class="chart-bar rounded-full!" x-bind:style="{ width: emailLimit.usedWidth + '%' }"></div><div class="bg-brand-accent" x-bind:style="{ width: emailLimit.plannedWidth + '%' }"></div></div>
        <p class="tabular-nums" x-text="`${emailLimit.used} sent today + ${emailLimit.planned} in this campaign. ${emailLimit.left} left.`"></p>
    </div>
    <div class="grid content-start gap-2"><label for="cc-test" class="field-label">Send a test email (simulated)</label><div class="flex gap-2"><input id="cc-test" type="email" class="field min-w-0" placeholder="name@example.com" x-model="testAddress" @keydown.enter.prevent="sendTest()"><button type="button" class="btn btn-secondary shrink-0" @click="sendTest()">Send test</button></div><x-call-centre.form.error field="test" /></div>
</div>
