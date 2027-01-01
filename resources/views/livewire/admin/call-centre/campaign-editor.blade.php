@php($area = \App\Livewire\Admin\CallCentre\Channel::SECTIONS[$section])
<x-call-centre.shell :section="$section" title="Create campaign" description="Six steps from campaign name to launch. You can save a draft at any time." x-data="ccCampaignForm({ wizard: true })">
    <x-slot:actions><a class="btn btn-secondary" href="{{ route($area['route'].'campaigns.index') }}"><x-icon name="arrow-left" class="size-4" />All campaigns</a></x-slot:actions>
    <p x-show="form.id" x-cloak class="rounded-xl border border-ink-200 bg-brand-soft px-4 py-3 text-sm" x-text="`Editing ${form.id}`"></p>
    <ol class="grid grid-cols-3 gap-2 lg:grid-cols-6" aria-label="Campaign steps">
        <template x-for="(label, index) in steps" x-bind:key="label"><li><button type="button" class="flex h-full w-full items-start gap-2 border-t-3 pt-3 text-left text-xs leading-5 disabled:cursor-default" x-bind:class="step > index ? 'border-brand-accent font-semibold' : 'border-ink-200 text-ink-500'" x-bind:disabled="index + 1 > step" x-bind:aria-current="step === index + 1 ? 'step' : null" @click="go(index + 1)"><span x-text="`${index + 1}.`"></span><span x-text="label"></span></button></li></template>
    </ol>
    <section class="surface min-w-0 p-5 sm:p-7">
        <h2 x-ref="stepHeading" tabindex="-1" class="mb-6 text-xl font-semibold outline-none" x-text="steps[step - 1]"></h2>
        <div x-show="step === 1" class="max-w-2xl"><x-call-centre.form.details /></div>
        <div x-show="step === 2" x-cloak><x-call-centre.form.channels :section="$section" /></div>
        <div x-show="step === 3" x-cloak><x-call-centre.form.customers /></div>
        <div x-show="step === 4" x-cloak class="grid min-w-0 gap-8 xl:grid-cols-[minmax(0,1fr)_24rem]"><x-call-centre.form.message /><div class="min-w-0 xl:border-l xl:border-ink-200 xl:pl-8"><x-call-centre.form.preview /></div></div>
        <div x-show="step === 5" x-cloak class="grid max-w-3xl gap-6"><x-call-centre.form.schedule /><template x-if="form.channel === 'email'"><x-call-centre.form.email-sending /></template></div>
        <div x-show="step === 6" x-cloak class="grid gap-8 lg:grid-cols-[20rem_minmax(0,1fr)]"><div><h3 class="mb-4 text-sm font-semibold">Campaign summary</h3><x-call-centre.form.summary /></div><div class="min-w-0"><h3 class="mb-4 text-sm font-semibold">Configuration</h3><x-call-centre.settings /></div></div>
        <div class="mt-8 flex flex-wrap items-center justify-between gap-3 border-t border-ink-100 pt-5">
            <x-button type="button" variant="secondary" x-bind:disabled="step === 1" @click="go(step - 1)"><x-icon name="arrow-left" class="size-4" />Back</x-button>
            <div class="flex flex-wrap gap-3"><x-button type="button" variant="secondary" @click="saveDraft()">Save as draft</x-button><x-button type="button" x-show="step < 6" @click="next()">Continue<x-icon name="arrow-right" class="size-4" /></x-button><x-button type="button" x-show="step === 6" x-cloak @click="launch()"><x-icon name="check" class="size-4" /><span x-text="form.when === 'now' ? 'Confirm and launch' : 'Confirm and schedule'"></span></x-button></div>
        </div>
    </section>
</x-call-centre.shell>
