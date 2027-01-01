<x-call-centre.shell :section="$section" title="Call Logs" description="Every simulated call from the AI Voice Assistant, Voice Messaging and Smart Dialer, with recordings and transcriptions.">
    <div class="grid min-w-0 gap-4" x-data="ccCallTable()">
        <x-call-centre.filters id="calls" search-label="Search customers" placeholder="Search customer name, reference, phone or call ID...">
            <x-select name="call-campaign" label="Campaign" x-model="filterCampaign"><option value="">All campaigns</option><template x-for="item in campaigns" x-bind:key="item.id"><option x-bind:value="item.id" x-text="item.name"></option></template></x-select>
            <x-select name="call-type" label="Call type" x-model="filterType"><option value="">All call types</option>@foreach(\App\Livewire\Admin\CallCentre\Channel::forSection('calls') as $key => $item)<option value="{{ $key }}">{{ $item['label'] }}</option>@endforeach</x-select>
            <x-select name="call-status" label="Call status" x-model="filterStatus"><option value="">All statuses</option><template x-for="item in callStatuses" x-bind:key="item"><option x-bind:value="item" x-text="item"></option></template></x-select>
            <x-select name="call-outcome" label="Call outcome" x-model="filterOutcome"><option value="">All outcomes</option><template x-for="item in callOutcomes" x-bind:key="item"><option x-bind:value="item" x-text="item"></option></template></x-select>
            <x-date-range name="call-date" label="Call date" from="from" until="until" />
        </x-call-centre.filters>
        <p class="text-sm text-ink-600" aria-live="polite" x-text="pageSummary"></p>
        <x-call-centre.call-table />
    </div>
</x-call-centre.shell>
