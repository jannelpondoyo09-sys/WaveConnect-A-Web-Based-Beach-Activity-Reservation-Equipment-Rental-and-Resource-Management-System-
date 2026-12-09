<?php

namespace App\Enums;

use Illuminate\Validation\ValidationException;

enum QueueStatus: string
{
    case Waiting = 'waiting';
    case Called = 'called';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Waiting => [self::Called, self::Cancelled],
            self::Called => [self::InProgress, self::Cancelled],
            self::InProgress => [self::Completed],
            self::Completed, self::Cancelled => [],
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
                'status' => "Queue entry cannot transition from {$this->value} to {$next->value}.",
            ]);
        }
    }
}
