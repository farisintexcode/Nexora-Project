@props(['id', 'searchLabel', 'placeholder'])
{{-- Search box with collapsible filters, matching the Assignment register. --}}
<div class="surface grid gap-5 p-4 sm:p-5" x-data="{ filtersOpen: false }">
    <div class="flex flex-col gap-3 sm:flex-row">
        <x-call-centre.search :id="$id.'-search'" :label="$searchLabel" :placeholder="$placeholder" />
        <button type="button" class="btn btn-secondary min-h-11 shrink-0" @click="filtersOpen = !filtersOpen" x-bind:aria-expanded="filtersOpen" aria-controls="{{ $id }}-filters"><x-icon name="filter" class="size-4" />Filters<span class="assignment-filter-count" x-show="filterCount" x-text="filterCount"></span><x-icon name="chevron" class="size-4 transition-transform" x-bind:class="filtersOpen ? '-rotate-90' : 'rotate-90'" /></button>
    </div>
    <div id="{{ $id }}-filters" class="grid gap-5 border-t border-ink-100 pt-5" x-show="filtersOpen" x-cloak>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">{{ $slot }}</div>
        <button type="button" class="min-h-11 justify-self-start text-xs font-semibold text-ink-700 underline decoration-ink-300 underline-offset-4 hover:decoration-brand-accent" @click="clearFilters()">Clear all filters</button>
    </div>
</div>
