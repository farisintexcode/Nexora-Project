@props(['lines'])
{{-- Assistant on the left, customer on the right, recorded messages full width. --}}
<ol {{ $attributes->class(['grid content-start gap-3']) }}>
    <template x-for="(line, index) in {{ $lines }}" x-bind:key="index">
        <li class="cc-line" x-bind:data-who="line.who"><p class="mb-1 text-[11px] font-semibold text-ink-600" x-text="{ ai: 'AI Voice Assistant', customer: 'Customer', recording: 'Recorded message' }[line.who]"></p><p class="cc-bubble" x-text="line.text"></p></li>
    </template>
</ol>
