<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class WeeklyRevenueTimeSeriesGroupingStrategy implements RevenueTimeSeriesGroupingStrategy
{
    public function bucketStart(Carbon $date): Carbon
    {
        return $date->copy()->startOfWeek();
    }

    public function nextBucket(Carbon $date): Carbon
    {
        return $date->copy()->addWeek();
    }

    public function bucketKey(Carbon $date): string
    {
        return $date->format('o-\WW');
    }

    public function bucketLabel(Carbon $date): string
    {
        return 'Week of '.$date->format('M j');
    }
}
