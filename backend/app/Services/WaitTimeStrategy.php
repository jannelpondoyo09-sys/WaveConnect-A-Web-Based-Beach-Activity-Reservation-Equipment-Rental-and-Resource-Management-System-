<?php

namespace App\Services;

interface WaitTimeStrategy
{
    public function estimate(int $entriesAhead, int $averageSessionMinutes, int $availableSlots): int;
}
