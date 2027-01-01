@props(['value'])
<dl class="grid grid-cols-2 gap-x-6 gap-y-4 text-sm sm:grid-cols-3">
    @foreach([
        'Customer reference' => "$value.id", 'Phone number' => "$value.phone", 'Email' => "$value.email || 'Not on file'",
        'Outstanding amount' => "'RM' + \$store.cc.money($value.outstanding)", 'Due date' => "\$store.cc.formatDate($value.dueDate)", 'Days overdue' => "$value.daysOverdue",
        'Assignment' => "$value.assignment + ', ' + \$store.cc.assignmentName($value.assignment)", 'State' => "$value.state", 'WhatsApp' => "$value.whatsapp ? 'Available' : 'Not available'",
    ] as $label => $expression)
        <div class="min-w-0"><dt class="text-xs text-ink-500">{{ $label }}</dt><dd class="mt-1 font-medium wrap-break-word tabular-nums" x-text="{{ $expression }}"></dd></div>
    @endforeach
</dl>
