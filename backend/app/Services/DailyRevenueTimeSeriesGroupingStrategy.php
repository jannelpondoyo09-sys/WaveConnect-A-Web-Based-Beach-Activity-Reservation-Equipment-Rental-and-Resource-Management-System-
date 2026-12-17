<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class DailyRevenueTimeSeriesGroupingStrategy implements RevenueTimeSeriesGroupingStrategy
{
    public function bucketStart(Carbon $date): Carbon
    {
        return $date->copy()->startOfDay();
    }

    public function nextBucket(Carbon $date): Carbon
    {
        return $date->copy()->addDay();
    }

    public function bucketKey(Carbon $date): string
    {
        return $date->toDateString();
    }

    public function bucketLabel(Carbon $date): string
    {
        return $date->format('M j');
    }
}
