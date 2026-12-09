<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NotificationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = is_array($this->resource->data) ? $this->resource->data : [];

        return [
            'id' => $this->id,
            'event' => $data['event'] ?? 'general',
            'title' => $data['title'] ?? 'WaveConnect update',
            'message' => $data['message'] ?? '',
            'url' => $data['url'] ?? '/',
            'icon' => $data['icon'] ?? 'bell',
            'related_type' => $data['related_type'] ?? null,
            'related_id' => $data['related_id'] ?? null,
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
