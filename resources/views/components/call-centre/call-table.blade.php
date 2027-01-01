@props(['compact' => false])
{{-- Call records for the surrounding ccCallTable. Compact drops the columns a channel page already implies. --}}
<div class="surface overflow-x-auto" x-show="rows.length">
    <table class="data-table assignment-table cc-dense">
        <caption class="sr-only">Simulated call records</caption>
        <thead><tr><th scope="col">Call ID</th><th scope="col">Customer</th><th scope="col">Phone number</th><th scope="col">Campaign</th>@unless($compact)<th scope="col">Call type</th>@endunless<th scope="col">Date and time</th><th scope="col" class="text-right">Duration</th><th scope="col">Status</th><th scope="col">Outcome</th><th scope="col" class="relative"><span class="sr-only">Actions</span></th></tr></thead>
        <tbody>
            <template x-for="call in pageRows" x-bind:key="call.id">
                <tr>
                    <td class="whitespace-nowrap text-xs tabular-nums" x-text="call.id"></td>
                    <td class="min-w-36"><button type="button" class="text-left font-semibold underline decoration-ink-300 underline-offset-4 hover:decoration-brand-primary" @click="$store.cc.openCustomer(call.customer.id)" x-text="call.customer.name"></button><span class="block text-xs text-ink-500" x-text="call.customer.id"></span></td>
                    <td class="whitespace-nowrap tabular-nums" x-text="call.customer.phone"></td>
                    <td class="min-w-32" x-text="call.campaignName"></td>
                    @unless($compact)<td x-text="call.type"></td>@endunless
                    <td class="whitespace-nowrap tabular-nums" ><span x-text="$store.cc.formatDate(call.at)"></span><span class="block text-xs text-ink-500" x-text="$store.cc.formatTime(call.at)"></span></td>
                    <td class="text-right tabular-nums" x-text="call.duration ? $store.cc.clock(call.duration) : '-'"></td>
                    <td><x-call-centre.badge value="call.state" /></td>
                    <td x-text="call.outcome"></td>
                    <td>
                        <div x-data="{ open: false }" class="flex items-center justify-end gap-1" @keydown.escape="open = false">
                            <button type="button" x-ref="trigger" class="assignment-menu-trigger ml-0!" @click="open = !open" x-bind:aria-expanded="open" aria-haspopup="menu" x-bind:aria-label="`Actions for ${call.id}`"><x-icon name="more" class="size-4" /></button>
                            <template x-teleport="body">
                                <div class="assignment-menu cc-menu" role="menu" x-show="open" x-cloak x-anchor.bottom-end.offset.4="$refs.trigger" @click="open = false" @click.outside="if (!$refs.trigger.contains($event.target)) open = false">
                                    <button type="button" role="menuitem" @click="$store.cc.openCall(call)"><x-icon name="eye" class="size-4" />View details</button>
                                    <button type="button" role="menuitem" x-bind:disabled="!call.duration" @click="$store.cc.openCall(call, 'recording')"><x-icon name="play" class="size-4" />Play recording</button>
                                    <button type="button" role="menuitem" x-bind:disabled="!call.duration" @click="$store.cc.openCall(call, 'transcript')"><x-icon name="file" class="size-4" />View transcription</button>
                                    <button type="button" role="menuitem" @click="$store.cc.openCustomer(call.customer.id)"><x-icon name="user" class="size-4" />View customer</button>
                                </div>
                            </template>
                        </div>
                    </td>
                </tr>
            </template>
        </tbody>
    </table>
</div>
<x-empty-state x-show="!rows.length" x-cloak icon="phone" title="No calls found" message="Try a different search, or clear the filters."><button type="button" class="btn btn-secondary" @click="clearFilters()">Clear filters</button></x-empty-state>
<x-call-centre.pager />
