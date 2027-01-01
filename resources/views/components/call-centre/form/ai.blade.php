{{-- AI Voice Assistant settings; the Smart Dialer reuses them when AI handles answered calls. --}}
<div class="grid gap-5">
    <div class="grid gap-4 sm:grid-cols-3">
        <x-select name="cc-voice" label="Voice" x-model="config.voice"><template x-for="item in voices" x-bind:key="item"><option x-bind:value="item" x-bind:selected="item === config.voice" x-text="item"></option></template></x-select>
        <x-select name="cc-language" label="Language" x-model="config.language"><template x-for="item in languages" x-bind:key="item"><option x-bind:value="item" x-bind:selected="item === config.language" x-text="item"></option></template></x-select>
        <div class="grid content-start gap-2"><label for="cc-speed" class="field-label">Voice speed: <span x-text="`${config.speed}×`"></span></label><input id="cc-speed" type="range" min="0.75" max="1.5" step="0.05" class="min-h-12 w-full accent-brand-accent" x-model.number="config.speed"></div>
    </div>
    <x-call-centre.form.editor field="greeting" label="Greeting message" rows="2" :placeholders="false" />
    <x-select name="cc-script-template" label="Script template" x-bind:value="config.scriptId" @change="applyScript($event.target.value)"><template x-for="item in scripts" x-bind:key="item.id"><option x-bind:value="item.id" x-bind:selected="item.id === config.scriptId" x-text="item.name"></option></template></x-select>
    <x-call-centre.form.editor field="script" label="Conversation script" rows="4" />
    <x-call-centre.form.editor field="paymentInstructions" label="Payment reminder instructions" rows="2" :placeholders="false" />
</div>
