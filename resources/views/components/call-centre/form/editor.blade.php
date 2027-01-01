@props(['field', 'label', 'rows' => 6, 'format' => null, 'placeholders' => true])
{{-- Message editor with formatting buttons and customer placeholders. $field is a key of the channel's config. --}}
<div class="grid gap-2">
    <div class="flex flex-wrap items-end justify-between gap-2">
        <label for="cc-{{ $field }}" class="field-label">{{ $label }}</label>
        @if($format)<div class="flex gap-1" role="group" aria-label="Text formatting"><button type="button" class="cc-placeholder font-sans! font-bold" aria-label="Bold" @click="insert('{{ $field }}', '{{ $format }}', '{{ $format }}')">B</button><button type="button" class="cc-placeholder font-sans! italic" aria-label="Italic" @click="insert('{{ $field }}', '_', '_')">I</button>@if($format === '**')<button type="button" class="cc-placeholder font-sans!" @click="insert('{{ $field }}', '\n- ')">List</button>@endif</div>@endif
    </div>
    <textarea id="cc-{{ $field }}" rows="{{ $rows }}" maxlength="3000" class="field leading-6" x-model="config.{{ $field }}" x-bind:aria-invalid="!!errors.{{ $field }}"></textarea>
    @if($placeholders)<div class="flex flex-wrap items-center gap-1.5"><span class="mr-1 text-xs text-ink-500">Insert:</span><template x-for="name in placeholders" x-bind:key="name"><button type="button" class="cc-placeholder" x-text="placeholder(name)" @click="insert('{{ $field }}', placeholder(name))"></button></template></div>@endif
    <x-call-centre.form.error :field="$field" />
</div>
