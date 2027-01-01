<div class="grid gap-5">
    <div class="grid gap-2"><x-input name="cc-name" label="Campaign name" x-model="form.name" maxlength="80" placeholder="e.g. Klang Valley January Reminder" required /><x-call-centre.form.error field="name" /></div>
    <x-textarea name="cc-description" label="Campaign description" x-model="form.description" rows="2" maxlength="250" placeholder="What is this campaign for? (optional)" />
</div>
