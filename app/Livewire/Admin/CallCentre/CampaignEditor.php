<?php

namespace App\Livewire\Admin\CallCentre;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Call Centre UI prototype: step-by-step campaign form. */
#[Layout('layouts.admin')]
class CampaignEditor extends Component
{
    use LimitsToSection;

    public string $scheduleAt = '';

    public function render(): View
    {
        return view('livewire.admin.call-centre.campaign-editor');
    }
}
