<?php

namespace App\Repositories;

use App\Enums\Role;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ReservationRepository
{
    /**
     * @param  array{status?:string, date?:string, activity_id?:int, search?:string, per_page?:int}  $filters
     */
    public function paginateFor(User $user, array $filters): LengthAwarePaginator
    {
        return Reservation::query()
            ->with(['user', 'schedule.activity', 'schedule.instructor', 'latestPayment'])
            ->when($user->role === Role::Customer, fn ($query) => $query->where('user_id', $user->id))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(
                isset($filters['activity_id']),
                fn ($query) => $query->whereHas(
                    'schedule',
                    fn ($scheduleQuery) => $scheduleQuery->where('activity_id', $filters['activity_id']),
                ),
            )
            ->when(isset($filters['search']), function ($query) use ($filters): void {
                $search = $filters['search'];
                $query->where(function ($searchQuery) use ($search): void {
                    $searchQuery->whereHas('user', fn ($userQuery) => $userQuery
                        ->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%"))
                        ->orWhere('walk_in_name', 'like', "%{$search}%")
                        ->orWhere('walk_in_phone', 'like', "%{$search}%")
                        ->orWhereHas('schedule.activity', fn ($activityQuery) => $activityQuery
                            ->where('name', 'like', "%{$search}%"));
                });
            })
            ->when(
                isset($filters['date']),
                fn ($query) => $query->whereHas(
                    'schedule',
                    fn ($scheduleQuery) => $scheduleQuery->whereDate('date', $filters['date']),
                ),
            )
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 15);
    }

    public function lockForUpdate(int $reservationId): Reservation
    {
        return Reservation::query()->lockForUpdate()->findOrFail($reservationId);
    }
}
