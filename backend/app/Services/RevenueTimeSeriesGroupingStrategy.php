<?php

namespace App\Services;

use Illuminate\Support\Carbon;

interface RevenueTimeSeriesGroupingStrategy
{
    public function bucketStart(Carbon $date): Carbon;

    public function nextBucket(Carbon $date): Carbon;

    public function bucketKey(Carbon $date): string;

    public function bucketLabel(Carbon $date): string;
}
