<?php

namespace App\Repositories;

use App\Enums\Role;
use App\Models\RentalTransaction;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class RentalRepository
{
    /**
     * @param  array{status?:string, user_id?:int, per_page?:int}  $filters
     */
    public function paginateFor(User $user, array $filters): LengthAwarePaginator
    {
        return RentalTransaction::query()
            ->with([
                'user',
                'handler',
                'items.equipment',
                'latestPayment',
            ])
            ->when($user->role === Role::Customer, fn ($query) => $query->where('user_id', $user->id))
            ->when(
                $user->role !== Role::Customer && isset($filters['user_id']),
                fn ($query) => $query->where('user_id', $filters['user_id']),
            )
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->orderByDesc('created_at')
            ->paginate($filters['per_page'] ?? 15);
    }

    public function lockForUpdate(int $rentalId): RentalTransaction
    {
        return RentalTransaction::query()->lockForUpdate()->findOrFail($rentalId);
    }
}
