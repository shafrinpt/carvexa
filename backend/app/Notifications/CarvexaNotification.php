<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\BroadcastMessage;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Generic multi-channel notification: in-app (database), email and real-time (Pusher, when configured).
 */
class CarvexaNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $category,
        public string $title,
        public string $message,
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public array $meta = [],
        public bool $sendMail = true,
    ) {}

    public function via(object $notifiable): array
    {
        $channels = ['database'];
        if ($this->sendMail && ! empty($notifiable->email)) {
            $channels[] = 'mail';
        }
        if (config('broadcasting.default') === 'pusher' && config('broadcasting.connections.pusher.key')) {
            $channels[] = 'broadcast';
        }

        return $channels;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title.' · Carvexa')
            ->greeting('Hi '.($notifiable->name ?? 'there').',')
            ->line($this->message);
        if ($this->actionUrl) {
            $mail->action($this->actionLabel ?? 'View details', $this->actionUrl);
        }

        return $mail->salutation('— Team Carvexa · Everything your car needs.');
    }

    public function toArray(object $notifiable): array
    {
        return [
            'category' => $this->category,
            'title' => $this->title,
            'message' => $this->message,
            'action_url' => $this->actionUrl,
            'meta' => $this->meta,
        ];
    }

    public function toBroadcast(object $notifiable): BroadcastMessage
    {
        return new BroadcastMessage($this->toArray($notifiable));
    }
}
