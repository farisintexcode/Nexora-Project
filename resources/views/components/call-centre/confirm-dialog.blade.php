<x-call-centre.dialog open="$store.cc.confirmation" label="Confirm action" size="max-w-md">
    <template x-if="$store.cc.confirmation">
        <div class="p-6 text-center sm:p-8">
            <span class="icon-tile" x-bind:class="$store.cc.confirmation.tone === 'danger' && 'border-red-200 bg-red-50 text-red-800'"><x-icon name="info" x-show="$store.cc.confirmation.tone === 'danger'" /><x-icon name="shield" x-show="$store.cc.confirmation.tone !== 'danger'" /></span>
            <h2 class="mt-5 text-xl font-semibold" x-text="$store.cc.confirmation.title"></h2>
            <p class="mt-3 text-sm leading-6 text-ink-600" x-text="$store.cc.confirmation.message"></p>
            <div class="mt-7 flex flex-wrap justify-center gap-3">
                <x-button type="button" variant="secondary" @click="$store.cc.confirmation = null"><span x-text="$store.cc.confirmation.cancelLabel"></span></x-button>
                <button type="button" class="btn" x-bind:class="$store.cc.confirmation.tone === 'danger' ? 'btn-danger' : 'btn-primary'" @click="$store.cc.confirm()" x-text="$store.cc.confirmation.confirmLabel"></button>
            </div>
        </div>
    </template>
</x-call-centre.dialog>
