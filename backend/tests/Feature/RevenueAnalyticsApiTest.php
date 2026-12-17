<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Activity;
use App\Models\ActivitySchedule;
use App\Models\RentalTransaction;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class RevenueAnalyticsApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_report_counts_paid_sources_and_collected_fees_without_refunds(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-10 12:00:00'));

        try {
            $admin = $this->createUser('revenue-admin@example.test', Role::Admin);
            $this->createPaidRental($admin, [
                'payment_status' => 'paid',
                'paid_amount' => '300.00',
                'paid_at' => now(),
                'late_fee' => '100.00',
                'late_fee_payment_status' => 'paid',
                'late_fee_paid_at' => now(),
                'damage_fee' => '200.00',
                'damage_fee_payment_status' => 'paid',
                'damage_fee_paid_at' => now(),
            ]);
            $this->createPaidRental($admin, [
                'payment_status' => 'unpaid',
                'paid_amount' => '0.00',
                'late_fee' => '50.00',
                'late_fee_payment_status' => 'unpaid',
            ]);
            $this->createPaidReservation($admin, 'paid', '750.00', now());
            $this->createPaidReservation($admin, 'unpaid', '0.00', null);

            $token = $admin->createToken('test')->plainTextToken;
            $this->withToken($token)
                ->getJson('/api/v1/analytics/revenue?from=2026-12-10&to=2026-12-10&group_by=day')
                ->assertOk()
                ->assertJsonPath('data.totals.total_revenue', '1350.00')
                ->assertJsonPath('data.totals.rental_revenue', '300.00')
                ->assertJsonPath('data.totals.activity_reservation_revenue', '750.00')
                ->assertJsonPath('data.totals.late_fees', '100.00')
                ->assertJsonPath('data.totals.damage_fees', '200.00')
                ->assertJsonPath('data.totals.net_revenue', '1350.00')
                ->assertJsonPath('data.time_series.0.net_revenue', '1350.00')
                ->assertJsonPath('data.period.group_by', 'day');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_revenue_report_and_csv_are_admin_only(): void
    {
        $staff = $this->createUser('revenue-staff@example.test', Role::Staff);
        $customer = $this->createUser('revenue-customer@example.test', Role::Customer);

        $this->getJson('/api/v1/analytics/revenue')->assertUnauthorized();

        foreach ([$staff, $customer] as $user) {
            Auth::forgetGuards();
            $token = $user->createToken('test')->plainTextToken;
            $this->withToken($token)->getJson('/api/v1/analytics/revenue')->assertForbidden();
            $this->withToken($token)->getJson('/api/v1/analytics/revenue/export')->assertForbidden();
        }

        Auth::forgetGuards();
        $admin = $this->createUser('revenue-csv-admin@example.test', Role::Admin);
        $this->withToken($admin->createToken('test')->plainTextToken)
            ->get('/api/v1/analytics/revenue/export?from=2026-12-01&to=2026-12-31&group_by=month')
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');
    }

    public function test_revenue_report_uses_weekly_and_monthly_grouping_strategies(): void
    {
        $admin = $this->createUser('revenue-grouping-admin@example.test', Role::Admin);
        $token = $admin->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/analytics/revenue?from=2026-12-07&to=2027-01-03&group_by=week')
            ->assertOk()
            ->assertJsonPath('data.time_series.0.period', 'Week of Dec 7')
            ->assertJsonPath('data.time_series.3.period', 'Week of Dec 28')
            ->assertJsonCount(4, 'data.time_series');

        $this->withToken($token)
            ->getJson('/api/v1/analytics/revenue?from=2026-12-10&to=2027-02-01&group_by=month')
            ->assertOk()
            ->assertJsonPath('data.time_series.0.period', 'Dec 2026')
            ->assertJsonPath('data.time_series.2.period', 'Feb 2027')
            ->assertJsonCount(3, 'data.time_series');
    }

    public function test_revenue_report_rejects_reversed_periods_and_invalid_grouping(): void
    {
        $admin = $this->createUser('revenue-validation-admin@example.test', Role::Admin);
        $token = $admin->createToken('test')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/analytics/revenue?from=2026-12-10&to=2026-12-09')
            ->assertUnprocessable()
            ->assertJsonPath('errors.from.0', 'The from date must be on or before the to date.');
        $this->withToken($token)
            ->getJson('/api/v1/analytics/revenue?group_by=year')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('group_by');
    }

    private function createPaidRental(User $user, array $overrides): RentalTransaction
    {
        return RentalTransaction::query()->create(array_merge([
            'user_id' => $user->id,
            'status' => 'returned',
            'total_amount' => '300.00',
            'payment_status' => 'unpaid',
            'paid_amount' => '0.00',
            'late_fee' => '0.00',
            'late_fee_payment_status' => 'unpaid',
            'damage_fee' => '0.00',
            'damage_fee_payment_status' => 'unpaid',
        ], $overrides));
    }

    private function createPaidReservation(User $user, string $paymentStatus, string $paidAmount, ?Carbon $paidAt): Reservation
    {
        $activity = Activity::query()->create([
            'name' => 'Revenue activity '.(Activity::query()->count() + 1),
            'description' => 'Activity used in revenue test.',
            'price' => '750.00',
            'duration_minutes' => 60,
            'max_participants' => 10,
            'is_active' => true,
        ]);
        $schedule = ActivitySchedule::query()->create([
            'activity_id' => $activity->id,
            'date' => now()->toDateString(),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
            'capacity' => 10,
            'booked_count' => 1,
        ]);

        return Reservation::query()->create([
            'user_id' => $user->id,
            'activity_schedule_id' => $schedule->id,
            'participants' => 1,
            'status' => 'confirmed',
            'total_amount' => '750.00',
            'payment_status' => $paymentStatus,
            'paid_amount' => $paidAmount,
            'paid_at' => $paidAt,
        ]);
    }

    private function createUser(string $email, Role $role): User
    {
        return User::query()->create([
            'name' => 'Revenue Test User',
            'email' => $email,
            'password' => 'safe-password',
            'role' => $role,
        ]);
    }
}
