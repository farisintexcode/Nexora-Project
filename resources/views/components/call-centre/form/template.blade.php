@props(['label'])
<x-select name="cc-template" :label="$label" x-bind:value="config.templateId" @change="applyTemplate($event.target.value)"><template x-for="item in templates[form.channel]" x-bind:key="item.id"><option x-bind:value="item.id" x-bind:selected="item.id === config.templateId" x-text="item.name"></option></template></x-select>
