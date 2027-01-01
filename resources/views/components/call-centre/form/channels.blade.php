@props(['section'])
<fieldset class="grid gap-3"><legend class="sr-only">Communication channel</legend>
    <div class="grid gap-3 md:grid-cols-2">
        @foreach(\App\Livewire\Admin\CallCentre\Channel::forSection($section) as $key => $item)
            <label class="cc-choice"><input type="radio" name="cc-channel" value="{{ $key }}" x-bind:checked="form.channel === '{{ $key }}'" @change="chooseChannel('{{ $key }}')"><span class="min-w-0 flex-1"><span class="flex items-center gap-2 font-semibold"><x-icon :name="$item['icon']" class="size-4" />{{ $item['label'] }}</span><span class="mt-1 block text-xs leading-5 text-ink-600">{{ $item['description'] }}</span></span></label>
        @endforeach
    </div>
    <x-call-centre.form.error field="channel" />
</fieldset>
