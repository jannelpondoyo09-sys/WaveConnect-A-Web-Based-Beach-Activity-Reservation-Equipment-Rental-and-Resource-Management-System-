<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class WaveConnectNotification extends Notification
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $extra
     */
    public function __construct(
        public readonly string $event,
        public readonly string $title,
        public readonly string $message,
        public readonly string $url,
        public readonly string $icon,
        public readonly ?string $relatedType = null,
        public readonly string|int|null $relatedId = null,
        public readonly ?string $dedupeKey = null,
        public readonly array $extra = [],
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'event' => $this->event,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'icon' => $this->icon,
            'related_type' => $this->relatedType,
            'related_id' => $this->relatedId,
            'dedupe_key' => $this->dedupeKey,
            ...$this->extra,
        ];
    }
}
