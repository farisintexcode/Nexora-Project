@props(['field'])
<p {{ $attributes->class(['text-sm text-red-700']) }} role="alert" x-show="errors.{{ $field }}" x-cloak x-text="errors.{{ $field }}"></p>
