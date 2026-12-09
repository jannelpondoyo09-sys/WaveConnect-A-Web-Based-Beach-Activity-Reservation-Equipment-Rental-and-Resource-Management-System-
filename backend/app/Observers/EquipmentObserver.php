<?php

namespace App\Observers;

use App\Enums\Role;
use App\Models\Equipment;
use App\Services\NotificationDeliveryService;

class EquipmentObserver
{
    public function __construct(private readonly NotificationDeliveryService $notifications) {}

    public function updated(Equipment $equipment): void
    {
        $previous = $equipment->getPrevious();
        $oldAvailable = (int) ($previous['quantity_total'] ?? $equipment->quantity_total)
            - (int) ($previous['quantity_rented'] ?? $equipment->quantity_rented)
            - (int) ($previous['quantity_damaged'] ?? $equipment->quantity_damaged)
            - (int) ($previous['quantity_maintenance'] ?? $equipment->quantity_maintenance);
        $newAvailable = $equipment->quantity_available;
        $threshold = $equipment->low_stock_threshold;

        if ($oldAvailable > $threshold && $newAvailable <= $threshold) {
            $this->notifications->sendToRole(
                Role::Admin,
                'equipment.low_availability',
                'Low equipment availability',
                'Only '.$newAvailable.' units of '.$equipment->name.' remain available.',
                '/admin/equipment',
                'equipment',
                'equipment',
                $equipment->id,
                dedupeKey: 'low-stock:'.$equipment->id.':'.$equipment->updated_at?->format('YmdHis.u'),
                extra: ['quantity_available' => $newAvailable, 'threshold' => $threshold],
            );
        }

        if ($equipment->quantity_damaged > (int) ($previous['quantity_damaged'] ?? 0)) {
            $this->notifyCondition(
                $equipment,
                'equipment.damaged',
                'Equipment marked damaged',
                $equipment->name.' has units that need damage assessment.',
            );
        }

        if ($equipment->quantity_maintenance > (int) ($previous['quantity_maintenance'] ?? 0)) {
            $this->notifyCondition(
                $equipment,
                'equipment.maintenance',
                'Equipment under maintenance',
                $equipment->name.' has units that need maintenance.',
            );
        }
    }

    private function notifyCondition(Equipment $equipment, string $event, string $title, string $message): void
    {
        $this->notifications->sendToRole(
            Role::Admin,
            $event,
            $title,
            $message,
            '/admin/equipment',
            'equipment',
            'equipment',
            $equipment->id,
            dedupeKey: $event.':'.$equipment->id.':'.$equipment->updated_at?->format('YmdHis.u'),
        );
    }
}
