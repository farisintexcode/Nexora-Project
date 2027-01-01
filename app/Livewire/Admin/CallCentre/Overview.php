<?php

namespace App\Livewire\Admin\CallCentre;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Call Centre UI prototype: summary of one section's campaigns and channels. */
#[Layout('layouts.admin')]
class Overview extends Component
{
    use LimitsToSection;

    public function render(): View
    {
        return view('livewire.admin.call-centre.overview');
    }
}
