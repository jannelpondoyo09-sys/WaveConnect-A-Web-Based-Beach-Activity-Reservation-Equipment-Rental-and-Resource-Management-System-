<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\WaveConnectNotification;

class NotificationDeliveryService
{
    /**
     * @param  array<string, mixed>  $extra
     */
    public function sendToUser(
        User $user,
        string $event,
        string $title,
        string $message,
        string $url,
        string $icon,
        ?string $relatedType = null,
        string|int|null $relatedId = null,
        ?string $dedupeKey = null,
        array $extra = [],
    ): void {
        if ($dedupeKey !== null && $user->notifications()->where('data->dedupe_key', $dedupeKey)->exists()) {
            return;
        }

        $user->notify(new WaveConnectNotification(
            $event,
            $title,
            $message,
            $url,
            $icon,
            $relatedType,
            $relatedId,
            $dedupeKey,
            $extra,
        ));
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    public function sendToRole(
        Role $role,
        string $event,
        string $title,
        string $message,
        string $url,
        string $icon,
        ?string $relatedType = null,
        string|int|null $relatedId = null,
        ?int $excludeUserId = null,
        ?string $dedupeKey = null,
        array $extra = [],
    ): void {
        User::query()
            ->where('role', $role->value)
            ->when($excludeUserId !== null, fn ($query) => $query->where('id', '!=', $excludeUserId))
            ->orderBy('id')
            ->get()
            ->each(fn (User $user) => $this->sendToUser(
                $user,
                $event,
                $title,
                $message,
                $url,
                $icon,
                $relatedType,
                $relatedId,
                $dedupeKey,
                $extra,
            ));
    }
}
