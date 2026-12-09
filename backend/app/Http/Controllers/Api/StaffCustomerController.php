<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\StaffCustomerIndexRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;

class StaffCustomerController extends Controller
{
    public function index(StaffCustomerIndexRequest $request): JsonResponse
    {
        $search = $request->validated('search');
        $customers = User::query()
            ->where('role', Role::Customer)
            ->where(function ($query) use ($search): void {
                $query->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            })
            ->orderBy('name')
            ->paginate($request->integer('per_page', 20));

        return response()->json([
            'success' => true,
            'message' => 'Customers retrieved successfully.',
            'data' => [
                'items' => UserResource::collection($customers->items())->resolve($request),
                'pagination' => [
                    'current_page' => $customers->currentPage(),
                    'last_page' => $customers->lastPage(),
                    'per_page' => $customers->perPage(),
                    'total' => $customers->total(),
                ],
            ],
            'errors' => null,
        ]);
    }
}
