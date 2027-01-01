<?php

namespace App\Livewire\Admin\CallCentre;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Call Centre UI prototype: results for one section's channels. */
#[Layout('layouts.admin')]
class Reports extends Component
{
    use LimitsToSection;

    public function render(): View
    {
        return view('livewire.admin.call-centre.reports');
    }
}
