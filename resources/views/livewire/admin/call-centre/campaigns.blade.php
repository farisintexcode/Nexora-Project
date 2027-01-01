@php($area = \App\Livewire\Admin\CallCentre\Channel::SECTIONS[$section])
<x-call-centre.shell :section="$section" title="Campaign Management" :description="$section === 'calls' ? 'Create, schedule and control AI voice, recorded message and dialler campaigns.' : 'Create, schedule and control email, SMS and WhatsApp campaigns.'">
    <x-slot:actions><a class="btn btn-primary" href="{{ route($area['route'].'campaigns.create') }}"><x-icon name="plus" class="size-4" />Create Campaign</a></x-slot:actions>
    <div class="grid min-w-0 gap-4" x-data="ccCampaignTable()">
        <x-call-centre.filters id="campaigns" search-label="Search campaigns" placeholder="Search by ID, name or assignment...">
            <x-select name="campaign-channel" label="Communication channel" x-model="filterChannel"><option value="">All channels</option>@foreach(\App\Livewire\Admin\CallCentre\Channel::forSection($section) as $key => $item)<option value="{{ $key }}">{{ $item['label'] }}</option>@endforeach</x-select>
            <x-select name="campaign-status" label="Campaign status" x-model="filterStatus"><option value="">All statuses</option><template x-for="status in statuses" x-bind:key="status"><option x-bind:value="status" x-text="status"></option></template></x-select>
            <x-date-range name="campaign-date" label="Scheduled date" from="from" until="until" />
        </x-call-centre.filters>
        <p class="text-sm text-ink-600" aria-live="polite" x-text="pageSummary"></p>
        <x-call-centre.campaign-table />
    </div>
</x-call-centre.shell>
