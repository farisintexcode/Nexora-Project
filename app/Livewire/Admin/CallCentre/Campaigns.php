<?php

namespace App\Livewire\Admin\CallCentre;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Call Centre UI prototype: campaign register. The date filter is read in the browser. */
#[Layout('layouts.admin')]
class Campaigns extends Component
{
    use LimitsToSection;

    public string $from = '';

    public string $until = '';

    public function render(): View
    {
        return view('livewire.admin.call-centre.campaigns');
    }
}
