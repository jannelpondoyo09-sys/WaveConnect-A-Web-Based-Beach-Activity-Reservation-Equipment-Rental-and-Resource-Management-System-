<?php

namespace App\Providers;

use App\Models\Equipment;
use App\Models\RentalTransaction;
use App\Models\Reservation;
use App\Models\User;
use App\Observers\EquipmentObserver;
use App\Observers\RentalObserver;
use App\Observers\ReservationObserver;
use App\Observers\UserObserver;
use App\Policies\NotificationPolicy;
use App\Policies\RentalTransactionPolicy;
use App\Policies\ReservationPolicy;
use App\Policies\RevenueReportPolicy;
use App\Policies\UserPolicy;
use App\Policies\WalkInPolicy;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RentalTransaction::observe(RentalObserver::class);
        Reservation::observe(ReservationObserver::class);
        Equipment::observe(EquipmentObserver::class);
        User::observe(UserObserver::class);
        Gate::policy(DatabaseNotification::class, NotificationPolicy::class);
        Gate::policy(Reservation::class, ReservationPolicy::class);
        Gate::policy(RentalTransaction::class, RentalTransactionPolicy::class);
        Gate::policy(User::class, UserPolicy::class);
        Gate::define('viewRevenueReport', [RevenueReportPolicy::class, 'view']);
        Gate::define('createWalkIn', [WalkInPolicy::class, 'create']);
    }
}
