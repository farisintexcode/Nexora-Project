{{-- What the customer receives, filled in with one selected customer at a time. --}}
<div class="grid min-w-0 gap-4">
    <div class="flex items-center justify-between gap-2 rounded-xl bg-ink-50 px-2 py-1 text-xs">
        <button type="button" class="date-range-nav" aria-label="Previous customer" x-bind:disabled="previewCustomers.length < 2" @click="stepPreview(-1)"><x-icon name="chevron" class="size-4 rotate-180" /></button>
        <p class="min-w-0 truncate text-center"><span class="text-ink-500">Previewing</span> <strong class="font-semibold" x-text="previewCustomer.name"></strong></p>
        <button type="button" class="date-range-nav" aria-label="Next customer" x-bind:disabled="previewCustomers.length < 2" @click="stepPreview(1)"><x-icon name="chevron" class="size-4" /></button>
    </div>
    <template x-if="form.channel === 'email'">
        <article class="overflow-hidden rounded-xl border border-ink-200" aria-label="Email preview">
            <header class="grid gap-1 border-b border-ink-200 bg-ink-50 p-4 text-xs text-ink-600"><h3 class="text-sm font-semibold text-brand-dark" x-text="fill(config.subject) || '(No subject)'"></h3><p class="wrap-break-word" x-text="`From: ${config.senderName} <${config.senderEmail}>`"></p><p class="wrap-break-word" x-text="`To: ${previewCustomer.email ?? 'No email address'}`"></p></header>
            <div class="h-1.5 bg-brand-accent"></div>
            <div class="p-5 text-sm leading-6 wrap-break-word whitespace-pre-line" x-html="rich(config.body)"></div>
            <footer class="border-t border-ink-200 px-5 py-3 text-[11px] text-ink-500">Nexora Collections · 03-1234 5678</footer>
        </article>
    </template>
    <template x-if="form.channel === 'sms'">
        <div class="cc-phone" aria-label="SMS preview"><p class="border-b border-ink-200 py-3 text-center text-xs font-semibold" x-text="config.senderId"></p><div class="grid min-h-72 content-start gap-2 p-4"><p class="text-center text-[11px] text-ink-500" x-text="`To ${previewCustomer.phone}`"></p><p class="rounded-2xl rounded-bl-sm bg-ink-100 px-4 py-2.5 text-[13px] leading-5 wrap-break-word whitespace-pre-line" x-text="fill(config.body) || 'Your message appears here.'"></p></div></div>
    </template>
    <template x-if="form.channel === 'whatsapp'">
        <div class="cc-phone" aria-label="WhatsApp preview"><div class="cc-whatsapp-header flex items-center gap-3 px-4 py-3"><span class="grid size-8 place-items-center rounded-full bg-white/20 text-xs font-semibold">N</span><div><p class="text-sm font-semibold">Nexora Collections</p><p class="text-[11px] opacity-80">Business account</p></div></div><div class="cc-whatsapp min-h-80 p-3"><div class="cc-whatsapp-bubble"><div x-show="config.attachment" class="mb-2 flex items-center gap-2 rounded bg-black/5 p-3 text-xs"><x-icon name="file" class="size-5" /><span class="min-w-0 truncate" x-text="config.attachment"></span></div><p class="wrap-break-word whitespace-pre-line" x-html="rich(config.body)"></p><p class="mt-1 text-right text-[10px] opacity-60" x-text="cc.formatTime(cc.now)"></p></div></div></div>
    </template>
    <template x-if="usesAi">
        <div x-data="ccConversation()" class="grid gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-semibold">Simulated conversation</h3><x-badge tone="brand">Two-way</x-badge></div>
            <div class="grid gap-1.5" role="group" aria-label="Customer response"><template x-for="(item, key) in scenarios" x-bind:key="key"><button type="button" class="cc-choice min-h-10 items-center py-2! text-xs!" x-bind:aria-pressed="scenario === key" @click="choose(key)"><span class="flex-1" x-text="item.label"></span><x-icon name="play" class="size-3.5 text-ink-500" /></button></template></div>
            <div x-ref="thread" class="h-64 overflow-y-auto rounded-xl border border-ink-200 bg-ink-50 p-4" tabindex="0" aria-label="Conversation">
                <p x-show="!shown && !upcoming" class="grid h-full place-items-center text-center text-sm text-ink-500">Choose a customer response to see how the assistant replies.</p>
                <x-call-centre.transcript lines="visible" />
                <p x-show="upcoming" x-cloak class="mt-3 text-xs text-ink-500" x-bind:class="upcoming === 'customer' && 'text-right'" x-text="upcoming === 'ai' ? 'Assistant is speaking…' : 'Customer is speaking…'"></p>
            </div>
            <div x-show="finished" x-cloak class="grid gap-2 rounded-xl border border-ink-200 p-4 text-sm"><div class="flex flex-wrap items-center gap-2"><span class="font-semibold">Outcome</span><x-call-centre.badge value="scenarios[scenario].outcome" /></div><p class="text-xs leading-5 text-ink-600" x-text="scenarios[scenario].next"></p></div>
            <p class="field-help" x-show="config.language !== 'English (Malaysia)'">Customer replies are shown in English in this prototype.</p>
        </div>
    </template>
    <template x-if="usesRecording">
        <div class="grid gap-4">
            <div class="flex flex-wrap items-center justify-between gap-2"><h3 class="text-sm font-semibold">What the customer hears</h3><x-badge>One-way</x-badge></div>
            <ol class="grid gap-3 text-sm">
                @foreach(['`Nexora calls ${previewCustomer.phone}`', "config.audio ? `\${config.audio.name} plays once (\${cc.clock(config.audio.duration)})` : 'No audio chosen yet'", "'The call ends. The customer cannot reply or start a conversation.'"] as $step)
                    <li class="flex items-start gap-3"><span class="step-number">{{ $loop->iteration }}</span><span class="min-w-0 pt-0.5 wrap-break-word" x-text="{{ $step }}"></span></li>
                @endforeach
            </ol>
        </div>
    </template>
</div>
