<?php

namespace App\Services;

use Illuminate\Support\Carbon;

class MonthlyRevenueTimeSeriesGroupingStrategy implements RevenueTimeSeriesGroupingStrategy
{
    public function bucketStart(Carbon $date): Carbon
    {
        return $date->copy()->startOfMonth();
    }

    public function nextBucket(Carbon $date): Carbon
    {
        return $date->copy()->addMonth();
    }

    public function bucketKey(Carbon $date): string
    {
        return $date->format('Y-m');
    }

    public function bucketLabel(Carbon $date): string
    {
        return $date->format('M Y');
    }
}
