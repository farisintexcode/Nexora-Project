{{-- Assignment and customer selection, shared by every channel. --}}
<div class="grid min-w-0 gap-4">
    <div class="grid gap-2">
        <x-select name="cc-assignment" label="Assignment" required x-bind:value="form.assignment" @change="chooseAssignment($event.target.value)"><option value="">Choose an assignment</option><template x-for="item in cc.assignments" x-bind:key="item.id"><option x-bind:value="item.id" x-bind:selected="item.id === form.assignment" x-text="`${item.id} - ${item.name} (${item.size} customers)`"></option></template></x-select>
        <x-call-centre.form.error field="assignment" />
    </div>
    <p x-show="!form.assignment" class="rounded-xl border border-dashed border-ink-200 bg-ink-50 p-6 text-center text-sm text-ink-600">Choose an assignment to see its customers.</p>
    <div x-show="form.assignment" x-cloak class="grid min-w-0 gap-4">
        <div class="grid gap-3 md:grid-cols-[minmax(0,1fr)_11rem_11rem]">
            <x-call-centre.search id="cc-customer-search" label="Search customers" placeholder="Search name, reference or phone" />
            <select class="field" aria-label="Filter by days overdue" x-model="filterOverdue"><option value="">Any overdue age</option><option value="30">Up to 30 days</option><option value="90">31 to 90 days</option><option value="91">Over 90 days</option></select>
            <select class="field" aria-label="Filter by state" x-model="filterState"><option value="">All states</option><template x-for="state in states" x-bind:key="state"><option x-bind:value="state" x-text="state"></option></template></select>
        </div>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <button type="button" class="btn btn-secondary btn-sm" @click="toggleAll()" x-bind:disabled="!matchingEligible.length"><x-icon name="check" class="size-4" /><span x-text="allMatchingSelected ? `Clear ${matchingEligible.length} customers` : `Select all ${matchingEligible.length} eligible customers`"></span></button>
            <label class="flex min-h-9 cursor-pointer items-center gap-2 text-xs"><input type="checkbox" class="size-4" x-model="eligibleOnly">Show eligible customers only</label>
        </div>
        <div class="overflow-x-auto rounded-xl border border-ink-200">
            <table class="data-table assignment-table">
                <caption class="sr-only">Customers in the assignment</caption>
                <thead><tr><th scope="col" class="relative"><span class="sr-only">Select</span></th><th scope="col">Customer</th><th scope="col">Phone number</th><th scope="col" class="text-right">Outstanding (RM)</th><th scope="col" class="text-right">Days overdue</th><th scope="col">State</th></tr></thead>
                <tbody>
                    <template x-for="customer in pageRows" x-bind:key="customer.id">
                        <tr x-data="{ get reason() { return cc.ineligibility(customer, form.channel) } }">
                            <td class="w-10"><input type="checkbox" class="size-4" x-bind:value="customer.id" x-model="form.recipients" x-bind:disabled="!!reason" x-bind:aria-label="`Select ${customer.name}`" @change="delete errors.recipients"></td>
                            <td class="min-w-48"><span class="font-semibold" x-text="customer.name"></span><span class="block text-xs text-ink-500"><span x-text="customer.id"></span><span x-show="reason" class="text-red-700" x-text="` · ${reason}`"></span></span></td>
                            <td class="whitespace-nowrap tabular-nums" x-text="customer.phone"></td>
                            <td class="text-right tabular-nums" x-text="cc.money(customer.outstanding)"></td>
                            <td class="text-right tabular-nums" x-text="customer.daysOverdue"></td>
                            <td class="whitespace-nowrap" x-text="customer.state"></td>
                        </tr>
                    </template>
                    <tr x-show="!rows.length"><td colspan="6" class="py-8 text-center text-ink-500">No customers match these filters.</td></tr>
                </tbody>
            </table>
        </div>
        <x-call-centre.pager />
        <p class="flex flex-wrap items-baseline gap-x-2 rounded-xl bg-brand-soft px-4 py-3 text-sm" aria-live="polite"><strong class="font-semibold tabular-nums" x-text="`${form.recipients.length} recipients selected`"></strong><span class="text-ink-600" x-text="`of ${eligible.length} eligible · RM${cc.money(selectedOutstanding)} outstanding`"></span></p>
    </div>
    <x-call-centre.form.error field="recipients" />
</div>
