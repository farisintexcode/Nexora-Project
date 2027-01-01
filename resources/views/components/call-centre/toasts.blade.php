{{-- A popover, so new messages also appear above an open dialog. --}}
<div popover="manual" class="cc-toasts" role="status" aria-live="polite" x-data x-effect="if ($store.cc.toasts.length) { if ($el.matches(':popover-open')) $el.hidePopover(); $el.showPopover() } else if ($el.matches(':popover-open')) $el.hidePopover()">
    <template x-for="toast in $store.cc.toasts" x-bind:key="toast.id">
        <div class="cc-toast" x-bind:data-tone="toast.tone">
            <x-icon name="check" class="size-4" x-show="toast.tone === 'success'" /><x-icon name="info" class="size-4" x-show="toast.tone !== 'success'" />
            <p class="min-w-0 flex-1" x-text="toast.message"></p>
            <button type="button" class="grid size-8 shrink-0 place-items-center rounded-lg text-ink-500 hover:bg-brand-soft" aria-label="Dismiss" @click="$store.cc.dismiss(toast.id)"><x-icon name="close" class="size-3.5" /></button>
        </div>
    </template>
</div>
