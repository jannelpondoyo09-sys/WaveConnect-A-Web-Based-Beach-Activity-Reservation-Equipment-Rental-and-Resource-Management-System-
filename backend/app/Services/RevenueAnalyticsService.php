<?php

namespace App\Services;

use App\Models\RentalTransaction;
use App\Models\Reservation;
use Illuminate\Support\Carbon;

class RevenueAnalyticsService
{
    /**
     * @return array{
     *   period:array{from:string,to:string,group_by:string},
     *   totals:array{total_revenue:string,rental_revenue:string,activity_reservation_revenue:string,late_fees:string,damage_fees:string,net_revenue:string},
     *   time_series:list<array{period:string,rentals:string,activity_reservations:string,late_fees:string,damage_fees:string,total_revenue:string,net_revenue:string}>,
     *   kpis:array<string,array{net_revenue:string,change_percent:?float}>
     * }
     */
    public function report(?string $from, ?string $to, string $groupBy): array
    {
        [$fromDate, $toDate] = $this->normalizePeriod($from, $to);
        $totals = $this->totalsBetween($fromDate, $toDate);

        return [
            'period' => [
                'from' => $fromDate->toDateString(),
                'to' => $toDate->toDateString(),
                'group_by' => $groupBy,
            ],
            'totals' => $this->formatTotals($totals),
            'time_series' => $this->timeSeries($fromDate, $toDate, $groupBy),
            'kpis' => $this->kpis(),
        ];
    }

    /**
     * @return list<array{period:string,rentals:string,activity_reservations:string,late_fees:string,damage_fees:string,total_revenue:string,net_revenue:string}>
     */
    private function timeSeries(Carbon $from, Carbon $to, string $groupBy): array
    {
        $buckets = [];
        $start = $this->bucketStart($from, $groupBy);
        $end = $this->bucketStart($to, $groupBy);

        for ($cursor = $start->copy(); $cursor->lessThanOrEqualTo($end); $cursor = $this->nextBucket($cursor, $groupBy)) {
            $key = $this->bucketKey($cursor, $groupBy);
            $buckets[$key] = [
                'period' => $this->bucketLabel($cursor, $groupBy),
                'rentals' => 0,
                'activity_reservations' => 0,
                'late_fees' => 0,
                'damage_fees' => 0,
            ];
        }

        foreach ($this->financialEntriesBetween($from, $to) as $entry) {
            $paidAt = Carbon::parse($entry['date']);
            $key = $this->bucketKey($this->bucketStart($paidAt, $groupBy), $groupBy);
            if (! isset($buckets[$key])) {
                continue;
            }
            $buckets[$key][$entry['type']] += $this->toCents($entry['amount']);
        }

        return array_values(array_map(function (array $bucket): array {
            $gross = $bucket['rentals']
                + $bucket['activity_reservations']
                + $bucket['late_fees']
                + $bucket['damage_fees'];

            return [
                'period' => $bucket['period'],
                'rentals' => $this->fromCents($bucket['rentals']),
                'activity_reservations' => $this->fromCents($bucket['activity_reservations']),
                'late_fees' => $this->fromCents($bucket['late_fees']),
                'damage_fees' => $this->fromCents($bucket['damage_fees']),
                'total_revenue' => $this->fromCents($gross),
                'net_revenue' => $this->fromCents($gross),
            ];
        }, $buckets));
    }

    /**
     * @return list<array{type:string,amount:string,date:string}>
     */
    private function financialEntriesBetween(Carbon $from, Carbon $to): array
    {
        $entries = [];

        $rentals = RentalTransaction::query()
            ->where(function ($query) use ($from, $to): void {
                $query->where(function ($paid) use ($from, $to): void {
                    $paid->where('payment_status', 'paid')->whereBetween('paid_at', [$from, $to]);
                })->orWhere(function ($fees) use ($from, $to): void {
                    $fees->where(function ($late) use ($from, $to): void {
                        $late->where('late_fee_payment_status', 'paid')->whereBetween('late_fee_paid_at', [$from, $to]);
                    })->orWhere(function ($damage) use ($from, $to): void {
                        $damage->where('damage_fee_payment_status', 'paid')->whereBetween('damage_fee_paid_at', [$from, $to]);
                    });
                });
            })
            ->get([
                'payment_status',
                'paid_amount',
                'paid_at',
                'late_fee',
                'late_fee_payment_status',
                'late_fee_paid_at',
                'damage_fee',
                'damage_fee_payment_status',
                'damage_fee_paid_at',
            ]);

        foreach ($rentals as $rental) {
            if ($rental->payment_status === 'paid' && $rental->paid_at !== null) {
                $entries[] = ['type' => 'rentals', 'amount' => $rental->paid_amount, 'date' => $rental->paid_at->toDateTimeString()];
            }
            if ($rental->late_fee_payment_status === 'paid' && $rental->late_fee_paid_at !== null) {
                $entries[] = ['type' => 'late_fees', 'amount' => $rental->late_fee, 'date' => $rental->late_fee_paid_at->toDateTimeString()];
            }
            if ($rental->damage_fee_payment_status === 'paid' && $rental->damage_fee_paid_at !== null) {
                $entries[] = ['type' => 'damage_fees', 'amount' => $rental->damage_fee, 'date' => $rental->damage_fee_paid_at->toDateTimeString()];
            }
        }

        $reservations = Reservation::query()
            ->where(function ($query) use ($from, $to): void {
                $query->where(function ($paid) use ($from, $to): void {
                    $paid->where('payment_status', 'paid')->whereBetween('paid_at', [$from, $to]);
                });
            })
            ->get(['payment_status', 'paid_amount', 'paid_at']);

        foreach ($reservations as $reservation) {
            if ($reservation->payment_status === 'paid' && $reservation->paid_at !== null) {
                $entries[] = [
                    'type' => 'activity_reservations',
                    'amount' => $reservation->paid_amount,
                    'date' => $reservation->paid_at->toDateTimeString(),
                ];
            }
        }

        return $entries;
    }

