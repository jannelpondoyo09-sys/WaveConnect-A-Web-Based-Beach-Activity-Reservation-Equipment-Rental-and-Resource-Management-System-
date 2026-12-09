<?php

namespace App\Enums;

use Illuminate\Validation\ValidationException;

enum EquipmentStatus: string
{
    case Available = 'available';
    case Rented = 'rented';
    case UnderMaintenance = 'under_maintenance';
    case Damaged = 'damaged';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Available => [self::Rented, self::UnderMaintenance, self::Damaged],
            self::Rented => [self::Available, self::UnderMaintenance, self::Damaged],
            self::UnderMaintenance => [self::Available, self::Damaged],
            self::Damaged => [self::UnderMaintenance, self::Available],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function assertCanTransitionTo(self $next): void
    {
        if (! $this->canTransitionTo($next)) {
            throw ValidationException::withMessages([
                'status' => "Equipment cannot transition from {$this->value} to {$next->value}.",
            ]);
        }
    }
}
