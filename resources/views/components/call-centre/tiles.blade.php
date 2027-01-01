@props(['items' => 'tiles'])
<dl {{ $attributes->class(['grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-[repeat(auto-fit,minmax(8.5rem,1fr))]']) }}>
    <template x-for="tile in {{ $items }}" x-bind:key="tile.label">
        <div class="rounded-xl border border-ink-200 p-4"><dt class="text-xs text-ink-600" x-text="tile.label"></dt><dd class="mt-1.5 text-2xl font-semibold tracking-tight tabular-nums" x-text="tile.value.toLocaleString()"></dd><dd class="mt-1 text-[11px] leading-4 text-ink-500" x-show="tile.hint" x-text="tile.hint"></dd></div>
    </template>
</dl>