    /**
     * @return array{rentals:int,activity_reservations:int,late_fees:int,damage_fees:int}
     */
    private function totalsBetween(Carbon $from, Carbon $to): array
    {
        $totals = [
            'rentals' => 0,
            'activity_reservations' => 0,
            'late_fees' => 0,
            'damage_fees' => 0,
        ];

        foreach ($this->financialEntriesBetween($from, $to) as $entry) {
            $totals[$entry['type']] += $this->toCents($entry['amount']);
        }

        return $totals;
    }

    /**
     * @param  array{rentals:int,activity_reservations:int,late_fees:int,damage_fees:int}  $totals
     * @return array{total_revenue:string,rental_revenue:string,activity_reservation_revenue:string,late_fees:string,damage_fees:string,net_revenue:string}
     */
    private function formatTotals(array $totals): array
    {
        $gross = $totals['rentals'] + $totals['activity_reservations'] + $totals['late_fees'] + $totals['damage_fees'];

        return [
            'total_revenue' => $this->fromCents($gross),
            'rental_revenue' => $this->fromCents($totals['rentals']),
            'activity_reservation_revenue' => $this->fromCents($totals['activity_reservations']),
            'late_fees' => $this->fromCents($totals['late_fees']),
            'damage_fees' => $this->fromCents($totals['damage_fees']),
            'net_revenue' => $this->fromCents($gross),
        ];
    }

    /**
     * @return array<string,array{net_revenue:string,change_percent:?float}>
     */
    private function kpis(): array
    {
        $today = now()->startOfDay();
        $week = now()->startOfWeek();
        $month = now()->startOfMonth();

        return [
            'today' => $this->kpiFor($today, now()->endOfDay(), $today->copy()->subDay(), $today->copy()->subSecond()),
            'this_week' => $this->kpiFor($week, now()->endOfDay(), $week->copy()->subWeek(), $week->copy()->subSecond()),
            'this_month' => $this->kpiFor($month, now()->endOfDay(), $month->copy()->subMonth(), $month->copy()->subSecond()),
        ];
    }

    /**
     * @return array{net_revenue:string,change_percent:?float}
     */
    private function kpiFor(Carbon $from, Carbon $to, Carbon $previousFrom, Carbon $previousTo): array
    {
        $current = $this->formatTotals($this->totalsBetween($from, $to));
        $previous = $this->formatTotals($this->totalsBetween($previousFrom, $previousTo));
        $currentCents = $this->toCents($current['net_revenue']);
        $previousCents = $this->toCents($previous['net_revenue']);

        return [
            'net_revenue' => $current['net_revenue'],
            'change_percent' => $previousCents === 0
                ? ($currentCents === 0 ? 0.0 : null)
                : round((($currentCents - $previousCents) / abs($previousCents)) * 100, 1),
        ];
    }

    /**
     * @return array{0:Carbon,1:Carbon}
     */
    private function normalizePeriod(?string $from, ?string $to): array
    {
        $toDate = $to === null ? now()->endOfDay() : Carbon::parse($to)->endOfDay();
        $fromDate = $from === null ? $toDate->copy()->startOfMonth() : Carbon::parse($from)->startOfDay();

        return [$fromDate, $toDate];
    }

    private function bucketStart(Carbon $date, string $groupBy): Carbon
    {
        return match ($groupBy) {
            'week' => $date->copy()->startOfWeek(),
            'month' => $date->copy()->startOfMonth(),
            default => $date->copy()->startOfDay(),
        };
    }

    private function nextBucket(Carbon $date, string $groupBy): Carbon
    {
        return match ($groupBy) {
            'week' => $date->copy()->addWeek(),
            'month' => $date->copy()->addMonth(),
            default => $date->copy()->addDay(),
        };
    }

    private function bucketKey(Carbon $date, string $groupBy): string
    {
        return match ($groupBy) {
            'week' => $date->format('o-\WW'),
            'month' => $date->format('Y-m'),
            default => $date->toDateString(),
        };
    }

    private function bucketLabel(Carbon $date, string $groupBy): string
    {
        return match ($groupBy) {
            'week' => 'Week of '.$date->format('M j'),
            'month' => $date->format('M Y'),
            default => $date->format('M j'),
        };
    }

    private function toCents(string|int|float|null $amount): int
    {
        if ($amount === null) {
            return 0;
        }
        [$whole, $fraction] = array_pad(explode('.', (string) $amount, 2), 2, '0');

        return ((int) $whole * 100) + (int) str_pad(substr($fraction, 0, 2), 2, '0', STR_PAD_LEFT);
    }

    private function fromCents(int $amount): string
    {
        $sign = $amount < 0 ? '-' : '';
        $absolute = abs($amount);

        return $sign.intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }
}
