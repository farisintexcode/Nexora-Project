<x-call-centre.dialog open="$store.cc.customerView" label="Customer information" size="max-w-2xl">
    <template x-if="$store.cc.customerView">
        <div class="grid gap-6 p-5 sm:p-6" x-data="{ get customer() { return $store.cc.customerById[$store.cc.customerView] } }">
            <header class="flex items-start justify-between gap-4"><div><p class="text-xs text-ink-500">Customer information</p><h2 class="mt-1 text-xl font-semibold" x-text="customer?.name"></h2></div><button type="button" class="grid size-11 shrink-0 place-items-center rounded-xl border border-ink-200 hover:bg-brand-soft" aria-label="Close" @click="$store.cc.customerView = null"><x-icon name="close" class="size-4" /></button></header>
            <template x-if="customer"><x-call-centre.customer-facts value="customer" /></template>
        </div>
    </template>
</x-call-centre.dialog>
