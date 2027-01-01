<?php

namespace App\Livewire\Admin\CallCentre;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Call Centre UI prototype: simulated calls from the three voice channels. */
#[Layout('layouts.admin')]
class CallLogs extends Component
{
    use LimitsToSection;

    public string $from = '';

    public string $until = '';

    public function render(): View
    {
        return view('livewire.admin.call-centre.call-logs');
    }
}
