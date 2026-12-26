<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

/** Synchronous after commit: bearer links never enter a queue/failed-job payload. */
final class AccountActionLink extends Notification
{
    public function __construct(private string $url, private string $purpose = 'verify', private int $minutes = 60, private string $context = 'neutral') {}
    public function via($notifiable): array { return ['mail']; }
    public function toMail($notifiable): MailMessage
    {
        return \App\Support\SecurityMessage::mail($this->purpose, $this->url, $this->minutes, $this->context);
    }
}
