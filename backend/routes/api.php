<?php

use App\Http\Controllers\Api\ActivityController;
use App\Http\Controllers\Api\ActivityScheduleController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\InstructorController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\RentalController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\RevenueAnalyticsController;
use App\Http\Controllers\Api\StaffCustomerController;
use App\Http\Controllers\Api\StaffSessionController;
use App\Http\Controllers\Api\WalkInController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/activities', [ActivityController::class, 'index'])->name('api.v1.activities.index');
    Route::get('/activities/{activity}', [ActivityController::class, 'show'])->name('api.v1.activities.show');
    Route::get('/activities/{activity}/schedules', [ActivityScheduleController::class, 'index'])
        ->name('api.v1.activities.schedules.index');
    Route::get('/activities/{activity}/schedule-dates', [ActivityScheduleController::class, 'scheduleDates'])
        ->name('api.v1.activities.schedule-dates');
    Route::get('/instructors/{instructor}/availability', [InstructorController::class, 'availability'])
        ->name('api.v1.instructors.availability');
    Route::get('/equipment', [EquipmentController::class, 'index'])->name('api.v1.equipment.index');
    Route::get('/equipment/{equipment}', [EquipmentController::class, 'show'])->name('api.v1.equipment.show');
    Route::get('/payments/config', [PaymentController::class, 'config'])
        ->name('api.v1.payments.config');
    Route::post('/reservations', [ReservationController::class, 'store'])
        ->middleware(['auth:sanctum', 'role:customer'])
        ->name('api.v1.reservations.store');
    Route::post('/rentals', [RentalController::class, 'store'])
        ->middleware(['auth:sanctum', 'role:customer'])
        ->name('api.v1.rentals.store');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount'])
            ->name('api.v1.notifications.unread-count');
        Route::get('/notifications', [NotificationController::class, 'index'])
            ->name('api.v1.notifications.index');
        Route::patch('/notifications/read-all', [NotificationController::class, 'markAllRead'])
            ->name('api.v1.notifications.read-all');
        Route::patch('/notifications/{notificationId}/read', [NotificationController::class, 'markRead'])
            ->name('api.v1.notifications.read');
        Route::delete('/notifications/{notificationId}', [NotificationController::class, 'destroy'])
            ->name('api.v1.notifications.destroy');

        Route::get('/rentals', [RentalController::class, 'index'])->name('api.v1.rentals.index');
        Route::get('/rentals/{rentalTransaction}', [RentalController::class, 'show'])
            ->name('api.v1.rentals.show');
        Route::post('/rentals/{rentalTransaction}/cancel', [RentalController::class, 'cancel'])
            ->name('api.v1.rentals.cancel');
        Route::post('/rentals/{rentalTransaction}/payments', [RentalController::class, 'resubmitPayment'])
            ->middleware('role:customer')
            ->name('api.v1.rentals.payments.store');

        Route::get('/reservations', [ReservationController::class, 'index'])->name('api.v1.reservations.index');
        Route::get('/reservations/{reservation}', [ReservationController::class, 'show'])
            ->name('api.v1.reservations.show');
        Route::post('/reservations/{reservation}/cancel', [ReservationController::class, 'cancel'])
            ->name('api.v1.reservations.cancel');
        Route::post('/reservations/{reservation}/payments', [ReservationController::class, 'resubmitPayment'])
            ->middleware('role:customer')
            ->name('api.v1.reservations.payments.store');
    });

    Route::middleware(['auth:sanctum', 'role:admin,staff'])->group(function (): void {
        Route::get('/payments', [PaymentController::class, 'index'])->name('api.v1.payments.index');
        Route::post('/payments/{payment}/confirm', [PaymentController::class, 'confirm'])->name('api.v1.payments.confirm');
        Route::post('/payments/{payment}/reject', [PaymentController::class, 'reject'])->name('api.v1.payments.reject');
        Route::post('/walk-ins', [WalkInController::class, 'store'])
            ->name('api.v1.walk-ins.store');
        Route::post('/staff/rentals', [RentalController::class, 'staffStore'])
            ->name('api.v1.staff.rentals.store');
        Route::get('/staff/customers', [StaffCustomerController::class, 'index'])
            ->name('api.v1.staff.customers.index');
        Route::get('/staff/sessions', [StaffSessionController::class, 'index'])
            ->name('api.v1.staff.sessions.index');
        Route::put('/reservations/{reservation}', [ReservationController::class, 'update'])
            ->name('api.v1.reservations.update');
        Route::post('/reservations/{reservation}/confirm', [ReservationController::class, 'confirm'])
            ->name('api.v1.reservations.confirm');
        Route::post('/reservations/{reservation}/reject', [ReservationController::class, 'reject'])
            ->name('api.v1.reservations.reject');
        Route::post('/reservations/{reservation}/complete', [ReservationController::class, 'complete'])
            ->name('api.v1.reservations.complete');
        Route::patch('/reservations/{reservation}/payment', [ReservationController::class, 'recordPayment'])
            ->name('api.v1.reservations.payment');
        Route::post('/reservations/{reservation}/payment', [ReservationController::class, 'recordPayment'])
            ->name('api.v1.reservations.payment.multipart');
    });

    Route::prefix('auth')->group(function (): void {
        Route::post('/register', [AuthController::class, 'register'])->name('api.v1.auth.register');
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('throttle:5,1')
            ->name('api.v1.auth.login');

        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('/logout', [AuthController::class, 'logout'])->name('api.v1.auth.logout');
            Route::get('/me', [AuthController::class, 'me'])->name('api.v1.auth.me');
        });
    });

    Route::middleware(['auth:sanctum', 'role:admin'])->group(function (): void {
        Route::get('/analytics/revenue', RevenueAnalyticsController::class)
            ->name('api.v1.analytics.revenue');
        Route::get('/analytics/revenue/export', [RevenueAnalyticsController::class, 'export'])
            ->name('api.v1.analytics.revenue.export');
        Route::get('/admin/activities', [ActivityController::class, 'adminIndex'])
            ->name('api.v1.admin.activities.index');
        Route::delete('/equipment/{equipment}', [EquipmentController::class, 'destroy'])
            ->name('api.v1.equipment.destroy');

        Route::post('/activities', [ActivityController::class, 'store'])->name('api.v1.activities.store');
        Route::put('/activities/{activity}', [ActivityController::class, 'update'])->name('api.v1.activities.update');
        Route::delete('/activities/{activity}', [ActivityController::class, 'destroy'])->name('api.v1.activities.destroy');

        Route::apiResource('instructors', InstructorController::class);
    });

    Route::middleware(['auth:sanctum', 'role:admin,staff'])->group(function (): void {
        Route::get('/staff/equipment', [EquipmentController::class, 'index'])
            ->name('api.v1.staff.equipment.index');
        Route::post('/equipment', [EquipmentController::class, 'store'])->name('api.v1.equipment.store');
        Route::post('/equipment/{equipment}/stock', [EquipmentController::class, 'addStock'])
            ->name('api.v1.equipment.stock');
        Route::put('/equipment/{equipment}', [EquipmentController::class, 'update'])
            ->name('api.v1.equipment.update');
        Route::patch('/equipment/{equipment}', [EquipmentController::class, 'update'])
            ->name('api.v1.equipment.patch');
        Route::patch('/equipment/{equipment}/repair', [EquipmentController::class, 'repair'])
            ->name('api.v1.equipment.repair');
        Route::patch('/equipment/{equipment}/condition', [EquipmentController::class, 'updateCondition'])
            ->name('api.v1.equipment.condition');
        Route::patch('/rentals/{rentalTransaction}/checkout', [RentalController::class, 'checkout'])
            ->name('api.v1.rentals.checkout');
        Route::post('/rentals/{rentalTransaction}/checkout', [RentalController::class, 'checkout'])
            ->name('api.v1.rentals.checkout.legacy');
        Route::patch('/rentals/{rentalTransaction}/payment', [RentalController::class, 'recordPayment'])
            ->name('api.v1.rentals.payment');
        Route::post('/rentals/{rentalTransaction}/payment', [RentalController::class, 'recordPayment'])
            ->name('api.v1.rentals.payment.multipart');
        Route::patch('/rentals/{rentalTransaction}/fee-payment', [RentalController::class, 'recordFeePayment'])
            ->name('api.v1.rentals.fee-payment');
        Route::post('/rentals/{rentalTransaction}/return', [RentalController::class, 'return'])
            ->name('api.v1.rentals.return');

        Route::post('/schedules', [ActivityScheduleController::class, 'store'])->name('api.v1.schedules.store');
        Route::put('/schedules/{activitySchedule}', [ActivityScheduleController::class, 'update'])
            ->name('api.v1.schedules.update');
        Route::patch('/schedules/{activitySchedule}/instructor', [ActivityScheduleController::class, 'assignInstructor'])
            ->name('api.v1.schedules.assign-instructor');
        Route::delete('/schedules/{activitySchedule}', [ActivityScheduleController::class, 'destroy'])
            ->name('api.v1.schedules.destroy');
    });
});
