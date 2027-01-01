<?php

namespace App\Livewire\Admin\CallCentre;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Call Centre UI prototype: one page per communication channel. */
#[Layout('layouts.admin')]
class Channel extends Component
{
    use LimitsToSection;

    /** @var array<string, array{label: string, icon: string, voice: bool, description: string}> */
    public const CHANNELS = [
        'email' => ['label' => 'Email', 'icon' => 'mail', 'voice' => false, 'description' => 'Write, preview and schedule email campaigns, then follow delivery and opens.'],
        'sms' => ['label' => 'SMS', 'icon' => 'message', 'voice' => false, 'description' => 'Send short payment reminders and see the length and segment count as you write.'],
        'whatsapp' => ['label' => 'WhatsApp', 'icon' => 'send', 'voice' => false, 'description' => 'Send WhatsApp reminders with attachments and see who has read them.'],
        'ai-voice' => ['label' => 'AI Voice Assistant', 'icon' => 'activity', 'voice' => true, 'description' => 'An automated assistant that calls customers, listens to their answers and responds.'],
        'voice-messaging' => ['label' => 'Voice Messaging', 'icon' => 'mic', 'voice' => true, 'description' => 'Call customers and play a message you have recorded. Customers listen only; there is no conversation.'],
        'smart-dialer' => ['label' => 'Smart Dialer', 'icon' => 'keypad', 'voice' => true, 'description' => 'Call many numbers at once and pass answered calls to the AI Voice Assistant or a recorded message.'],
    ];

    /** @var array<string, array{label: string, route: string}> */
    public const SECTIONS = [
        'calls' => ['label' => 'Call Centre', 'route' => 'admin.call-centre.'],
        'messages' => ['label' => 'Communications', 'route' => 'admin.messaging.'],
    ];

    #[Locked]
    public string $channel;

    public string $scheduleAt = '';

    /** @return array<string, array{label: string, icon: string, voice: bool, description: string}> */
    public static function forSection(string $section): array
    {
        return array_filter(self::CHANNELS, fn (array $channel): bool => $channel['voice'] === ($section === 'calls'));
    }

    public function mount(string $channel): void
    {
        abort_unless(isset(self::CHANNELS[$channel]), 404);
        $this->channel = $channel;
    }

    public function render(): View
    {
        return view('livewire.admin.call-centre.channel', ['details' => self::CHANNELS[$this->channel]]);
    }
}
