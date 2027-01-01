<x-call-centre.dialog open="$store.cc.callView" label="Call details">
    <div x-data="ccCallDetail()">
        <template x-if="call">
            <div>
                <header class="flex items-start justify-between gap-4 p-5 sm:p-6">
                    <div class="min-w-0"><p class="text-xs text-ink-500 tabular-nums" x-text="call.id"></p><h2 class="mt-1 text-xl font-semibold" x-text="call.customer.name"></h2><div class="mt-3 flex flex-wrap items-center gap-2"><x-call-centre.badge value="call.state" /><x-call-centre.badge value="call.outcome" x-show="call.outcome !== call.state" /></div></div>
                    <button type="button" class="grid size-11 shrink-0 place-items-center rounded-xl border border-ink-200 hover:bg-brand-soft" aria-label="Close" @click="$store.cc.callView = null"><x-icon name="close" class="size-4" /></button>
                </header>
                <div class="px-5 sm:px-6"><nav class="segment-tabs" aria-label="Call information">@foreach(['details' => 'Call details', 'recording' => 'Recording', 'transcript' => 'Transcription', 'customer' => 'Customer'] as $key => $tab)<button type="button" class="segment-tab" x-bind:aria-current="$store.cc.callTab === '{{ $key }}' ? 'page' : null" @click="$store.cc.callTab = '{{ $key }}'">{{ $tab }}</button>@endforeach</nav></div>
                <div class="min-h-72 p-5 sm:p-6">
                    <div x-show="$store.cc.callTab === 'details'" class="grid gap-5">
                        <dl class="grid grid-cols-2 gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
                            <div><dt class="text-xs text-ink-500">Date and time</dt><dd class="mt-1 font-medium tabular-nums" x-text="$store.cc.formatDateTime(call.at)"></dd></div>
                            <div><dt class="text-xs text-ink-500">Duration</dt><dd class="mt-1 font-medium tabular-nums" x-text="call.duration ? $store.cc.clock(call.duration) : 'Not connected'"></dd></div>
                            <div><dt class="text-xs text-ink-500">Phone number</dt><dd class="mt-1 font-medium tabular-nums" x-text="call.customer.phone"></dd></div>
                            <div><dt class="text-xs text-ink-500">Call type</dt><dd class="mt-1 font-medium" x-text="call.type"></dd></div>
                            <div><dt class="text-xs text-ink-500">Handled by</dt><dd class="mt-1 font-medium" x-text="call.modeLabel"></dd></div>
                            <div><dt class="text-xs text-ink-500">Campaign</dt><dd class="mt-1"><button type="button" class="text-left font-medium underline underline-offset-4" @click="const id = call.campaignId; $store.cc.callView = null; $store.cc.openCampaign(id)" x-text="call.campaignName"></button></dd></div>
                        </dl>
                        <p class="rounded-xl bg-ink-50 p-4 text-sm" x-show="nextAction"><strong class="font-semibold">Next step:</strong> <span x-text="nextAction"></span></p>
                    </div>
                    <div x-show="$store.cc.callTab === 'recording'"><template x-if="call.duration"><x-call-centre.audio-player autoplay="$store.cc.callTab === 'recording'" /></template><p x-show="!call.duration" class="empty-state text-sm text-ink-600">No recording. The call was not answered.</p></div>
                    <div x-show="$store.cc.callTab === 'transcript'"><x-call-centre.transcript lines="lines" x-show="call.duration" /><p x-show="!call.duration" class="empty-state text-sm text-ink-600">No transcription. The call was not answered.</p></div>
                    <div x-show="$store.cc.callTab === 'customer'"><x-call-centre.customer-facts value="call.customer" /></div>
                </div>
            </div>
        </template>
    </div>
</x-call-centre.dialog>
