@props(['title', 'description', 'section'])
@php
    $area = \App\Livewire\Admin\CallCentre\Channel::SECTIONS[$section];
    $boot = [
        'channels' => array_map(fn (array $channel): array => \Illuminate\Support\Arr::only($channel, ['label', 'voice']), \App\Livewire\Admin\CallCentre\Channel::CHANNELS),
        'section' => $section,
        'user' => auth()->user()->name,
        'urls' => [
            'campaigns' => route($area['route'].'campaigns.index'),
            'create' => route($area['route'].'campaigns.create'),
            'channel' => route($area['route'].'channel', '__channel__'),
        ],
    ];
@endphp
{{-- Wraps every Call Centre and Communications prototype page: page header, mock-data notice, shared dialogs and toasts. --}}
<section {{ $attributes->class(['grid min-w-0 gap-6']) }}>
    <script type="application/json" id="call-centre-boot">@json($boot)</script>
    @vite('resources/js/call-centre/index.js')
    <x-page-header :title="$title" :eyebrow="$area['label']" :description="$description">
        <x-slot:actions>{{ $actions ?? '' }}</x-slot:actions>
    </x-page-header>
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1 rounded-xl border border-ink-200 bg-ink-50 px-4 py-1.5 text-xs text-ink-600">
        <p class="flex items-center gap-2"><x-icon name="info" class="size-4" /><span><strong class="font-semibold">Prototype with sample data.</strong> No real customer is messaged or called.</span></p>
        <button type="button" class="min-h-9 font-semibold underline underline-offset-4" x-data @click="$store.cc.reset()">Reset demo data</button>
    </div>
    {{ $slot }}
    <x-call-centre.campaign-dialog />
    <x-call-centre.call-dialog />
    <x-call-centre.customer-dialog />
    <x-call-centre.confirm-dialog />
    <x-call-centre.toasts />
</section>
