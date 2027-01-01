@props(['open', 'label', 'size' => 'max-w-3xl'])
{{-- $open is an Alpine path in the store. Closing the dialog clears it. --}}
<dialog x-data x-effect="{{ $open }} ? ($el.open || $el.showModal()) : $el.close()" @close="{{ $open }} = null" @click="if ($event.target === $el) $el.close()" aria-label="{{ $label }}" {{ $attributes->class(['confirmation-dialog', $size]) }}>{{ $slot }}</dialog>
