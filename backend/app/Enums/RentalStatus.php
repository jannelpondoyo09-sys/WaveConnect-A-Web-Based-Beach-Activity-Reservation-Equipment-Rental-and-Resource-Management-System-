<?php

namespace App\Enums;

use Illuminate\Validation\ValidationException;

enum RentalStatus: string
{
    case Requested = 'requested';
    case CheckedOut = 'checked_out';
    case Returned = 'returned';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Requested => [self::CheckedOut, self::Cancelled],
            self::CheckedOut => [self::Returned],
            self::Returned, self::Cancelled => [],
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
                'status' => "Rental cannot transition from {$this->value} to {$next->value}.",
            ]);
        }
    }
}
