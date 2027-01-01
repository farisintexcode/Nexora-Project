{{-- Label and value list for the `settings` of a campaign or campaign form. --}}
<dl {{ $attributes->class(['divide-y divide-ink-100 rounded-xl border border-ink-200 text-sm']) }}>
    <template x-for="[label, value] in settings" x-bind:key="label"><div class="grid gap-1 px-4 py-3 sm:grid-cols-[10rem_minmax(0,1fr)] sm:gap-4"><dt class="text-xs leading-5 text-ink-500" x-text="label"></dt><dd class="wrap-break-word whitespace-pre-line" x-text="value"></dd></div></template>
</dl>
