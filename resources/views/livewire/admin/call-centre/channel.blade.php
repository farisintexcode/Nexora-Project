@php($isDialer = $channel === 'smart-dialer')
<x-call-centre.shell :section="$section" :title="$details['label']" :description="$details['description']" x-data="{ tab: new URLSearchParams(location.search).get('tab') === 'compose' ? 'compose' : 'results' }" @cc-campaign-saved="tab = 'results'; window.scrollTo({ top: 0 })">
    <x-slot:actions><button type="button" class="btn btn-primary" x-show="tab !== 'compose'" @click="tab = 'compose'"><x-icon name="plus" class="size-4" />New {{ $details['label'] }} campaign</button></x-slot:actions>
    <nav class="segment-tabs" aria-label="{{ $details['label'] }} sections">
        @foreach(array_filter(['results' => $isDialer ? 'Live monitoring' : 'Results', 'compose' => 'New campaign', 'records' => $details['voice'] ? 'Call records' : null]) as $key => $label)<button type="button" class="segment-tab" x-bind:aria-current="tab === '{{ $key }}' ? 'page' : null" @click="tab = '{{ $key }}'">{{ $label }}</button>@endforeach
    </nav>

    <div x-show="tab === 'results'" class="grid min-w-0 gap-6">
        <section class="surface grid min-w-0 gap-5 p-5 sm:p-6" x-data="ccMonitor('{{ $channel }}')" @cc-campaign-saved.window="selected = $event.detail.id" aria-label="Campaign results">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div class="w-full sm:w-96"><x-select name="cc-monitor" label="Show results for" x-model="selected"><option value="all">All {{ $details['label'] }} campaigns</option><template x-for="item in $store.cc.ofChannel(channel)" x-bind:key="item.id"><option x-bind:value="item.id" x-bind:selected="item.id === selected" x-text="`${item.name} (${item.status})`"></option></template></x-select></div>
                <template x-if="campaign"><x-call-centre.campaign-controls class="items-center"><button type="button" class="btn btn-secondary btn-sm" @click="$store.cc.openCampaign(campaign.id)">View details</button></x-call-centre.campaign-controls></template>
            </div>
            <div class="grid gap-3">
                <div class="flex flex-wrap items-center justify-between gap-3 text-xs"><div class="flex items-center gap-3"><template x-if="campaign"><x-call-centre.badge value="campaign.status" /></template><span class="text-ink-600 tabular-nums" x-text="`${result.processed} of ${result.total} contacted`"></span></div><span class="text-lg font-semibold tabular-nums" x-text="`${progress}%`"></span></div>
                <x-call-centre.progress value="progress" class="h-3" />
            </div>
            <x-call-centre.tiles />
            <div class="grid min-w-0 gap-3" x-show="campaign">
                <div class="flex flex-wrap items-center justify-between gap-3"><div><h2 class="text-base font-semibold">{{ $isDialer ? 'Live activity' : 'Latest activity' }}</h2><p class="mt-0.5 text-xs text-ink-500">The simulation runs faster than real time.</p></div><label class="flex items-center gap-2 text-xs" x-show="campaign?.status === 'Active'">Demo speed<select class="field min-h-9 w-auto py-1.5 text-xs" x-model.number="$store.cc.speed"><option value="1">1×</option><option value="2">2×</option><option value="5">5×</option></select></label></div>
                <div class="overflow-x-auto rounded-xl border border-ink-200" x-show="activityRows.length"><table class="data-table assignment-table"><thead><tr><th scope="col">Customer</th><th scope="col">{{ $channel === 'email' ? 'Email address' : 'Phone number' }}</th><th scope="col">Status</th>@if($details['voice'])<th scope="col" class="text-right">Duration</th><th scope="col">{{ $isDialer ? 'Call handling mode' : 'Handled by' }}</th><th scope="col">Outcome</th>@endif<th scope="col">Time</th></tr></thead><tbody>
                    <template x-for="row in activityRows" x-bind:key="row.id"><tr><td class="min-w-40 font-semibold" x-text="row.customer.name"></td><td class="whitespace-nowrap tabular-nums" x-text="row.customer.{{ $channel === 'email' ? 'email' : 'phone' }}"></td><td><x-call-centre.badge value="row.state" /></td>@if($details['voice'])<td class="text-right tabular-nums" x-text="row.duration ? $store.cc.clock(row.duration) : '-'"></td><td class="whitespace-nowrap" x-text="row.modeLabel"></td><td class="whitespace-nowrap" x-text="row.outcome"></td>@endif<td class="whitespace-nowrap tabular-nums" x-text="row.live ? 'Now' : $store.cc.formatDateTime(row.at)"></td></tr></template>
                </tbody></table></div>
                <p x-show="!activityRows.length" class="rounded-xl border border-dashed border-ink-200 bg-ink-50 p-6 text-center text-sm text-ink-600">No activity yet. Start the campaign to see results here.</p>
            </div>
        </section>
        <section class="grid min-w-0 gap-4" x-data="ccCampaignTable('{{ $channel }}')" aria-labelledby="channel-campaigns-heading">
            <div class="flex flex-wrap items-center justify-between gap-3"><h2 id="channel-campaigns-heading" class="text-lg font-semibold tracking-tight">{{ $details['label'] }} campaigns</h2><x-call-centre.search id="channel-campaign-search" label="Search campaigns" placeholder="Search campaigns" class="w-full sm:max-w-72" /></div>
            <x-call-centre.campaign-table :show-channel="false" />
        </section>
    </div>

    <div x-show="tab === 'compose'" x-cloak class="grid min-w-0 items-start gap-6 xl:grid-cols-[minmax(0,1fr)_23rem]" x-data="ccCampaignForm({ channel: '{{ $channel }}' })">
        <div class="grid min-w-0 gap-6">
            @foreach(['details' => 'Campaign details', 'customers' => 'Recipients', 'message' => ['email' => 'Email content', 'sms' => 'SMS message', 'whatsapp' => 'WhatsApp message', 'ai-voice' => 'Voice and conversation', 'voice-messaging' => 'Audio message', 'smart-dialer' => 'Dialling configuration'][$channel], 'schedule' => 'Schedule'] as $part => $heading)
                <section class="surface min-w-0 p-5 sm:p-6"><h2 class="mb-5 flex items-center gap-3 text-lg font-semibold"><span class="step-number">{{ $loop->iteration }}</span>{{ $heading }}</h2><x-dynamic-component :component="'call-centre.form.'.$part" />@if($part === 'schedule' && $channel === 'email')<div class="mt-6"><x-call-centre.form.email-sending /></div>@endif</section>
            @endforeach
            <section class="surface p-5 sm:p-6"><h2 class="mb-5 flex items-center gap-3 text-lg font-semibold"><span class="step-number">5</span>Review and launch</h2><x-call-centre.form.summary /><div class="mt-6 flex flex-wrap justify-end gap-3 border-t border-ink-100 pt-5"><x-button type="button" variant="secondary" @click="saveDraft()">Save as draft</x-button><x-button type="button" @click="launch()"><x-icon name="play" class="size-4" /><span x-text="form.when === 'now' ? 'Launch campaign' : 'Schedule campaign'"></span></x-button></div></section>
        </div>
        <aside class="min-w-0 rounded-2xl xl:sticky xl:top-28 xl:max-h-[calc(100dvh-8rem)] xl:overflow-y-auto">
            <section class="surface p-5"><h2 class="mb-4 text-base font-semibold">Preview</h2><x-call-centre.form.preview /></section>
        </aside>
    </div>

    @if($details['voice'])
    <div x-show="tab === 'records'" x-cloak class="grid min-w-0 gap-4" x-data="ccCallTable('{{ $channel }}')">
        <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_14rem_14rem]"><x-call-centre.search id="record-search" label="Search calls" placeholder="Search customer, phone or call ID" /><select class="field" aria-label="Call status" x-model="filterStatus"><option value="">All statuses</option><template x-for="item in callStatuses" x-bind:key="item"><option x-bind:value="item" x-text="item"></option></template></select><select class="field" aria-label="Call outcome" x-model="filterOutcome"><option value="">All outcomes</option><template x-for="item in callOutcomes" x-bind:key="item"><option x-bind:value="item" x-text="item"></option></template></select></div>
        <x-call-centre.call-table compact />
    </div>
    @endif
</x-call-centre.shell>
