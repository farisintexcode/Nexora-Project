@props(['value', 'label' => 'Campaign progress'])
<div {{ $attributes->class(['h-2 overflow-hidden rounded-full bg-ink-100']) }} role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="{{ $value }}"><div class="h-full rounded-full bg-brand-accent transition-[width] duration-500" x-bind:style="{ width: {{ $value }} + '%' }"></div></div>
