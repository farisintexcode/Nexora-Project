@props(['source' => 'clip', 'autoplay' => null])
{{-- Player for the clip returned by an Alpine expression: { key, duration, url }. --}}
<div x-data="ccPlayer(() => {{ $source }})" @if($autoplay) x-init="$nextTick(() => {{ $autoplay }} && play())" @endif {{ $attributes->class(['flex items-center gap-4 rounded-xl border border-ink-200 bg-ink-50 p-4']) }}>
    <button type="button" class="grid size-11 shrink-0 place-items-center rounded-full bg-brand-accent text-brand-primary transition-colors hover:bg-brand-accent-hover" @click="toggle()" x-bind:aria-label="playing ? 'Pause' : 'Play'"><x-icon name="play" class="size-5" x-show="!playing" /><x-icon name="pause" class="size-5" x-show="playing" x-cloak /></button>
    <div class="min-w-0 flex-1">
        <div class="cc-waveform"><div class="flex h-full items-center gap-0.5" aria-hidden="true"><template x-for="(height, index) in bars" x-bind:key="index"><span x-bind:style="{ height: height + '%' }" x-bind:data-played="index / bars.length < share"></span></template></div><input type="range" min="0" step="0.1" x-bind:max="clip.duration" x-bind:value="position" @input="seek($event.target.value)" aria-label="Playback position" x-bind:aria-valuetext="$store.cc.clock(position)"></div>
        <div class="mt-1.5 flex justify-between text-[11px] text-ink-500 tabular-nums"><span x-text="$store.cc.clock(position)"></span><span x-text="clip.url ? '' : 'Simulated playback, no sound'"></span><span x-text="$store.cc.clock(clip.duration)"></span></div>
    </div>
    {{ $slot }}
</div>
