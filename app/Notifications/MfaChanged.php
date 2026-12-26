<?php

namespace App\Notifications;

use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;

final class MfaChanged extends Notification
{
    public function __construct(public readonly string $action) {}
    public function via(object $notifiable): array { return ['mail']; }
    public function toMail(object $notifiable): MailMessage
    {
        $title = \App\Models\UserAccessEvent::LABELS[$this->action] ?? 'Kétlépcsős hitelesítés biztonsági változása';
        return (new MailMessage)->subject($title.' – Készletkezelő')
            ->view(['html' => 'emails.mfa', 'text' => 'emails.mfa-text'], ['title' => $title]);
    }
}
