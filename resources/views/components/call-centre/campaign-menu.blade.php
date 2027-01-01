@props(['campaign' => 'campaign'])
{{-- Actions allowed for the campaign's current status. The menu is teleported so a scrolling table cannot cut it off. --}}
<div x-data="{ open: false }" class="flex items-center justify-end gap-1" @keydown.escape="open = false">
    <button type="button" x-ref="trigger" class="assignment-menu-trigger ml-0!" @click="open = !open" x-bind:aria-expanded="open" aria-haspopup="menu" x-bind:aria-label="`Actions for ${ {{ $campaign }}.name }`"><x-icon name="more" class="size-4" /></button>
    <template x-teleport="body">
        <div class="assignment-menu cc-menu" role="menu" x-show="open" x-cloak x-anchor.bottom-end.offset.4="$refs.trigger" @click="open = false" @click.outside="if (!$refs.trigger.contains($event.target)) open = false">
            <button type="button" role="menuitem" @click="$store.cc.openCampaign({{ $campaign }}.id)"><x-icon name="eye" class="size-4" />View details</button>
            <a role="menuitem" x-show="$store.cc.can('edit', {{ $campaign }})" x-bind:href="$store.cc.editUrl({{ $campaign }})"><x-icon name="edit" class="size-4" />Edit</a>
            <button type="button" role="menuitem" @click="$store.cc.duplicate({{ $campaign }})"><x-icon name="copy" class="size-4" />Duplicate</button>
            <button type="button" role="menuitem" x-show="$store.cc.can('start', {{ $campaign }})" @click="$store.cc.start({{ $campaign }})"><x-icon name="play" class="size-4" />Start now</button>
            <button type="button" role="menuitem" x-show="$store.cc.can('pause', {{ $campaign }})" @click="$store.cc.pause({{ $campaign }})"><x-icon name="pause" class="size-4" />Pause</button>
            <button type="button" role="menuitem" x-show="$store.cc.can('resume', {{ $campaign }})" @click="$store.cc.resume({{ $campaign }})"><x-icon name="play" class="size-4" />Resume</button>
            <button type="button" role="menuitem" class="text-red-700" x-show="$store.cc.can('cancel', {{ $campaign }})" @click="$store.cc.cancel({{ $campaign }})"><x-icon name="close" class="size-4" />Cancel</button>
        </div>
    </template>
</div>
