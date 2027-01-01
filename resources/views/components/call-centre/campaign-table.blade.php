@props(['showChannel' => true])
<div class="surface overflow-x-auto" x-show="rows.length">
    <table class="data-table assignment-table cc-dense">
        <caption class="sr-only">Campaigns</caption>
        <thead><tr><th scope="col">Campaign ID</th><th scope="col">Campaign name</th>@if($showChannel)<th scope="col">Channel</th>@endif<th scope="col">Assignment</th><th scope="col" class="text-right">Recipients</th><th scope="col">Scheduled date</th><th scope="col">Status</th><th scope="col">Created by</th><th scope="col" class="relative"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
            <template x-for="campaign in pageRows" x-bind:key="campaign.id">
                <tr>
                    <td class="whitespace-nowrap text-xs tabular-nums" x-text="campaign.id"></td>
                    <td class="assignment-name"><button type="button" class="text-left font-semibold underline decoration-ink-300 underline-offset-4 hover:decoration-brand-primary" @click="$store.cc.openCampaign(campaign.id)" x-text="campaign.name"></button></td>
                    @if($showChannel)<td><x-call-centre.channel value="campaign.channel" /></td>@endif
                    <td class="whitespace-nowrap tabular-nums" x-bind:title="$store.cc.assignmentName(campaign.assignment)" x-text="campaign.assignment || '-'"></td>
                    <td class="text-right tabular-nums" x-text="campaign.recipients.length"></td>
                    <td class="whitespace-nowrap tabular-nums" x-text="$store.cc.scheduleLabel(campaign)"></td>
                    <td><x-call-centre.badge value="campaign.status" /><span class="mt-1 block text-[11px] text-ink-500 tabular-nums" x-show="['Active', 'Paused'].includes(campaign.status)" x-text="`${$store.cc.progress(campaign)}% done`"></span></td>
                    <td class="whitespace-nowrap" x-text="campaign.createdBy"></td>
                    <td><x-call-centre.campaign-menu /></td>
                </tr>
            </template>
        </tbody>
    </table>
</div>
<x-empty-state x-show="!rows.length" x-cloak icon="layers" title="No campaigns found" message="Try a different search, or clear the filters."><button type="button" class="btn btn-secondary" @click="clearFilters()">Clear filters</button></x-empty-state>
<x-call-centre.pager />
