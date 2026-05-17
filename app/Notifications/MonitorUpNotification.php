<?php

namespace App\Notifications;

use App\Models\Monitor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MonitorUpNotification extends Notification implements ShouldQueue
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
            ->success()
            ->subject("🟢 Site Recovered: {$this->monitor->url}")
            ->greeting('Good news: Site is back up!')
            ->line("Your monitored site is **back online**.")
            ->line("**URL:** {$this->monitor->url}")
            ->line("**Recovered at:** " . now()->toDateTimeString() . ' UTC');
    }
}
