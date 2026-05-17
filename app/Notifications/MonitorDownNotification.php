<?php

namespace App\Notifications;

use App\Models\Monitor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MonitorDownNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(private readonly Monitor $monitor) {}

    public function via(): array
    {
        return ['mail'];
    }

    public function toMail(): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->subject("🔴 Site Down: {$this->monitor->url}")
            ->greeting('Alert: Site Down')
            ->line("Your monitored site is **down** and has failed {$this->monitor->threshold} consecutive checks.")
            ->line("**URL:** {$this->monitor->url}")
            ->line("**Detected at:** " . now()->toDateTimeString() . ' UTC')
            ->line('You will be notified when the site recovers.');
    }
}
