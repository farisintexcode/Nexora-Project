@props(['id', 'label', 'placeholder', 'model' => 'search'])
<div {{ $attributes->class(['relative min-w-0 flex-1']) }}>
    <label for="{{ $id }}" class="sr-only">{{ $label }}</label>
    <x-icon name="search" class="pointer-events-none absolute top-1/2 left-4 size-4 -translate-y-1/2 text-ink-500" />
    <input id="{{ $id }}" type="search" class="field pl-11" x-model.debounce.200ms="{{ $model }}" placeholder="{{ $placeholder }}" maxlength="100" autocomplete="off">
</div>
