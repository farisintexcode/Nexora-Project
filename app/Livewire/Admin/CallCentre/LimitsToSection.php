<?php

namespace App\Livewire\Admin\CallCentre;

use Livewire\Attributes\Locked;

/** Keeps a shared prototype page inside Call Centre (calls) or Communications (messages). */
trait LimitsToSection
{
    /** Set from the route once, because later Livewire updates use a different route. */
    #[Locked]
    public string $section = 'calls';

    public function mountLimitsToSection(): void
    {
        $this->section = request()->routeIs('admin.messaging.*') ? 'messages' : 'calls';
    }
}
