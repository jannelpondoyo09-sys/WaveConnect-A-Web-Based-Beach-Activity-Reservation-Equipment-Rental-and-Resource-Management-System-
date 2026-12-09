<?php

namespace App\Services;

class ResourceAvailabilityStrategy implements WaitTimeStrategy
{
    public function estimate(int $entriesAhead, int $averageSessionMinutes, int $availableSlots): int
    {
        $slots = max(1, $availableSlots);

        return (int) ceil(max(0, $entriesAhead) / $slots) * max(1, $averageSessionMinutes);
    }
}
