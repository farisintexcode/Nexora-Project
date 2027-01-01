<dl {{ $attributes->class(['grid gap-3 text-sm']) }}>
    @foreach(['Campaign' => "form.name || 'Not named yet'", 'Channel' => "cc.channelLabel(form.channel) || 'Not chosen'", 'Assignment' => "form.assignment ? `\${form.assignment}, \${cc.assignmentName(form.assignment)}` : 'Not chosen'", 'Total recipients' => 'form.recipients.length', 'Schedule' => "form.when === 'now' ? 'Starts immediately' : (cc.formatDateTime(\$wire.scheduleAt) || 'Choose a date and time')"] as $label => $expression)
        <div class="flex items-baseline justify-between gap-4"><dt class="shrink-0 text-xs text-ink-500">{{ $label }}</dt><dd class="min-w-0 text-right font-medium wrap-break-word tabular-nums" x-text="{{ $expression }}"></dd></div>
    @endforeach
</dl>
