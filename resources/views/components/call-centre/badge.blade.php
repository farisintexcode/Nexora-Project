@props(['value'])
{{-- Status or outcome badge for an Alpine expression; the store picks the tone. --}}
<span {{ $attributes->class(['badge whitespace-nowrap']) }} x-bind:class="$store.cc.tone({{ $value }})"><span x-show="['Active', 'In call'].includes({{ $value }})" class="cc-live-dot" aria-hidden="true"></span><span x-text="{{ $value }}"></span></span>
