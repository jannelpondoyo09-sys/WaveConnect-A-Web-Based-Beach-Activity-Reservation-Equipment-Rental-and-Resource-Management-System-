<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\RevenueAnalyticsRequest;
use App\Services\RevenueAnalyticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RevenueAnalyticsController extends Controller
{
    public function __invoke(
        RevenueAnalyticsRequest $request,
        RevenueAnalyticsService $analytics,
    ): JsonResponse {
        Gate::authorize('viewRevenueReport');

        return response()->json([
            'success' => true,
            'message' => 'Revenue analytics retrieved successfully.',
            'data' => $analytics->report(
                $request->validated('from'),
                $request->validated('to'),
                $request->validated('group_by', 'day'),
            ),
            'errors' => null,
        ]);
    }

    public function export(
        RevenueAnalyticsRequest $request,
        RevenueAnalyticsService $analytics,
    ): StreamedResponse {
        Gate::authorize('viewRevenueReport');
        $report = $analytics->report(
            $request->validated('from'),
            $request->validated('to'),
            $request->validated('group_by', 'day'),
        );

        return response()->streamDownload(function () use ($report): void {
            $output = fopen('php://output', 'w');
            if ($output === false) {
                throw new \RuntimeException('Unable to open the revenue CSV output stream.');
            }

            fputcsv($output, [
                'Period',
                'Rental revenue',
                'Activity reservation revenue',
                'Late fees',
                'Damage fees',
                'Total revenue',
                'Net revenue',
            ]);
            foreach ($report['time_series'] as $row) {
                fputcsv($output, [
                    $row['period'],
                    $row['rentals'],
                    $row['activity_reservations'],
                    $row['late_fees'],
                    $row['damage_fees'],
                    $row['total_revenue'],
                    $row['net_revenue'],
                ]);
            }
            fclose($output);
        }, 'waveconnect-revenue.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
