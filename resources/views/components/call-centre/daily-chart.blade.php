@props(['section', 'height' => 'h-52'])
{{-- Grouped daily bars for the page's `daily` series. --}}
<figure>
    <div class="flex {{ $height }} items-end gap-1 sm:gap-2">
        <template x-for="day in daily" x-bind:key="day.key">
            <div class="group relative flex h-full min-w-0 flex-1 flex-col justify-end gap-2" tabindex="0" x-bind:aria-label="`${day.key}: ${day.attempted} attempted, ${day.successful} successful`">
                <div class="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 rounded-lg border border-ink-200 bg-white px-3 py-2 text-[11px] leading-5 whitespace-nowrap shadow-lg group-hover:block group-focus:block"><p class="font-semibold" x-text="day.key"></p><p x-text="`${day.attempted} attempted`"></p><p x-text="`${day.successful} successful`"></p></div>
                <div class="flex min-h-0 flex-1 items-end justify-center gap-0.5">
                    <div class="w-full max-w-4" x-bind:class="day.attempted ? 'chart-bar' : 'bg-ink-100'" x-bind:style="{ height: day.attemptedHeight + '%' }"></div>
                    <div class="w-full max-w-4" x-bind:class="day.successful ? 'chart-bar-secondary' : 'bg-ink-100'" x-bind:style="{ height: day.successfulHeight + '%' }"></div>
                </div>
                <span class="truncate text-center text-[10px] text-ink-500 tabular-nums" x-text="day.label"></span>
            </div>
        </template>
    </div>
    <figcaption class="mt-4 flex flex-wrap items-center gap-x-5 gap-y-2 border-t border-ink-100 pt-4 text-[11px] text-ink-500"><span class="inline-flex items-center gap-1.5"><span class="chart-bar inline-block size-2.5"></span>Contacts attempted</span><span class="inline-flex items-center gap-1.5"><span class="chart-bar-secondary inline-block size-2.5"></span>Successful contacts</span><span>Successful means {{ $section === 'calls' ? 'answered' : 'delivered' }}.</span></figcaption>
</figure>
