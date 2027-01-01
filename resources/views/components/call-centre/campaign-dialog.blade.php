<x-call-centre.dialog open="$store.cc.campaignView" label="Campaign details" size="max-w-4xl">
    <div x-data="ccCampaignDetail()">
        <template x-if="campaign">
            <div>
                <header class="flex items-start justify-between gap-4 border-b border-ink-200 p-5 sm:p-6">
                    <div class="min-w-0"><p class="text-xs text-ink-500 tabular-nums" x-text="campaign.id"></p><h2 class="mt-1 text-xl font-semibold" x-text="campaign.name"></h2><p class="mt-1 text-sm text-ink-600" x-text="campaign.description || 'No description'"></p><div class="mt-3 flex flex-wrap items-center gap-3 text-xs"><x-call-centre.badge value="campaign.status" /><x-call-centre.channel value="campaign.channel" /></div></div>
                    <button type="button" class="grid size-11 shrink-0 place-items-center rounded-xl border border-ink-200 hover:bg-brand-soft" aria-label="Close" @click="$store.cc.campaignView = null"><x-icon name="close" class="size-4" /></button>
                </header>
                <div class="grid gap-6 p-5 sm:p-6">
                    <dl class="grid grid-cols-2 gap-x-6 gap-y-4 text-sm sm:grid-cols-4">
                        <div><dt class="text-xs text-ink-500">Assignment</dt><dd class="mt-1 font-medium" x-text="campaign.assignment || 'Not chosen'"></dd><dd class="text-xs text-ink-500" x-text="cc.assignmentName(campaign.assignment)"></dd></div>
                        <div><dt class="text-xs text-ink-500">Recipients</dt><dd class="mt-1 font-medium tabular-nums" x-text="campaign.recipients.length"></dd></div>
                        <div><dt class="text-xs text-ink-500">Schedule</dt><dd class="mt-1 font-medium tabular-nums" x-text="cc.scheduleLabel(campaign)"></dd></div>
                        <div><dt class="text-xs text-ink-500">Created by</dt><dd class="mt-1 font-medium" x-text="campaign.createdBy"></dd><dd class="text-xs text-ink-500" x-text="cc.formatDateTime(campaign.createdAt)"></dd></div>
                    </dl>
                    <section class="grid gap-3" x-show="campaign.log.length || campaign.status === 'Active'">
                        <div class="flex items-center justify-between gap-3 text-sm"><h3 class="font-semibold">Results</h3><span class="text-xs text-ink-600 tabular-nums" x-text="`${campaign.log.length} of ${campaign.recipients.length} contacted (${cc.progress(campaign)}%)`"></span></div>
                        <x-call-centre.progress value="cc.progress(campaign)" />
                        <x-call-centre.tiles />
                    </section>
                    <div class="grid gap-6 md:grid-cols-[minmax(0,1fr)_16rem]">
                        <section class="min-w-0"><h3 class="text-sm font-semibold">Configuration</h3><x-call-centre.settings class="mt-3" /></section>
                        <section><h3 class="text-sm font-semibold">Campaign history</h3><ol class="mt-3 grid gap-3 text-xs"><template x-for="(event, index) in history" x-bind:key="index"><li class="border-l-2 border-ink-200 pl-3"><p class="first-letter:uppercase" x-text="event.text"></p><p class="mt-0.5 text-ink-500 tabular-nums" x-text="cc.formatDateTime(event.at)"></p></li></template></ol></section>
                    </div>
                </div>
                <footer class="flex flex-wrap items-center justify-between gap-3 border-t border-ink-200 p-5 sm:px-6">
                    <x-call-centre.campaign-controls />
                    <div class="flex flex-wrap gap-2"><a class="btn btn-secondary btn-sm" x-show="cc.can('edit', campaign)" x-bind:href="cc.editUrl(campaign)"><x-icon name="edit" class="size-4" />Edit</a><button type="button" class="btn btn-secondary btn-sm" @click="cc.openCampaign(cc.duplicate(campaign).id)"><x-icon name="copy" class="size-4" />Duplicate</button><a class="btn btn-secondary btn-sm" x-show="campaign.log.length || campaign.status === 'Active'" x-bind:href="cc.channelUrl(campaign.channel, `?campaign=${campaign.id}`)">Open results<x-icon name="arrow-right" class="size-4" /></a></div>
                </footer>
            </div>
        </template>
    </div>
</x-call-centre.dialog>
