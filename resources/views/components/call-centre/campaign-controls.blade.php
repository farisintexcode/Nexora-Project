@props(['campaign' => 'campaign'])
<div {{ $attributes->class(['flex flex-wrap gap-2']) }}>
    <button type="button" class="btn btn-primary btn-sm" x-show="$store.cc.can('start', {{ $campaign }})" @click="$store.cc.start({{ $campaign }})"><x-icon name="play" class="size-4" />Start campaign</button>
    <button type="button" class="btn btn-secondary btn-sm" x-show="$store.cc.can('pause', {{ $campaign }})" @click="$store.cc.pause({{ $campaign }})"><x-icon name="pause" class="size-4" />Pause campaign</button>
    <button type="button" class="btn btn-primary btn-sm" x-show="$store.cc.can('resume', {{ $campaign }})" @click="$store.cc.resume({{ $campaign }})"><x-icon name="play" class="size-4" />Resume campaign</button>
    <button type="button" class="btn btn-danger btn-sm" x-show="$store.cc.can('cancel', {{ $campaign }})" @click="$store.cc.cancel({{ $campaign }})"><x-icon name="stop" class="size-4" /><span x-text="{{ $campaign }}.log.length ? 'Stop campaign' : 'Cancel campaign'"></span></button>
    {{ $slot }}
</div>
