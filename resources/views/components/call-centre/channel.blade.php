@props(['value', 'label' => true])
<span {{ $attributes->class(['inline-flex min-w-0 items-center gap-2']) }}>
    <span class="grid size-8 shrink-0 place-items-center rounded-lg bg-brand-soft text-brand-dark">@foreach(\App\Livewire\Admin\CallCentre\Channel::CHANNELS as $key => $item)<x-icon :name="$item['icon']" class="size-4" x-show="{{ $value }} === '{{ $key }}'" />@endforeach</span>
    @if($label)<span class="whitespace-nowrap" x-text="$store.cc.channelLabel({{ $value }})"></span>@endif
</span>
