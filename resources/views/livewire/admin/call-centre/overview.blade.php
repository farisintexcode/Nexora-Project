@php($area = \App\Livewire\Admin\CallCentre\Channel::SECTIONS[$section])
<x-call-centre.shell :section="$section" :title="$area['label']" :description="$section === 'calls' ? 'Manage outbound calling activities and call campaign performance from one place.' : 'Manage email, SMS and WhatsApp campaigns and their performance from one place.'" x-data="ccOverview()">
    <x-slot:actions><a class="btn btn-primary" href="{{ route($area['route'].'campaigns.create') }}"><x-icon name="plus" class="size-4" />Create Campaign</a></x-slot:actions>

    <x-call-centre.stats :label="$area['label'].' summary'" columns="sm:grid-cols-2 lg:grid-cols-3" />

    <div class="grid min-w-0 gap-6 xl:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
        <section class="surface min-w-0 p-5 sm:p-6" aria-labelledby="performance-heading"><h2 id="performance-heading" class="text-lg font-semibold tracking-tight">Campaign performance</h2><p class="mt-1 mb-6 text-xs text-ink-500">Customer contacts over the last 14 days</p><x-call-centre.daily-chart :section="$section" /></section>
        <section class="surface min-w-0 p-5 sm:p-6" aria-labelledby="breakdown-heading"><h2 id="breakdown-heading" class="text-lg font-semibold tracking-tight">{{ $section === 'calls' ? 'Call channels' : 'Message channels' }}</h2><p class="mt-1 mb-5 text-xs text-ink-500">Contacts attempted on each channel</p>
            <ul class="grid gap-4"><template x-for="row in channelRows" x-bind:key="row.channel"><li><a x-bind:href="cc.channelUrl(row.channel)" class="group grid gap-1.5 text-xs"><span class="flex justify-between gap-3"><span class="font-medium group-hover:underline" x-text="cc.channelLabel(row.channel)"></span><span class="text-ink-600 tabular-nums" x-text="`${row.contacts} (${row.share}%)`"></span></span><span class="h-2 rounded-full bg-ink-100"><span class="chart-bar block h-full rounded-full!" x-bind:style="{ width: row.width + '%' }"></span></span></a></li></template></ul>
        </section>
    </div>

    <section class="grid gap-4" aria-labelledby="quick-heading"><h2 id="quick-heading" class="text-lg font-semibold tracking-tight">Quick actions</h2>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <a class="action-tile p-4!" href="{{ route($area['route'].'campaigns.create') }}"><x-icon name="plus" /><span class="font-semibold">Create campaign</span></a>
            @foreach(array_intersect_key(['email' => 'Send email', 'sms' => 'Send SMS', 'whatsapp' => 'Send WhatsApp', 'ai-voice' => 'Start AI Voice Assistant', 'voice-messaging' => 'Create voice message', 'smart-dialer' => 'Create Smart Dialer activity'], \App\Livewire\Admin\CallCentre\Channel::forSection($section)) as $key => $label)
                <a class="action-tile p-4!" href="{{ route($area['route'].'channel', [$key, 'tab' => 'compose']) }}"><x-icon :name="\App\Livewire\Admin\CallCentre\Channel::CHANNELS[$key]['icon']" /><span class="font-semibold">{{ $label }}</span></a>
            @endforeach
        </div>
    </section>

    <div class="grid min-w-0 gap-6 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <section class="surface min-w-0 overflow-hidden" aria-labelledby="recent-heading">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4"><h2 id="recent-heading" class="text-lg font-semibold tracking-tight">Recent campaigns</h2><a href="{{ route($area['route'].'campaigns.index') }}" class="inline-flex min-h-11 items-center gap-2 text-xs font-semibold">View all campaigns<x-icon name="arrow-right" class="size-4" /></a></div>
            <div class="overflow-x-auto"><table class="data-table assignment-table"><thead><tr><th scope="col">Campaign</th><th scope="col">Channel</th><th scope="col" class="text-right">Recipients</th><th scope="col">Schedule</th><th scope="col">Status</th><th scope="col" class="relative"><span class="sr-only">Actions</span></th></tr></thead><tbody><template x-for="campaign in recent" x-bind:key="campaign.id"><tr><td class="min-w-44"><button type="button" class="text-left font-semibold underline decoration-ink-300 underline-offset-4 hover:decoration-brand-primary" @click="cc.openCampaign(campaign.id)" x-text="campaign.name"></button><span class="block text-xs text-ink-500 tabular-nums" x-text="campaign.id"></span></td><td><x-call-centre.channel value="campaign.channel" /></td><td class="text-right tabular-nums" x-text="campaign.recipients.length"></td><td class="whitespace-nowrap tabular-nums" x-text="cc.scheduleLabel(campaign)"></td><td><x-call-centre.badge value="campaign.status" /></td><td><x-call-centre.campaign-menu /></td></tr></template></tbody></table></div>
        </section>
        <section class="surface p-5" aria-labelledby="activity-heading"><h2 id="activity-heading" class="text-lg font-semibold tracking-tight">Recent activities</h2>
            <ul class="mt-4 grid gap-4"><template x-for="event in cc.activity.slice(0, 7)" x-bind:key="`${event.campaignId}-${event.at}-${event.text}`"><li class="flex gap-3 text-xs leading-5"><x-call-centre.channel value="event.channel" :label="false" /><p class="min-w-0"><button type="button" class="text-left font-semibold hover:underline" @click="cc.openCampaign(event.campaignId)" x-text="event.name"></button> <span x-text="event.text"></span><span class="block text-ink-500 tabular-nums" x-text="cc.formatDateTime(event.at)"></span></p></li></template></ul>
        </section>
    </div>
</x-call-centre.shell>
