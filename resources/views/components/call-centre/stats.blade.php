@props(['label', 'columns' => 'sm:grid-cols-2 xl:grid-cols-4'])
{{-- Summary cards for the page's `stats` list. --}}
<section aria-label="{{ $label }}" class="grid grid-cols-1 gap-4 {{ $columns }}">
    <template x-for="stat in stats" x-bind:key="stat.label">
        <div class="metric-card grid content-start gap-2 p-5!">
            <div class="flex items-center justify-between gap-2"><p class="text-xs font-medium text-ink-600" x-text="stat.label"></p><span class="text-ink-500">@foreach(['layers', 'activity', 'users', 'check', 'clock', 'info', 'chart'] as $icon)<x-icon :name="$icon" class="size-4" x-show="stat.icon === '{{ $icon }}'" />@endforeach</span></div>
            <p class="text-3xl font-semibold tracking-tight tabular-nums" x-text="stat.value.toLocaleString()"></p>
            <p class="text-[11px] leading-4 text-ink-500" x-text="stat.hint"></p>
        </div>
    </template>
</section>
